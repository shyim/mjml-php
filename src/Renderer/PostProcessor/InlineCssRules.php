<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;

/**
 * @internal
 */
final class InlineCssRules
{
    /**
     * The rules that can be inlined, one entry per selector, in source order.
     *
     * @return list<array{selector: string, declarations: list<array{string, string, bool}>, specificity: array{int, int, int}, order: int}>
     */
    public static function compile(string $css): array
    {
        $rules = [];

        // The last rule may lack its closing brace; an extra one has no effect.
        foreach (CssRuleParser::parse($css . '}') as $order => $rule) {
            if ($rule['prelude'] === '' || $rule['prelude'][0] === '@') {
                continue;
            }

            $declarations = self::parseDeclarations($rule['body']);
            if ($declarations === []) {
                continue;
            }

            foreach (CssRuleParser::splitSelectors($rule['prelude']) as $selector) {
                $selector = trim($selector);
                if ($selector === '') {
                    continue;
                }
                $rules[] = [
                    'selector' => $selector,
                    'declarations' => $declarations,
                    'specificity' => self::specificity($selector),
                    'order' => $order,
                ];
            }
        }

        return $rules;
    }

    /**
     * @return list<array{string, string, bool}> Name, value, and whether it is important
     */
    public static function parseDeclarations(string $style): array
    {
        $declarations = [];
        foreach (CssRuleParser::parseDeclarations(self::removeComments($style)) as [$name, $value]) {
            $value = preg_replace('/\s*[\r\n]+\s*/', ' ', $value) ?? $value;
            if ($name !== '' && $value !== '') {
                $declarations[] = [$name, $value, preg_match('/!\s*important$/i', $value) === 1];
            }
        }

        return $declarations;
    }

    private static function removeComments(string $css): string
    {
        if (!str_contains($css, '/*')) {
            return $css;
        }

        return preg_replace('~(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')(*SKIP)(*FAIL)|/\*[\s\S]*?\*/~', '', $css) ?? $css;
    }

    /**
     * @return array{int, int, int}
     */
    private static function specificity(string $selector): array
    {
        // Attribute values and names are not selectors of their own.
        $selector = preg_replace('/\[(?:"[^"]*"|\'[^\']*\'|[^\]"\'])*\]/', '[a]', $selector) ?? $selector;

        $ids = preg_match_all('/#/', $selector);
        $classes = preg_match_all('/\.-?\w|\[/', $selector);
        $pseudos = preg_match_all('/:{1,2}(?!not\()[a-z-]+/i', $selector);
        $types = preg_match_all('/(?:^|[\s+>~(,])[a-z]/i', $selector);

        if ($ids === false || $classes === false || $pseudos === false || $types === false) {
            throw new \MjmlPHP\RenderException('Failed to calculate specificity based on selector.');
        }

        // juice, which MJML uses, counts pseudo-classes like types.
        return [$ids, $classes, $pseudos + $types];
    }
}
