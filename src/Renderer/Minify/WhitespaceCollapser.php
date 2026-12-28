<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\Minify;

/**
 * @internal
 */
final class WhitespaceCollapser
{
    /** Elements whose inner whitespace is never collapsed. */
    private const NO_WHITESPACE_COLLAPSE_ELEMENTS = [
        'script', 'style', 'pre', 'textarea', 'template',
    ];

    private const NO_TRIM_AROUND_ELEMENTS = [
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'button', 'cite',
        'code', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'label', 'mark',
        'math', 'nobr', 'object', 'q', 'rp', 'rt', 'rtc', 'ruby', 's', 'samp',
        'select', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'svg',
        'textarea', 'time', 'tt', 'u', 'var', 'comment', 'img', 'input', 'wbr',
    ];

    private const NO_TRIM_INSIDE_ELEMENTS = [
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'cite', 'code', 'del',
        'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'label', 'mark', 'nobr', 'q',
        'rp', 'rt', 'rtc', 'ruby', 's', 'samp', 'small', 'span', 'strike',
        'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var',
    ];

    /**
     * @param list<mixed> $nodes
     * @param array{node: array<string, mixed>, prevNode: mixed}|null $parent
     */
    public static function collapse(array &$nodes, string $mode, ?array $parent = null): void
    {
        $count = \count($nodes);
        $parentTag = $parent !== null ? $parent['node']['tag'] : null;

        for ($index = 0; $index < $count; $index++) {
            $node = $nodes[$index];
            $prevNode = $index > 0 ? $nodes[$index - 1] : null;
            $nextNode = $index + 1 < $count ? $nodes[$index + 1] : null;

            if (is_string($node)) {
                $isTopLevel = $parentTag === null || $parentTag === 'html' || $parentTag === 'head';
                $shouldTrim = $isTopLevel || $mode === 'all' || $mode === 'aggressive';
                $nodes[$index] = self::collapseRedundantWhitespaces(
                    $node,
                    $mode,
                    $shouldTrim,
                    $parent,
                    $prevNode,
                    $nextNode,
                );
                continue;
            }

            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $isCollapsible = !in_array($node['tag'], self::NO_WHITESPACE_COLLAPSE_ELEMENTS, true);
            if ($isCollapsible && $node['children'] !== []) {
                $children = $node['children'];
                self::collapse($children, $mode, ['node' => $node, 'prevNode' => $prevNode]);
                $nodes[$index]['children'] = $children;
            }
        }
    }

    /**
     * @param array{node: array<string, mixed>, prevNode: mixed}|null $parent
     */
    private static function collapseRedundantWhitespaces(
        string $text,
        string $mode,
        bool $shouldTrim,
        ?array $parent,
        mixed $prevNode,
        mixed $nextNode,
    ): string {
        if ($text === '') {
            return '';
        }

        if (!self::isCommentString($text)) {
            $text = preg_replace('/[\t\n\f\r ]+/', ' ', $text) ?? $text;
        }

        if (!$shouldTrim) {
            return $text;
        }

        if ($mode === 'all' || $mode === 'conservative') {
            return self::trim($text);
        }

        if (
            $mode === 'aggressive'
            && self::trim($text) === ''
            && (self::isTrimmableAroundNode($prevNode) || $prevNode === null)
            && (self::isTrimmableAroundNode($nextNode) || $nextNode === null)
            && !(self::isCommentNode($prevNode) && self::isCommentNode($nextNode))
        ) {
            return '';
        }

        if (self::isTrimmableAroundNode($nextNode) || $nextNode === null) {
            $text = self::jsRtrim($text);
        }

        $parentTag = $parent !== null ? ($parent['node']['tag'] ?? null) : null;
        if ($parentTag === null || !in_array($parentTag, self::NO_TRIM_INSIDE_ELEMENTS, true)) {
            if ($prevNode === null) {
                $text = self::jsLtrim($text);
            } elseif (is_array($prevNode) && isset($prevNode['tag'])) {
                if (in_array($prevNode['tag'], self::NO_TRIM_AROUND_ELEMENTS, true) && $prevNode['children'] !== []) {
                    $last = $prevNode['children'][\count($prevNode['children']) - 1];
                    $nextStartsWithoutWhitespace = false;
                    if (is_array($nextNode) && isset($nextNode['tag']) && $nextNode['children'] !== []) {
                        $first = $nextNode['children'][0];
                        $nextStartsWithoutWhitespace = is_string($first) && preg_match('/^\s/u', $first) !== 1;
                    }
                    if (is_string($last) && preg_match('/\s$/u', $last) === 1 && ($nextNode === null || $nextStartsWithoutWhitespace)) {
                        $text = self::jsLtrim($text);
                    }
                } elseif (!in_array($prevNode['tag'], self::NO_TRIM_AROUND_ELEMENTS, true)) {
                    $text = self::jsLtrim($text);
                }
            }

            if ($nextNode === null || (is_array($nextNode) && isset($nextNode['tag']) && !in_array($nextNode['tag'], self::NO_TRIM_AROUND_ELEMENTS, true))) {
                $text = self::jsRtrim($text);
            }
        } elseif ($prevNode === null && preg_match('/^\s/u', $text) === 1) {
            $prevOfParent = $parent['prevNode'] ?? null;
            if (is_string($prevOfParent) && preg_match('/\s$/u', $prevOfParent) === 1) {
                $text = self::jsLtrim($text);
            }
        }

        return $text;
    }

    private static function isTrimmableAroundNode(mixed $node): bool
    {
        if ($node === null) {
            return true;
        }
        if (is_string($node)) {
            return self::isCommentString($node);
        }
        if (is_array($node) && isset($node['tag'])) {
            return !in_array($node['tag'], self::NO_TRIM_AROUND_ELEMENTS, true);
        }

        return false;
    }

    private static function isCommentNode(mixed $node): bool
    {
        return is_string($node) && self::isCommentString($node);
    }

    private static function isCommentString(string $text): bool
    {
        return str_starts_with(self::trim($text), '<!--');
    }

    public static function trim(string $text): string
    {
        return preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $text) ?? trim($text);
    }

    private static function jsLtrim(string $text): string
    {
        return preg_replace('/^[\s\x{FEFF}]+/u', '', $text) ?? ltrim($text);
    }

    private static function jsRtrim(string $text): string
    {
        return preg_replace('/[\s\x{FEFF}]+$/u', '', $text) ?? rtrim($text);
    }
}
