<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

/**
 * HTML beautifier approximating MJML's `js-beautify` output (2-space indent,
 * block elements on their own lines, verbatim conditional comments / style /
 * pre / textarea content).
 *
 * @internal
 */
final class HtmlFormatter
{
    /** @var list<string> */
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
        'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** @var list<string> */
    private const RAW_ELEMENTS = ['style', 'pre', 'textarea', 'script'];

    /** @var list<string> */
    private const INLINE_ELEMENTS = [
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'br', 'button',
        'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'img', 'input',
        'ins', 'kbd', 'label', 'mark', 'math', 'nobr', 'object', 'option',
        'output', 'q', 'rp', 'rt', 'rtc', 'ruby', 's', 'samp', 'select',
        'small', 'span', 'strike', 'strong', 'sub', 'sup', 'svg', 'time',
        'tt', 'u', 'var', 'wbr',
    ];

    public static function beautify(string $html): string
    {
        // htmlmin:ignore markers are only meaningful to the minifier.
        $html = preg_replace('/<!--\s*htmlmin:ignore\s*-->/i', '', $html) ?? $html;

        // Preserve arbitrary content before <!doctype> (mj-raw file-start).
        $prefix = '';
        if (preg_match('/<!doctype\s/i', $html, $matches, \PREG_OFFSET_CAPTURE) === 1) {
            $offset = $matches[0][1];
            if ($offset > 0) {
                $prefix = substr($html, 0, $offset);
                $html = substr($html, $offset);
            }
        }

        $tokens = self::tokenize($html);
        $pos = 0;
        $nodes = self::parseNodes($tokens, $pos, null);

        $lines = [];
        foreach ($nodes as $node) {
            $type = $node['type'];

            if ($type === 'text') {
                $text = self::collapseText((string) ($node['raw'] ?? ''));
                if (trim($text) === '') {
                    continue;
                }
                $lines[] = trim($text);
                continue;
            }

            $rendered = self::renderNode($node, 0);
            if ($rendered !== '') {
                $lines[] = $rendered;
            }
        }

        return $prefix . implode("\n", $lines) . "\n";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function tokenize(string $html): array
    {
        $tokens = [];
        $text = '';
        $length = \strlen($html);
        $i = 0;

        while ($i < $length) {
            if ($html[$i] !== '<') {
                $text .= $html[$i];
                $i++;
                continue;
            }

            $rest = substr($html, $i);

            if (preg_match('/^<!doctype\b[^>]*>/i', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $tokens[] = ['type' => 'doctype', 'raw' => $matches[0]];
                $i += \strlen($matches[0]);
                continue;
            }

            if (preg_match('/^<!--[\s\S]*?-->/', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $tokens[] = ['type' => 'comment', 'raw' => $matches[0]];
                $i += \strlen($matches[0]);
                continue;
            }

            if (preg_match('/^<!\[CDATA\[[\s\S]*?\]\]>/', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $tokens[] = ['type' => 'text', 'raw' => $matches[0]];
                $i += \strlen($matches[0]);
                continue;
            }

            if (preg_match('/^<\?[\s\S]*?\?>/', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $tokens[] = ['type' => 'text', 'raw' => $matches[0]];
                $i += \strlen($matches[0]);
                continue;
            }

            if (preg_match('/^<\/\s*([a-zA-Z][a-zA-Z0-9:-]*)\s*>/', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $tokens[] = ['type' => 'end', 'name' => $matches[1]];
                $i += \strlen($matches[0]);
                continue;
            }

            if (preg_match('/^<([a-zA-Z][a-zA-Z0-9:-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>/', $rest, $matches) === 1) {
                self::flushText($tokens, $text);
                $raw = $matches[0];
                $name = $matches[1];
                $selfClosing = preg_match('/\/\s*>$/', $raw) === 1;
                $lowerName = strtolower($name);

                if (!$selfClosing && in_array($lowerName, self::RAW_ELEMENTS, true)) {
                    $closePattern = '#</\s*' . preg_quote($name, '#') . '\s*>#i';
                    $contentStart = $i + \strlen($raw);
                    if (preg_match($closePattern, $html, $closeMatches, \PREG_OFFSET_CAPTURE, $contentStart) === 1) {
                        $closeStart = $closeMatches[0][1];
                        $content = substr($html, $contentStart, $closeStart - $contentStart);
                        $close = $closeMatches[0][0];

                        $tokens[] = [
                            'type' => 'raw-element',
                            'name' => $name,
                            'open' => $raw,
                            'content' => $content,
                            'close' => $close,
                        ];
                        $i = $closeStart + \strlen($close);
                        continue;
                    }
                }

                $tokens[] = [
                    'type' => 'start',
                    'name' => $name,
                    'raw' => $raw,
                    'void' => $selfClosing || in_array($lowerName, self::VOID_ELEMENTS, true),
                ];
                $i += \strlen($raw);
                continue;
            }

            $text .= '<';
            $i++;
        }

        self::flushText($tokens, $text);

        return $tokens;
    }

    /**
     * @param list<array<string, mixed>> $tokens
     */
    private static function flushText(array &$tokens, string &$text): void
    {
        if ($text === '') {
            return;
        }

        $tokens[] = ['type' => 'text', 'raw' => $text];
        $text = '';
    }

    /**
     * @param list<array<string, mixed>> $tokens
     * @return list<array<string, mixed>>
     */
    private static function parseNodes(array $tokens, int &$pos, ?string $endTag): array
    {
        $nodes = [];
        $count = \count($tokens);

        while ($pos < $count) {
            $token = $tokens[$pos];
            $type = $token['type'];

            if ($type === 'end') {
                $pos++;
                if ($endTag !== null && strcasecmp((string) $token['name'], $endTag) === 0) {
                    return $nodes;
                }
                continue;
            }

            if ($type === 'start') {
                $pos++;
                $name = (string) $token['name'];

                if (($token['void'] ?? false) === true) {
                    $nodes[] = [
                        'type' => 'element',
                        'name' => $name,
                        'open' => (string) $token['raw'],
                        'children' => [],
                        'void' => true,
                    ];
                    continue;
                }

                $children = self::parseNodes($tokens, $pos, $name);
                $nodes[] = [
                    'type' => 'element',
                    'name' => $name,
                    'open' => (string) $token['raw'],
                    'children' => $children,
                    'void' => false,
                ];
                continue;
            }

            $pos++;
            $nodes[] = $token;
        }

        return $nodes;
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function renderNode(array $node, int $depth): string
    {
        $pad = str_repeat('  ', $depth);
        $type = (string) $node['type'];

        if ($type === 'text') {
            $text = self::collapseText((string) ($node['raw'] ?? ''));
            if (trim($text) === '') {
                return '';
            }

            return $pad . trim($text);
        }

        if ($type === 'comment' || $type === 'doctype') {
            return $pad . (string) $node['raw'];
        }

        if ($type === 'raw-element') {
            return self::renderRawElement($node, $depth);
        }

        if ($type === 'element') {
            return self::renderElement($node, $depth);
        }

        return '';
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function renderRawElement(array $node, int $depth): string
    {
        $pad = str_repeat('  ', $depth);
        $name = strtolower((string) $node['name']);
        $open = (string) $node['open'];
        $close = (string) $node['close'];
        $content = (string) $node['content'];

        if ($name === 'style' || $name === 'script') {
            $trimmed = preg_replace('/^(?:[ \t]*\r?\n)+/', '', $content) ?? $content;
            $trimmed = preg_replace('/(?:\r?\n[ \t]*)+$/', '', $trimmed) ?? $trimmed;
            if (trim($trimmed) === '') {
                return $pad . $open . $close;
            }

            return $pad . $open . "\n" . $trimmed . "\n" . $pad . $close;
        }

        // <pre> and <textarea> content is whitespace-significant.
        return $pad . $open . $content . $close;
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function renderElement(array $node, int $depth): string
    {
        $pad = str_repeat('  ', $depth);
        $name = (string) $node['name'];
        $open = (string) $node['open'];

        if (($node['void'] ?? false) === true) {
            return $pad . $open;
        }

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        if ($children === []) {
            return $pad . $open . '</' . $name . '>';
        }

        if (self::canRenderInline($children)) {
            return $pad . $open . self::renderInlineChildren($children) . '</' . $name . '>';
        }

        $lines = [$pad . $open];
        foreach ($children as $child) {
            $rendered = self::renderNode($child, $depth + 1);
            if ($rendered !== '') {
                $lines[] = $rendered;
            }
        }
        $lines[] = $pad . '</' . $name . '>';

        return implode("\n", $lines);
    }

    /**
     * @param list<array<string, mixed>> $children
     */
    private static function canRenderInline(array $children): bool
    {
        foreach ($children as $child) {
            $type = (string) $child['type'];

            if ($type === 'text') {
                continue;
            }

            if ($type !== 'element') {
                return false;
            }

            $name = strtolower((string) $child['name']);
            if (!in_array($name, self::INLINE_ELEMENTS, true)) {
                return false;
            }

            if (($child['void'] ?? false) === true) {
                continue;
            }

            /** @var list<array<string, mixed>> $grandChildren */
            $grandChildren = $child['children'] ?? [];
            if (!self::canRenderInline($grandChildren)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $children
     */
    private static function renderInlineChildren(array $children): string
    {
        $out = '';

        foreach ($children as $child) {
            $type = (string) $child['type'];

            if ($type === 'text') {
                $out .= self::collapseText((string) ($child['raw'] ?? ''));
                continue;
            }

            if ($type === 'comment') {
                $out .= (string) $child['raw'];
                continue;
            }

            if ($type === 'raw-element') {
                $out .= (string) $child['open'] . (string) $child['content'] . (string) $child['close'];
                continue;
            }

            if ($type === 'element') {
                $name = (string) $child['name'];
                $open = (string) $child['open'];

                if (($child['void'] ?? false) === true) {
                    $out .= $open;
                    continue;
                }

                /** @var list<array<string, mixed>> $grandChildren */
                $grandChildren = $child['children'] ?? [];
                $out .= $open . self::renderInlineChildren($grandChildren) . '</' . $name . '>';
            }
        }

        return trim($out, " \t\n\r\f");
    }

    private static function collapseText(string $text): string
    {
        return preg_replace('/[\t\n\r\f ]+/', ' ', $text) ?? $text;
    }
}
