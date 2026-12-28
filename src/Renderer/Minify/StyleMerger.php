<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\Minify;

/**
 * Merges style tags that apply to the same media into the first one.
 *
 * @internal
 */
final class StyleMerger
{
    private const KEEP_ATTRIBUTES = ['scoped', 'integrity', 'amp-boilerplate', 'amp4ads-boilerplate', 'amp4email-boilerplate'];

    /**
     * @param list<mixed> $nodes
     * @return list<mixed>
     */
    public static function merge(array $nodes): array
    {
        $css = [];
        self::collect($nodes, $css);

        return self::apply($nodes, $css);
    }

    /**
     * @param array<mixed> $nodes
     * @param array<string, list<string>> $css CSS by the kind of style tag it is in
     */
    private static function collect(array $nodes, array &$css): void
    {
        foreach ($nodes as $node) {
            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $key = self::key($node);
            if ($key !== null) {
                $css[$key][] = self::css($node);
            } else {
                self::collect($node['children'], $css);
            }
        }
    }

    /**
     * @param array<mixed> $nodes
     * @param array<string, list<string>> $css
     * @return list<mixed>
     */
    private static function apply(array $nodes, array &$css): array
    {
        $result = [];

        foreach ($nodes as $node) {
            if (is_array($node) && isset($node['tag'])) {
                $key = self::key($node);
                if ($key === null) {
                    $node['children'] = self::apply($node['children'], $css);
                } elseif ($css[$key] !== []) {
                    $node['children'] = [implode(' ', $css[$key])];
                    $css[$key] = [];
                } else {
                    continue;
                }
            }

            $result[] = $node;
        }

        return $result;
    }

    /** @param array<mixed> $node */
    private static function css(array $node): string
    {
        return implode('', array_filter($node['children'], 'is_string'));
    }

    /**
     * What style tags must have in common to be merged, or null if the node must stay as it is.
     *
     * @param array<mixed> $node
     */
    private static function key(array $node): ?string
    {
        $css = $node['tag'] === 'style' ? self::css($node) : '';
        $attributes = $node['attrs'];

        // Browsers ignore an import that comes after other rules
        if ($css === '' || stripos($css, '@import') !== false || array_intersect_key($attributes, array_flip(self::KEEP_ATTRIBUTES)) !== []) {
            return null;
        }

        foreach (['type' => 'text/css', 'media' => 'all'] as $name => $default) {
            $value = $attributes[$name] ?? '';
            $value = is_string($value) ? strtolower(preg_replace('/\s+/', ' ', trim($value)) ?? $value) : '';
            $attributes[$name] = $value === '' ? $default : $value;
        }
        ksort($attributes);

        return serialize($attributes);
    }
}
