<?php

declare(strict_types=1);

namespace MjmlPHP\Helper;

/**
 * @internal
 */
final class CssRuleParser
{
    /**
     * @return list<array{prelude: string, body: string, raw: string}>
     */
    public static function parse(string $css): array
    {
        $rules = [];
        $length = strlen($css);
        $i = 0;

        while ($i < $length) {
            $i = self::skipCssTrivia($css, $i);
            if ($i >= $length) {
                break;
            }

            $start = $i;
            $delimiter = self::findCssDelimiter($css, $i);
            if ($delimiter === null) {
                break;
            }

            if ($css[$delimiter] === ';') {
                $i = $delimiter + 1;
                continue;
            }

            $close = self::findClosingBrace($css, $delimiter);
            if ($close === null) {
                break;
            }

            $prelude = trim(substr($css, $start, $delimiter - $start));
            $prelude = trim(preg_replace('/\/\*[\s\S]*?\*\//', '', $prelude) ?? $prelude);
            $rules[] = [
                'prelude' => $prelude,
                'body' => substr($css, $delimiter + 1, $close - $delimiter - 1),
                'raw' => trim(substr($css, $start, $close - $start + 1)),
            ];

            $i = $close + 1;
        }

        return $rules;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function parseDeclarations(string $style): array
    {
        if (strpbrk($style, "\"'(){}") === false) {
            $declarations = explode(';', $style);
        } else {
            $declarations = [];
            $length = strlen($style);
            $start = 0;
            $quote = null;
            $paren = 0;
            $brace = 0;

            for ($i = 0; $i < $length; $i++) {
                $char = $style[$i];

                if ($quote !== null) {
                    if ($char === '\\') {
                        $i++;
                    } elseif ($char === $quote) {
                        $quote = null;
                    }
                    continue;
                }

                if ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '(') {
                    $paren++;
                } elseif ($char === ')') {
                    $paren = max(0, $paren - 1);
                } elseif ($char === '{') {
                    $brace++;
                } elseif ($char === '}') {
                    $brace = max(0, $brace - 1);
                } elseif ($char === ';' && $paren === 0 && $brace === 0) {
                    $declarations[] = substr($style, $start, $i - $start);
                    $start = $i + 1;
                }
            }

            $declarations[] = substr($style, $start);
        }

        $result = [];
        foreach ($declarations as $declaration) {
            $parts = explode(':', trim($declaration), 2);
            if (\count($parts) === 2) {
                $result[] = [trim($parts[0]), trim($parts[1])];
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public static function splitSelectors(string $value): array
    {
        $parts = [];
        $length = strlen($value);
        $start = 0;
        $quote = null;
        $paren = 0;
        $bracket = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $paren++;
            } elseif ($char === ')') {
                $paren = max(0, $paren - 1);
            } elseif ($char === '[') {
                $bracket++;
            } elseif ($char === ']') {
                $bracket = max(0, $bracket - 1);
            } elseif ($char === ',' && $paren === 0 && $bracket === 0) {
                $parts[] = substr($value, $start, $i - $start);
                $start = $i + 1;
            }
        }

        $parts[] = substr($value, $start);

        return $parts;
    }

    private static function skipCssTrivia(string $css, int $i): int
    {
        $length = strlen($css);

        while ($i < $length) {
            if (ctype_space($css[$i])) {
                $i++;
                continue;
            }

            if ($css[$i] === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return $length;
                }
                $i = $end + 2;
                continue;
            }

            break;
        }

        return $i;
    }

    private static function findCssDelimiter(string $css, int $i): ?int
    {
        $length = strlen($css);
        $quote = null;

        for (; $i < $length; $i++) {
            $char = $css[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 1;
            } elseif ($char === '{' || $char === ';') {
                return $i;
            }
        }

        return null;
    }

    private static function findClosingBrace(string $css, int $open): ?int
    {
        $length = strlen($css);
        $depth = 0;
        $quote = null;

        for ($i = $open; $i < $length; $i++) {
            $char = $css[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 1;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }
}
