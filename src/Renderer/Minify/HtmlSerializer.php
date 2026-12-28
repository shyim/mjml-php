<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\Minify;

/**
 * @internal
 */
final class HtmlSerializer
{
    /** Tags rendered without a closing tag (posthtml-render default). */
    private const SINGLE_TAGS = [
        'area', 'base', 'br', 'col', 'command', 'embed', 'hr', 'img', 'input',
        'keygen', 'link', 'menuitem', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /**
     * @param list<mixed> $nodes
     * @param bool $quoteAttributes Whether to quote attribute values that don't need it
     */
    public static function serialize(array $nodes, bool $quoteAttributes = true): string
    {
        $output = '';

        foreach ($nodes as $node) {
            if (is_string($node)) {
                $output .= $node;
                continue;
            }

            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $tag = $node['tag'];
            $output .= '<' . $tag . self::attributes($node['attrs'], $quoteAttributes) . '>'
                . self::serialize($node['children'], $quoteAttributes);

            if (!in_array(strtolower($tag), self::SINGLE_TAGS, true)) {
                $output .= '</' . $tag . '>';
            }
        }

        return $output;
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    public static function attributes(array $attributes, bool $quote = true): string
    {
        $output = '';

        foreach ($attributes as $name => $value) {
            if ($value === true || ($value === '' && !$quote)) {
                $output .= ' ' . $name;
            } elseif (is_string($value)) {
                $output .= ' ' . $name . '=' . ($quote || preg_match('/[\t\n\f\r "\'`=<>]/', $value) === 1
                    ? '"' . str_replace('"', '&quot;', $value) . '"'
                    : $value);
            }
        }

        return $output;
    }
}
