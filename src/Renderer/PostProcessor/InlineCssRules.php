<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * @internal
 */
final class InlineCssRules
{
    /**
     * @return list<array{selector: string, declarations: list<array{string, string, bool}>, specificity: array{int, int, int}, order: int}>
     */
    public static function compile(string $css): array
    {
        $css = preg_replace('/@charset "[^"]++";/', '', $css) ?? $css;
        $css = preg_replace('/@media [^{]*+{([^{}]++|{[^{}]*+})*+}/', '', $css) ?? $css;
        $css = rtrim(self::clean($css), '}');
        $rules = [];

        // Delimiter splitting and quote cleanup preserve the existing inlining semantics.
        foreach (explode('}', $css) as $order => $block) {
            $chunks = explode('{', rtrim(self::clean($block), '}'));
            if (!isset($chunks[1])) {
                continue;
            }

            $declarations = self::parseDeclarations($chunks[1]);
            foreach (explode(',', trim($chunks[0])) as $selector) {
                $selector = trim($selector);
                $rules[] = [
                    'selector' => $selector,
                    'declarations' => $declarations,
                    'specificity' => self::specificity($selector),
                    'order' => $order,
                ];
            }
        }

        usort($rules, static fn(array $a, array $b): int => ($a['specificity'] <=> $b['specificity']) ?: ($a['order'] <=> $b['order']));

        return $rules;
    }

    /**
     * @return list<array{string, string, bool}>
     */
    public static function parseDeclarations(string $style): array
    {
        $parts = explode(';', rtrim(self::clean($style), ';'));
        $removed = [];
        $count = \count($parts);
        for ($index = 0; $index < $count; $index++) {
            $parts[$index] = trim($parts[$index]);
            if (isset($parts[$index + 1]) && str_starts_with(trim($parts[$index + 1]), 'base64,')) {
                $parts[$index] .= ';' . trim($parts[$index + 1]);
                $removed[$index + 1] = true;
            }
        }

        $declarations = [];
        foreach ($parts as $index => $part) {
            if (isset($removed[$index]) || !str_contains($part, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $part, 2);
            $value = trim($value);
            if ($value !== '') {
                $declarations[] = [trim($name), $value, stripos($value, '!important') !== false];
            }
        }

        return $declarations;
    }

    private static function clean(string $value): string
    {
        $value = str_replace(["\r", "\n", "\t", '"'], ['', '', ' ', "'"], $value);
        $value = preg_replace('|/\*.*?\*/|', '', $value) ?? $value;
        $value = preg_replace('/\s\s+/', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @return array{int, int, int}
     */
    private static function specificity(string $selector): array
    {
        $ids = preg_match_all('/#/', $selector);
        $classes = preg_match_all('/(?:\.\w+|\[\w+|:(?:link|visited|active|hover|focus|lang|target|enabled|disabled|checked|indeterminate|root|nth-child|nth-last-child|nth-of-type|nth-last-of-type|first-child|last-child|first-of-type|last-of-type|only-child|only-of-type|empty|contains))/i', $selector);
        $types = preg_match_all('/(?:(?:^|[\s+>~]+)\w+|:{1,2}(?:after|before|first-letter|first-line|selection))/i', $selector);

        if ($ids === false || $classes === false || $types === false) {
            throw new \RuntimeException('Failed to calculate specificity based on selector.');
        }

        return [$ids, $classes, $types];
    }
}
