<?php

declare(strict_types=1);

namespace MjmlPHP\Helper;

/**
 * Lightweight CSS minifier matching the `cssnano-preset-lite` behaviour used by
 * MJML 5.4.1 (discard comments, normalize whitespace, discard empty rules).
 *
 * @internal
 */
final class CssMinifier
{
    /**
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    public static function minify(string $css, array $syntaxes): string
    {
        $protected = TemplateSyntax::protect($css, $syntaxes);
        $minified = self::minifyBlock($protected['content']);

        return TemplateSyntax::restore($minified, $protected['tokens']);
    }

    /**
     * Minify the value of an inline `style="..."` attribute (a declaration
     * list without surrounding braces).
     *
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    public static function minifyStyleAttribute(string $style, array $syntaxes): string
    {
        $protected = TemplateSyntax::protect($style, $syntaxes);
        $wrapped = self::minifyBlock('a{' . $protected['content'] . '}');

        if (str_starts_with($wrapped, 'a{') && str_ends_with($wrapped, '}')) {
            $wrapped = substr($wrapped, 2, -1);
        }

        return TemplateSyntax::restore($wrapped, $protected['tokens']);
    }

    private static function minifyBlock(string $css): string
    {
        $css = self::stripComments($css);

        return self::parseItems($css, 0, \strlen($css));
    }

    private static function stripComments(string $css): string
    {
        if (!str_contains($css, '/*')) {
            return $css;
        }

        $out = '';
        $length = \strlen($css);
        $i = 0;

        while ($i < $length) {
            $char = $css[$i];

            if ($char === '"' || $char === "'") {
                $end = self::scanString($css, $i);
                $out .= substr($css, $i, $end - $i);
                $i = $end;
                continue;
            }

            if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    break;
                }

                $comment = substr($css, $i, $end + 2 - $i);
                if (str_starts_with($comment, '/*!')) {
                    $out .= $comment;
                    $i = $end + 2;
                    while ($i < $length && ctype_space($css[$i])) {
                        $i++;
                    }
                    continue;
                }

                $i = $end + 2;
                continue;
            }

            $out .= $char;
            $i++;
        }

        return $out;
    }

    private static function parseItems(string $css, int $start, int $end): string
    {
        $out = '';
        $lastWasAtRuleStatement = false;
        $i = $start;

        while ($i < $end) {
            while ($i < $end && ctype_space($css[$i])) {
                $i++;
            }

            if ($i >= $end) {
                break;
            }

            if ($css[$i] === ';') {
                $i++;
                continue;
            }

            $itemStart = $i;
            $bracePos = null;
            $semiPos = null;
            $parenDepth = 0;

            while ($i < $end) {
                $char = $css[$i];

                if ($char === '"' || $char === "'") {
                    $i = self::scanString($css, $i);
                    continue;
                }

                if ($char === '(') {
                    $parenDepth++;
                    $i++;
                    continue;
                }

                if ($char === ')') {
                    if ($parenDepth > 0) {
                        $parenDepth--;
                    }
                    $i++;
                    continue;
                }

                if ($parenDepth === 0) {
                    if ($char === '{') {
                        $bracePos = $i;
                        break;
                    }

                    if ($char === ';' || $char === '}') {
                        $semiPos = $i;
                        break;
                    }
                }

                $i++;
            }

            if ($bracePos !== null) {
                $header = trim(substr($css, $itemStart, $bracePos - $itemStart));
                [$blockContent, $next] = self::extractBalancedBlock($css, $bracePos, $end);
                $i = $next;

                $normalizedHeader = self::normalizeSelector($header);
                if ($normalizedHeader === '') {
                    continue;
                }

                $inner = self::parseItems($blockContent, 0, \strlen($blockContent));
                if ($inner === '') {
                    continue;
                }

                $out .= $normalizedHeader . '{' . $inner . '}';
                $lastWasAtRuleStatement = false;

                continue;
            }

            $itemEnd = $semiPos ?? $end;
            $isSemicolon = $semiPos !== null && $css[$semiPos] === ';';
            $item = trim(substr($css, $itemStart, $itemEnd - $itemStart));
            $i = $semiPos !== null ? $semiPos + 1 : $end;

            if ($item === '') {
                continue;
            }

            if (str_starts_with($item, '@')) {
                if (preg_match('/^@[^\s(;]+\s*$/', $item) === 1) {
                    // postcss-discard-empty removes parameterless statement at-rules.
                    continue;
                }
                $normalized = self::normalizeSelector($item);
                if ($normalized !== '') {
                    $out .= $normalized . ';';
                    $lastWasAtRuleStatement = true;
                }
                continue;
            }

            // A standalone template token placeholder (block-level variable)
            // has no CSS syntax of its own; keep it verbatim rather than
            // discarding it as an invalid declaration.
            if (preg_match('/^(?:MJMLTPL\d+END)+$/', $item) === 1) {
                $out .= $item;
                $lastWasAtRuleStatement = false;
                continue;
            }

            $colon = self::findTopLevelColon($item);
            if ($colon === null) {
                continue;
            }

            $property = trim(substr($item, 0, $colon));
            $value = trim(substr($item, $colon + 1));

            if ($property === '') {
                continue;
            }

            $property = preg_replace('/\s+/', '', $property) ?? $property;

            if ($value === '') {
                if (!str_starts_with($property, '--')) {
                    continue;
                }
                $value = ' ';
            } else {
                $value = self::normalizeValue($value);
                if ($value === '' && !str_starts_with($property, '--')) {
                    continue;
                }
            }

            $out .= $property . ':' . $value . ';';
            $lastWasAtRuleStatement = false;

            if (!$isSemicolon && $semiPos === null) {
                // Reached the end of the block without an explicit semicolon.
                break;
            }
        }

        if (str_ends_with($out, ';') && !$lastWasAtRuleStatement) {
            $out = substr($out, 0, -1);
        }

        return $out;
    }

    /**
     * @return array{string, int} Block content and offset after the closing brace.
     */
    private static function extractBalancedBlock(string $css, int $openPos, int $end): array
    {
        $depth = 0;
        $i = $openPos;

        while ($i < $end) {
            $char = $css[$i];

            if ($char === '"' || $char === "'") {
                $i = self::scanString($css, $i);
                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return [substr($css, $openPos + 1, $i - $openPos - 1), $i + 1];
                }
            }

            $i++;
        }

        return [substr($css, $openPos + 1), $end];
    }

    private static function findTopLevelColon(string $item): ?int
    {
        $length = \strlen($item);
        $parenDepth = 0;
        $i = 0;

        while ($i < $length) {
            $char = $item[$i];

            if ($char === '"' || $char === "'") {
                $i = self::scanString($item, $i);
                continue;
            }

            if ($char === '(') {
                $parenDepth++;
            } elseif ($char === ')' && $parenDepth > 0) {
                $parenDepth--;
            } elseif ($char === ':' && $parenDepth === 0) {
                return $i;
            }

            $i++;
        }

        return null;
    }

    private static function scanString(string $input, int $start): int
    {
        $quote = $input[$start];
        $length = \strlen($input);
        $i = $start + 1;

        while ($i < $length) {
            if ($input[$i] === '\\') {
                $i += 2;
                continue;
            }

            if ($input[$i] === $quote) {
                return $i + 1;
            }

            $i++;
        }

        return $length;
    }

    /**
     * Collapse whitespace in a selector or at-rule prelude. Similar to
     * postcss-normalize-whitespace, whitespace inside the selector text is
     * preserved but reduced to single spaces (so `.a, .b` keeps its space).
     */
    private static function normalizeSelector(string $selector): string
    {
        return trim($selector);
    }

    private static function normalizeValue(string $value): string
    {
        if (strpbrk($value, " \t\n\r\f\v\"'(),/!") === false) {
            return $value;
        }

        // PostCSS splits !important from the declaration value and serializes
        // it without preceding whitespace and in lowercase.
        $important = '';
        if (preg_match('/^(.*?)\s*!important\s*$/is', $value, $match) === 1) {
            $value = $match[1];
            $important = '!important';
        }

        // Protect URLs and quoted strings from comma/slash/parenthesis rules.
        $protected = [];
        $tokenTypes = [];
        $protect = static function (array $match, bool $isFunction = false) use (&$protected, &$tokenTypes): string {
            $token = 'MJMLVAL' . \count($protected) . 'END';
            $protected[$token] = $match[0];
            $tokenTypes[$token] = $isFunction;

            return $token;
        };

        $value = preg_replace_callback(
            '/url\((?:[^()"\']+|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')*\)/i',
            static fn(array $match): string => $protect($match, true),
            $value,
        ) ?? $value;

        $value = preg_replace_callback(
            '/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/',
            static fn(array $match): string => $protect($match, false),
            $value,
        ) ?? $value;

        // Protect var()/env()/constant() functions: postcss-normalize-whitespace
        // keeps whitespace inside their parentheses.
        $value = preg_replace_callback(
            '/\b(?:var|env|constant)\((?:[^()]|\([^()]*\))*\)/i',
            static fn(array $match): string => $protect($match, false),
            $value,
        ) ?? $value;

        $value = self::normalizeValueSlashes($value, $tokenTypes);
        $value = preg_replace('/\s+/', ' ', trim($value)) ?? $value;
        $value = preg_replace('/\s*,\s*/', ',', $value) ?? $value;
        $value = preg_replace('/\s*\(\s*/', '(', $value) ?? $value;
        $value = preg_replace('/\s*\)/', ')', $value) ?? $value;

        if ($protected !== []) {
            $value = TemplateSyntax::restore($value, $protected);
        }

        return trim($value) . $important;
    }

    /**
     * Reproduce postcss-normalize-whitespace's handling of declaration
     * dividers: whitespace around "/" is removed, except inside calc() (where
     * "/" is an operator) and except a single space before "/" after a closed
     * function (a postcss-value-parser quirk that preserves it).
     *
     * @param array<string, bool> $tokenTypes
     */
    private static function normalizeValueSlashes(string $value, array $tokenTypes): string
    {
        if (!str_contains($value, '/')) {
            return $value;
        }

        $length = \strlen($value);
        $out = '';
        $stack = [];
        $seenFunction = false;
        $i = 0;
        $slashCount = 0;
        $slashTokens = [];

        while ($i < $length) {
            $char = $value[$i];

            if ($char === 'M' && preg_match('/\GMJMLVAL(\d+)END/', $value, $match, 0, $i) === 1) {
                $token = $match[0];
                $out .= $token;
                $i += \strlen($token);
                if (($tokenTypes[$token] ?? false) && $stack === []) {
                    $seenFunction = true;
                }
                continue;
            }

            if ($char === '(') {
                $prefix = $out;
                $name = '';
                if (preg_match('/([a-zA-Z-]+)\s*$/', $prefix, $nameMatch) === 1) {
                    $name = strtolower($nameMatch[1]);
                }
                $stack[] = $name;
                $out .= $char;
                $i++;
                continue;
            }

            if ($char === ')') {
                array_pop($stack);
                if ($stack === []) {
                    $seenFunction = true;
                }
                $out .= $char;
                $i++;
                continue;
            }

            if ($char === '/') {
                $inCalc = $stack !== [] && $stack[count($stack) - 1] === 'calc';
                if ($inCalc) {
                    $out .= $char;
                    $i++;
                    continue;
                }

                $hadSpaceBefore = $out !== '' && ctype_space($out[\strlen($out) - 1]);
                $out = rtrim($out);
                $i++;
                while ($i < $length && ctype_space($value[$i])) {
                    $i++;
                }

                $token = 'MJMLSLASH' . $slashCount . 'END';
                $slashCount++;
                $slashTokens[$token] = ($hadSpaceBefore && $stack === [] && $seenFunction) ? ' /' : '/';
                $out .= $token;
                continue;
            }

            $out .= $char;
            $i++;
        }

        if ($slashTokens !== []) {
            $out = str_replace(array_keys($slashTokens), array_values($slashTokens), $out);
        }

        return $out;
    }
}
