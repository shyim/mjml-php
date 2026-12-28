<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Renderer\Minify\AttributeProcessor;
use MjmlPHP\Renderer\Minify\HtmlSerializer;
use MjmlPHP\Renderer\Minify\HtmlTreeParser;
use MjmlPHP\Renderer\Minify\WhitespaceCollapser;

/**
 * @internal
 */
final class HtmlMinifier
{
    /**
     * @param array<string, mixed> $options
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    public static function minify(string $html, bool $keepComments, array $options, array $syntaxes): string
    {
        return self::applyAcrossHtmlminFences(
            $html,
            static fn(string $chunk): string => self::minifyChunk($chunk, $keepComments, $options, $syntaxes),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function isWhitespaceCollapseEnabled(array $options): bool
    {
        return self::resolveCollapseMode($options['collapseWhitespace'] ?? true) !== null;
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function isCssMinifyEnabled(array $options): bool
    {
        if (array_key_exists('minifyCss', $options)) {
            $value = $options['minifyCss'];

            if ($value === false || $value === 'false') {
                return false;
            }

            if (is_array($value)) {
                return !array_key_exists('enabled', $value) || (bool) $value['enabled'];
            }

            return $value !== null;
        }

        if (array_key_exists('minifyCSS', $options)) {
            return (bool) $options['minifyCSS'];
        }

        return true;
    }

    /**
     * @param array<string, mixed> $options
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    private static function minifyChunk(string $html, bool $keepComments, array $options, array $syntaxes): string
    {
        $nodes = HtmlTreeParser::parse($html);

        $collapseMode = self::resolveCollapseMode($options['collapseWhitespace'] ?? true);
        if ($collapseMode !== null) {
            WhitespaceCollapser::collapse($nodes, $collapseMode);
        }

        $sortType = self::resolveSortType($options['sortAttributesWithLists'] ?? 'alphabetical');
        if ($sortType !== null) {
            AttributeProcessor::sortLists($nodes, $sortType);
        }

        $cssEnabled = self::isCssMinifyEnabled($options);
        if ($cssEnabled) {
            $styleCache = [];
            self::minifyCssInTree($nodes, $syntaxes, $styleCache);
        }

        $removeComments = $options['removeComments'] ?? ($keepComments ? false : 'safe');
        AttributeProcessor::process($nodes, $options, $removeComments);

        return HtmlSerializer::serialize($nodes);
    }

    private static function resolveCollapseMode(mixed $option): ?string
    {
        if ($option === false || $option === null || $option === 'false' || $option === 'none') {
            return null;
        }

        if ($option === true || $option === 'true') {
            return 'conservative';
        }

        if (is_string($option) && in_array($option, ['all', 'aggressive', 'conservative'], true)) {
            return $option;
        }

        return 'conservative';
    }

    private static function resolveSortType(mixed $option): ?string
    {
        if ($option === false || $option === null) {
            return null;
        }

        if ($option === true || $option === 'alphabetical') {
            return 'alphabetical';
        }

        if ($option === 'frequency') {
            return 'frequency';
        }

        return null;
    }

    /**
     * @param list<mixed> $nodes
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     * @param array<string, string> $styleCache
     */
    private static function minifyCssInTree(array &$nodes, array $syntaxes, array &$styleCache): void
    {
        foreach ($nodes as $index => $node) {
            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $attrs = $node['attrs'];

            if (self::isStyleNode($node) && self::isCssStyleType($attrs)) {
                $css = implode(' ', array_filter($node['children'], 'is_string'));
                if (trim($css) !== '') {
                    $isCdata = str_starts_with(ltrim($css), '<![CDATA[') && str_ends_with(rtrim($css), ']]>');
                    $inner = $css;
                    if ($isCdata) {
                        $trimmed = trim($css);
                        $inner = substr($trimmed, 9, -3);
                    }
                    $minified = CssMinifier::minify($inner, $syntaxes);
                    if ($isCdata) {
                        $minified = '<![CDATA[' . $minified . ']]>';
                    }
                    $nodes[$index]['children'] = [$minified];
                }
            } elseif (isset($attrs['style']) && is_string($attrs['style']) && trim($attrs['style']) !== '') {
                $style = $attrs['style'];
                $nodes[$index]['attrs']['style'] = $styleCache[$style] ??= CssMinifier::minifyStyleAttribute($style, $syntaxes);
            }

            $children = $nodes[$index]['children'];
            self::minifyCssInTree($children, $syntaxes, $styleCache);
            $nodes[$index]['children'] = $children;
        }
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function isStyleNode(array $node): bool
    {
        if ($node['tag'] !== 'style') {
            return false;
        }

        $attrs = $node['attrs'];
        foreach (['amp-boilerplate', 'amp4ads-boilerplate', 'amp4email-boilerplate'] as $ampAttr) {
            if (array_key_exists($ampAttr, $attrs)) {
                return false;
            }
        }

        return $node['children'] !== [];
    }

    /**
     * @param array<string, string|bool> $attrs
     */
    private static function isCssStyleType(array $attrs): bool
    {
        if (!array_key_exists('type', $attrs)) {
            return true;
        }

        $rawType = $attrs['type'];
        if ($rawType === '') {
            return true;
        }
        if (!is_string($rawType)) {
            return false;
        }

        $normalized = strtolower(trim($rawType));

        return preg_match('/^text\/css(?:$|\s*;)/', $normalized) === 1;
    }

    /**
     * Honor `<!-- htmlmin:ignore -->` marker pairs as do-not-minify fences.
     *
     * @param callable(string): string $transform
     */
    private static function applyAcrossHtmlminFences(string $html, callable $transform): string
    {
        /** @var list<string> $ignored */
        $ignored = [];

        $tokenized = preg_replace_callback(
            '/<!--\s*htmlmin:ignore\s*-->([\s\S]*?)<!--\s*htmlmin:ignore\s*-->/i',
            static function (array $match) use (&$ignored): string {
                $token = 'MJMLHTMLIGNORE' . \count($ignored) . 'END';
                $ignored[] = $match[1];

                return $token;
            },
            $html,
        ) ?? $html;

        $tokenized = preg_replace('/\s*<!--\s*htmlmin:ignore\s*-->\s*/i', '', $tokenized) ?? $tokenized;
        $tokenized = $transform($tokenized);

        if ($ignored !== []) {
            $tokenized = preg_replace_callback(
                '/MJMLHTMLIGNORE(\d+)END/',
                static function (array $match) use ($ignored): string {
                    $index = (int) $match[1];

                    return $ignored[$index] ?? $match[0];
                },
                $tokenized,
            ) ?? $tokenized;
        }

        return $tokenized;
    }
}
