<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\Minify;

/**
 * @internal
 */
final class HtmlTreeParser
{
    /** Void elements closed immediately by the HTML parser. */
    private const HTML_VOID_ELEMENTS = [
        'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'command', 'embed',
        'frame', 'hr', 'img', 'input', 'isindex', 'keygen', 'link', 'menuitem',
        'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Raw-text / RCDATA elements whose content is not parsed as markup. */
    private const RAW_TEXT_ELEMENTS = ['script', 'style', 'textarea', 'title'];

    /** Tags that implicitly close an open element, matching htmlparser2. */
    private const OPEN_IMPLIES_CLOSE = [
        'tr' => ['tr', 'th', 'td'],
        'th' => ['th'],
        'td' => ['thead', 'th', 'td'],
        'body' => ['head', 'link', 'script'],
        'li' => ['li'],
        'p' => ['p'],
        'h1' => ['p'],
        'h2' => ['p'],
        'h3' => ['p'],
        'h4' => ['p'],
        'h5' => ['p'],
        'h6' => ['p'],
        'select' => ['select'],
        'input' => ['select', 'option'],
        'output' => ['select', 'option'],
        'button' => ['select', 'option'],
        'datalist' => ['select', 'option'],
        'textarea' => ['select', 'option'],
        'option' => ['option'],
        'optgroup' => ['optgroup', 'option'],
        'dd' => ['dt', 'dd'],
        'dt' => ['dt', 'dd'],
        'address' => ['p'],
        'article' => ['p'],
        'aside' => ['p'],
        'blockquote' => ['p'],
        'details' => ['p'],
        'div' => ['p'],
        'dl' => ['p'],
        'fieldset' => ['p'],
        'figcaption' => ['p'],
        'figure' => ['p'],
        'footer' => ['p'],
        'form' => ['p'],
        'header' => ['p'],
        'hr' => ['p'],
        'main' => ['p'],
        'nav' => ['p'],
        'ol' => ['p'],
        'pre' => ['p'],
        'section' => ['p'],
        'table' => ['p'],
        'ul' => ['p'],
        'rt' => ['rt', 'rp'],
        'rp' => ['rt', 'rp'],
    ];

    /**
     * Parse HTML into a posthtml-like tree: text/comments/doctypes are strings,
     * elements are `['tag' => string, 'attrs' => array<string, string|bool>, 'children' => list]`.
     *
     * @return list<mixed>
     */
    public static function parse(string $html): array
    {
        $position = 0;

        return self::parseNodes($html, $position, null, []);
    }

    /**
     * @param list<string> $ancestors
     * @return list<mixed>
     */
    private static function parseNodes(string $html, int &$position, ?string $endTag, array $ancestors): array
    {
        $nodes = [];
        $length = \strlen($html);

        while ($position < $length) {
            $lt = strpos($html, '<', $position);
            if ($lt === false) {
                self::appendText($nodes, substr($html, $position));
                $position = $length;
                break;
            }

            if ($lt > $position) {
                self::appendText($nodes, substr($html, $position, $lt - $position));
            }
            $position = $lt;

            if (substr($html, $position, 4) === '<!--') {
                $end = strpos($html, '-->', $position + 4);
                if ($end === false) {
                    self::appendText($nodes, substr($html, $position));
                    $position = $length;
                    break;
                }
                $nodes[] = substr($html, $position, $end - $position + 3);
                $position = $end + 3;
                continue;
            }

            if (substr($html, $position, 9) === '<![CDATA[') {
                $end = strpos($html, ']]>', $position + 9);
                if ($end === false) {
                    self::appendText($nodes, substr($html, $position));
                    $position = $length;
                    break;
                }
                $nodes[] = substr($html, $position, $end - $position + 3);
                $position = $end + 3;
                continue;
            }

            if (substr($html, $position, 2) === '<!' || substr($html, $position, 2) === '<?') {
                $end = strpos($html, '>', $position + 2);
                if ($end === false) {
                    self::appendText($nodes, substr($html, $position));
                    $position = $length;
                    break;
                }
                $nodes[] = substr($html, $position, $end - $position + 1);
                $position = $end + 1;
                continue;
            }

            if (preg_match('/\G<\/([a-zA-Z][^\s\/>]*)[^>]*>/', $html, $match, 0, $position) === 1) {
                $closingLower = strtolower($match[1]);
                if ($endTag !== null && strcasecmp($match[1], $endTag) === 0) {
                    $position += \strlen($match[0]);

                    return $nodes;
                }
                if (in_array($closingLower, $ancestors, true)) {
                    return $nodes;
                }
                $position += \strlen($match[0]);
                continue;
            }

            if (preg_match('/\G<([a-zA-Z][^\s\/>]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $html, $match, 0, $position) === 1) {
                $tag = $match[1];
                $lowerTag = strtolower($tag);
                if (
                    $endTag !== null
                    && in_array(strtolower($endTag), self::OPEN_IMPLIES_CLOSE[$lowerTag] ?? [], true)
                ) {
                    return $nodes;
                }

                $position += \strlen($match[0]);
                $attributePart = $match[2];
                $trimmed = rtrim($attributePart);
                if (str_ends_with($trimmed, '/')) {
                    $attributePart = substr($trimmed, 0, -1);
                }

                $attrs = self::parseAttributes($attributePart);

                if (in_array($lowerTag, self::RAW_TEXT_ELEMENTS, true)) {
                    if (preg_match('/<\/' . preg_quote($tag, '/') . '\s*>/i', $html, $closeMatch, \PREG_OFFSET_CAPTURE, $position) === 1) {
                        $content = substr($html, $position, $closeMatch[0][1] - $position);
                        $position = $closeMatch[0][1] + \strlen($closeMatch[0][0]);
                    } else {
                        $content = substr($html, $position);
                        $position = $length;
                    }
                    $nodes[] = [
                        'tag' => $tag,
                        'attrs' => $attrs,
                        'children' => $content === '' ? [] : [$content],
                    ];
                    continue;
                }

                if (in_array($lowerTag, self::HTML_VOID_ELEMENTS, true)) {
                    $nodes[] = ['tag' => $tag, 'attrs' => $attrs, 'children' => []];
                    continue;
                }

                $nextAncestors = $ancestors;
                if ($endTag !== null) {
                    $nextAncestors[] = strtolower($endTag);
                }
                $children = self::parseNodes($html, $position, $tag, $nextAncestors);
                $nodes[] = ['tag' => $tag, 'attrs' => $attrs, 'children' => $children];
                continue;
            }

            self::appendText($nodes, '<');
            $position++;
        }

        return $nodes;
    }

    /**
     * @param list<mixed> $nodes
     */
    private static function appendText(array &$nodes, string $text): void
    {
        if ($text === '') {
            return;
        }

        $lastIndex = \count($nodes) - 1;
        if ($lastIndex >= 0 && is_string($nodes[$lastIndex]) && !str_starts_with($nodes[$lastIndex], '<!--')) {
            $nodes[$lastIndex] .= $text;

            return;
        }

        $nodes[] = $text;
    }

    /**
     * @return array<string, string>
     */
    private static function parseAttributes(string $attributePart): array
    {
        $attrs = [];
        $length = \strlen($attributePart);
        $i = 0;

        while ($i < $length) {
            while ($i < $length && ctype_space($attributePart[$i])) {
                $i++;
            }
            if ($i >= $length) {
                break;
            }

            $nameStart = $i;
            while ($i < $length && !ctype_space($attributePart[$i]) && $attributePart[$i] !== '=' && $attributePart[$i] !== '/') {
                $i++;
            }
            $name = substr($attributePart, $nameStart, $i - $nameStart);
            if ($name === '') {
                $i++;
                continue;
            }

            while ($i < $length && ctype_space($attributePart[$i])) {
                $i++;
            }

            $value = '';
            if ($i < $length && $attributePart[$i] === '=') {
                $i++;
                while ($i < $length && ctype_space($attributePart[$i])) {
                    $i++;
                }

                if ($i < $length && ($attributePart[$i] === '"' || $attributePart[$i] === "'")) {
                    $quote = $attributePart[$i];
                    $i++;
                    $valueStart = $i;
                    while ($i < $length && $attributePart[$i] !== $quote) {
                        $i++;
                    }
                    $value = substr($attributePart, $valueStart, $i - $valueStart);
                    if ($i < $length) {
                        $i++;
                    }
                } else {
                    $valueStart = $i;
                    while ($i < $length && !ctype_space($attributePart[$i])) {
                        $i++;
                    }
                    $value = substr($attributePart, $valueStart, $i - $valueStart);
                    if (str_ends_with($value, '/')) {
                        $value = substr($value, 0, -1);
                    }
                }
            }

            $attrs[$name] = str_replace('&quot;', '"', $value);
        }

        return $attrs;
    }
}
