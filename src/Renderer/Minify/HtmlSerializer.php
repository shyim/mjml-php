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
     */
    public static function serialize(array $nodes): string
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
            $output .= '<' . $tag;

            foreach ($node['attrs'] as $name => $value) {
                if ($value === true) {
                    $output .= ' ' . $name;
                } elseif (is_string($value)) {
                    $output .= ' ' . $name . '="' . str_replace('"', '&quot;', $value) . '"';
                }
            }

            if (in_array(strtolower($tag), self::SINGLE_TAGS, true)) {
                $output .= '>' . self::serialize($node['children']);
            } else {
                $output .= '>' . self::serialize($node['children']) . '</' . $tag . '>';
            }
        }

        return $output;
    }
}
