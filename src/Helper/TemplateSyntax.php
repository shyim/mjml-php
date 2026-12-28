<?php

declare(strict_types=1);

namespace MjmlPHP\Helper;

use MjmlPHP\RenderException;

/**
 * Protect template syntax tokens (e.g. `{{ variable }}`, `[[ prop ]]`) while
 * minifying or beautifying CSS, matching MJML's `templateSyntax` /
 * `sanitizeStyles` / `allowMixedSyntax` options.
 *
 * @internal
 */
final class TemplateSyntax
{
    /** Delimiters of Twig, Blade, and ERB-like languages besides the defaults. */
    private const BLOCK_SYNTAXES = [
        ['prefix' => '{%', 'suffix' => '%}'],
        ['prefix' => '{#', 'suffix' => '#}'],
        ['prefix' => '{!!', 'suffix' => '!!}'],
        ['prefix' => '<%', 'suffix' => '%>'],
    ];

    /**
     * @return list<array{prefix: string, suffix: string}>
     */
    public static function defaultSyntaxes(): array
    {
        return [
            ['prefix' => '{{', 'suffix' => '}}'],
            ['prefix' => '[[', 'suffix' => ']]'],
        ];
    }

    /**
     * Resolve user-provided template syntaxes, falling back to the defaults.
     *
     * @param array<mixed>|null $templateSyntax
     * @return list<array{prefix: string, suffix: string}>
     */
    public static function resolve(?array $templateSyntax): array
    {
        if ($templateSyntax === null) {
            return self::defaultSyntaxes();
        }

        $resolved = [];
        foreach ($templateSyntax as $syntax) {
            if (!is_array($syntax)) {
                continue;
            }

            $prefix = $syntax['prefix'] ?? null;
            $suffix = $syntax['suffix'] ?? null;

            if (!is_string($prefix) || !is_string($suffix) || $prefix === '' || $suffix === '') {
                continue;
            }

            $resolved[] = ['prefix' => $prefix, 'suffix' => $suffix];
        }

        return $resolved === [] ? self::defaultSyntaxes() : $resolved;
    }

    /**
     * Replace template tokens with inert placeholders so CSS minification or
     * whitespace normalization cannot alter their contents.
     *
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     * @return array{content: string, tokens: array<string, string>}
     */
    public static function protect(string $content, array $syntaxes): array
    {
        $tokens = [];

        foreach ($syntaxes as $syntax) {
            $pattern = '/' . preg_quote($syntax['prefix'], '/') . '[\s\S]*?' . preg_quote($syntax['suffix'], '/') . '/';

            $content = preg_replace_callback(
                $pattern,
                static function (array $match) use (&$tokens): string {
                    $placeholder = 'MJMLTPL' . \count($tokens) . 'END';
                    $tokens[$placeholder] = $match[0];

                    return $placeholder;
                },
                $content,
            ) ?? $content;
        }

        return ['content' => $content, 'tokens' => $tokens];
    }

    /**
     * Replace template expressions in HTML text with inert placeholders, so a
     * DOM round trip cannot escape or parse `<`, `>`, and `&` inside them.
     *
     * Tags and comments are skipped: a placeholder in an attribute would lose
     * the quoting its expression needs.
     *
     * @param list<array{prefix: string, suffix: string}> $syntaxes Checked before the common delimiters
     * @return array{content: string, tokens: array<string, string>}
     */
    public static function protectText(string $html, array $syntaxes = []): array
    {
        $expressions = [];
        foreach ([...$syntaxes, ...self::defaultSyntaxes(), ...self::BLOCK_SYNTAXES] as $syntax) {
            $prefix = preg_quote($syntax['prefix'], '~');
            $suffix = preg_quote($syntax['suffix'], '~');
            // An unclosed delimiter must not swallow the markup up to the next expression.
            $expressions[] = "{$prefix}(?:(?!{$prefix}|{$suffix})[\\s\\S])*+{$suffix}";
        }

        $tokens = [];
        $content = preg_replace_callback(
            '~(?:<!--[\s\S]*?-->|</?[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*+>)(*SKIP)(*FAIL)|' . implode('|', $expressions) . '~i',
            static function (array $match) use (&$tokens): string {
                $placeholder = 'MJMLTPL' . \count($tokens) . 'END';
                $tokens[$placeholder] = $match[0];

                return $placeholder;
            },
            $html,
        );

        return $content === null ? ['content' => $html, 'tokens' => []] : ['content' => $content, 'tokens' => $tokens];
    }

    /**
     * @param array<string, string> $tokens
     */
    public static function restore(string $content, array $tokens): string
    {
        if ($tokens === []) {
            return $content;
        }

        return strtr($content, $tokens);
    }

    /**
     * Validate template delimiters in CSS found in the rendered HTML.
     *
     * Mirrors MJML's `sanitizeStyles` checks: throws on unbalanced delimiters
     * and (unless `$allowMixedSyntax` is true) on mixing block-level tokens
     * with property/value tokens in the same document.
     *
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     * @throws RenderException
     */
    public static function validateCssInHtml(
        string $html,
        array $syntaxes,
        bool $allowMixedSyntax,
        string $contextName,
    ): void {
        $cssParts = [];

        if (preg_match_all('/\bstyle\s*=\s*"([^"]*)"/i', $html, $matches) > 0) {
            foreach ($matches[1] as $value) {
                $cssParts[] = html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            }
        }

        if (preg_match_all('/<style\b[^>]*>([\s\S]*?)<\/style\s*>/i', $html, $matches) > 0) {
            foreach ($matches[1] as $value) {
                $cssParts[] = $value;
            }
        }

        if ($cssParts === []) {
            return;
        }

        $css = implode("\n", $cssParts);

        $broken = [];
        foreach ($syntaxes as $syntax) {
            $prefixCount = substr_count($css, $syntax['prefix']);
            $suffixCount = substr_count($css, $syntax['suffix']);

            if ($prefixCount !== $suffixCount) {
                $broken[] = sprintf(
                    '%s…%s (%d open, %d close)',
                    $syntax['prefix'],
                    $syntax['suffix'],
                    $prefixCount,
                    $suffixCount,
                );
            }
        }

        if ($broken !== []) {
            $recovery = strtolower($contextName) === 'css minification'
                ? 'Fix template tokens or disable CSS minification with minifyOptions.minifyCSS = false.'
                : sprintf('Fix template tokens or disable %s.', $contextName);

            throw new RenderException(
                'Unbalanced template delimiters found in CSS: ' . implode(', ', $broken) . '. ' . $recovery,
            );
        }

        $isBlock = false;
        $isValue = false;
        $isProperty = false;

        foreach ($syntaxes as $syntax) {
            $pattern = '/' . preg_quote($syntax['prefix'], '/') . '[\s\S]*?' . preg_quote($syntax['suffix'], '/') . '/';

            if (preg_match_all($pattern, $css, $matches, \PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            foreach ($matches[0] as [$token, $offset]) {
                $before = substr($css, 0, $offset);
                $after = substr($css, $offset + \strlen($token));

                $inValueContext = preg_match('/:\s*[^;{}"]*$/', $before) === 1;
                $inPropertyContext = preg_match('/^\s*:/', $after) === 1;

                if ($inValueContext) {
                    $isValue = true;
                } elseif ($inPropertyContext) {
                    $isProperty = true;
                } else {
                    $isBlock = true;
                }
            }
        }

        if (!$allowMixedSyntax && $isBlock && ($isValue || $isProperty)) {
            throw new RenderException(
                'Mixed variable syntax detected. Use either CSS property syntax (e.g., color: {{variable}}) OR block syntax (e.g., {{variable}}), not both in the same document.',
            );
        }
    }
}
