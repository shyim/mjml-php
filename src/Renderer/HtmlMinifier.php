<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Helper\TemplateSyntax;

/**
 * HTML minifier approximating MJML's htmlnano setup:
 * `collapseWhitespace`, `minifyCss` (cssnano-preset-lite), `minifyJs: false`,
 * `removeEmptyAttributes`, and `removeComments`.
 */
final class HtmlMinifier
{
    /** Downlevel-hidden conditional comment (`<!--[if ...]>...<![endif]-->`). */
    private const CONDITIONAL_COMMENT_PATTERN = '<!--\[if\s[^\]]*\]>(?!<!-->)[\s\S]*?<!\[endif\]-->';

    /** Regions whose contents must not be whitespace-collapsed. */
    private const PROTECTED_REGION = '/(<style\b[^>]*>[\s\S]*?<\/style\s*>|<pre\b[^>]*>[\s\S]*?<\/pre\s*>|<textarea\b[^>]*>[\s\S]*?<\/textarea\s*>|' . self::CONDITIONAL_COMMENT_PATTERN . ')/i';

    /** Attributes htmlnano's removeEmptyAttributes is allowed to remove. `null` = any tag. */
    private const SAFE_TO_REMOVE_ATTRS = [
        'id' => null,
        'class' => null,
        'style' => null,
        'title' => null,
        'lang' => null,
        'dir' => null,
        'abbr' => ['th'],
        'accept' => ['input'],
        'accept-charset' => ['form'],
        'charset' => ['meta', 'script'],
        'action' => ['form'],
        'cols' => ['textarea'],
        'colspan' => ['td', 'th'],
        'coords' => ['area'],
        'dirname' => ['input', 'textarea'],
        'dropzone' => null,
        'headers' => ['td', 'th'],
        'form' => ['button', 'fieldset', 'input', 'keygen', 'object', 'output', 'select', 'textarea'],
        'formaction' => ['button', 'input'],
        'height' => ['canvas', 'embed', 'iframe', 'img', 'input', 'object', 'video'],
        'high' => ['meter'],
        'href' => ['link'],
        'list' => ['input'],
        'low' => ['meter'],
        'manifest' => ['html'],
        'max' => ['meter', 'progress'],
        'maxlength' => ['input', 'textarea'],
        'menu' => ['button'],
        'min' => ['meter'],
        'minlength' => ['input', 'textarea'],
        'name' => ['button', 'fieldset', 'input', 'keygen', 'output', 'select', 'textarea', 'form', 'map', 'meta', 'param', 'slot'],
        'pattern' => ['input'],
        'ping' => ['a', 'area'],
        'placeholder' => ['input', 'textarea'],
        'poster' => ['video'],
        'rel' => ['a', 'area', 'link'],
        'rows' => ['textarea'],
        'rowspan' => ['td', 'th'],
        'size' => ['input', 'select'],
        'span' => ['col', 'colgroup'],
        'src' => ['audio', 'embed', 'iframe', 'img', 'input', 'script', 'source', 'track', 'video'],
        'start' => ['ol'],
        'tabindex' => null,
        'type' => ['a', 'link', 'button', 'embed', 'object', 'script', 'source', 'style', 'input', 'menu', 'menuitem', 'ol'],
        'value' => ['button', 'input', 'li'],
        'width' => ['canvas', 'embed', 'iframe', 'img', 'input', 'object', 'video'],
    ];

    /**
     * @param array<string, mixed> $options
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    public static function minify(string $html, bool $keepComments, array $options, array $syntaxes): string
    {
        $collapseWhitespace = (bool) ($options['collapseWhitespace'] ?? true);
        $removeEmptyAttributes = (bool) ($options['removeEmptyAttributes'] ?? true);
        $cssEnabled = self::isCssMinifyEnabled($options);
        $removeComments = $options['removeComments'] ?? ($keepComments ? false : 'safe');

        $transform = static function (string $chunk) use (
            $collapseWhitespace,
            $removeEmptyAttributes,
            $cssEnabled,
            $removeComments,
            $syntaxes,
        ): string {
            return self::minifyChunk(
                $chunk,
                $collapseWhitespace,
                $removeEmptyAttributes,
                $cssEnabled,
                $removeComments,
                $syntaxes,
            );
        };

        return self::applyAcrossHtmlminFences($html, $transform);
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
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    private static function minifyChunk(
        string $html,
        bool $collapseWhitespace,
        bool $removeEmptyAttributes,
        bool $cssEnabled,
        mixed $removeComments,
        array $syntaxes,
    ): string {
        /** @var array<string, string> $placeholders */
        $placeholders = [];

        $tokenized = preg_replace_callback(
            self::PROTECTED_REGION,
            static function (array $match) use (&$placeholders, $cssEnabled, $syntaxes): string {
                $token = '<mjmlphp-protected-' . \count($placeholders) . '/>';
                $placeholders[$token] = self::minifyProtectedSegment($match[0], $cssEnabled, $syntaxes);

                return $token;
            },
            $html,
        );

        if (!is_string($tokenized)) {
            $tokenized = $html;
        }

        $tokenized = self::removeComments($tokenized, $removeComments);

        if ($collapseWhitespace) {
            $tokenized = preg_replace('/>\s+</', '><', $tokenized) ?? $tokenized;
            $tokenized = self::collapseTextWhitespace($tokenized);
        }

        if ($cssEnabled || $removeEmptyAttributes) {
            $tokenized = self::transformOpeningTags(
                $tokenized,
                static function (string $tag) use ($removeEmptyAttributes, $cssEnabled, $syntaxes): string {
                    return self::minifyTag($tag, $removeEmptyAttributes, $cssEnabled, $syntaxes);
                },
            );
        }

        if ($placeholders !== []) {
            $tokenized = TemplateSyntax::restore($tokenized, $placeholders);
        }

        return trim($tokenized);
    }

    /**
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    private static function minifyProtectedSegment(string $segment, bool $cssEnabled, array $syntaxes): string
    {
        if (!$cssEnabled || preg_match('/^<style\b[^>]*>([\s\S]*?)<\/style\s*>$/i', $segment, $matches) !== 1) {
            return $segment;
        }

        $openEnd = strpos($segment, '>');
        if ($openEnd === false) {
            return $segment;
        }

        $openTag = substr($segment, 0, $openEnd + 1);
        $closeStart = strrpos($segment, '</style');
        if ($closeStart === false) {
            return $segment;
        }

        $css = substr($segment, $openEnd + 1, $closeStart - $openEnd - 1);
        $closeTag = substr($segment, $closeStart);

        return $openTag . CssMinifier::minify($css, $syntaxes) . $closeTag;
    }

    private static function collapseTextWhitespace(string $html): string
    {
        $out = '';
        $length = \strlen($html);
        $i = 0;
        $textStart = 0;

        while ($i < $length) {
            if ($html[$i] !== '<') {
                $i++;
                continue;
            }

            $out .= self::collapseText(substr($html, $textStart, $i - $textStart));
            $tagStart = $i;
            $quote = null;
            $i++;

            while ($i < $length) {
                $char = $html[$i];
                if ($quote !== null) {
                    if ($char === $quote) {
                        $quote = null;
                    }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '>') {
                    $i++;
                    break;
                }
                $i++;
            }

            $out .= substr($html, $tagStart, $i - $tagStart);
            $textStart = $i;
        }

        return $out . self::collapseText(substr($html, $textStart));
    }

    private static function collapseText(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        return preg_replace('/[\t\r\n\f ]+/', ' ', $text) ?? $text;
    }

    private static function removeComments(string $html, mixed $removeComments): string
    {
        if ($removeComments === false || $removeComments === null || $removeComments === '') {
            return $html;
        }

        $safeOnly = is_string($removeComments) && strtolower($removeComments) === 'safe';

        return preg_replace_callback(
            '/<!--[\s\S]*?-->/',
            static function (array $match) use ($safeOnly): string {
                $comment = $match[0];

                if ($safeOnly && self::isSafeComment($comment)) {
                    return $comment;
                }

                return '';
            },
            $html,
        ) ?? $html;
    }

    private static function isSafeComment(string $comment): bool
    {
        $body = substr($comment, 4, -3);

        if (self::isConditionalComment($body)) {
            return true;
        }

        if (preg_match('/^\s*\/?\s*noindex\s*$/i', $body) === 1) {
            return true;
        }

        if (preg_match('/^\s*\/?\s*sse\s*$/i', $body) === 1) {
            return true;
        }

        return preg_match('/^\s*more\b/i', $body) === 1;
    }

    private static function isConditionalComment(string $body): bool
    {
        $trimmed = ltrim($body);

        return str_starts_with($trimmed, '[if')
            || str_starts_with($trimmed, '<![endif')
            || str_starts_with($trimmed, '[endif');
    }

    /**
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    private static function minifyTag(string $tag, bool $removeEmptyAttributes, bool $cssEnabled, array $syntaxes): string
    {
        if (str_starts_with($tag, '</')) {
            return $tag;
        }

        $parsed = self::parseTag($tag);
        if ($parsed === null) {
            return $tag;
        }

        $tagName = strtolower($parsed['name']);
        $changed = false;
        $attrs = [];

        foreach ($parsed['attrs'] as $attr) {
            $name = $attr['name'];
            $lowerName = strtolower($name);
            $value = $attr['value'];

            if ($cssEnabled && $lowerName === 'style' && $value !== null) {
                $minified = CssMinifier::minifyStyleAttribute($value, $syntaxes);
                if ($minified !== $value) {
                    $value = $minified;
                    $changed = true;
                }
            }

            if (
                $removeEmptyAttributes
                && self::isRemovableAttribute($lowerName, $tagName)
                && ($value === null || trim($value) === '')
            ) {
                $changed = true;
                continue;
            }

            $attr['value'] = $value;
            $attrs[] = $attr;
        }

        if (!$changed) {
            return $tag;
        }

        $parsed['attrs'] = $attrs;

        return self::serializeTag($parsed);
    }

    private static function isRemovableAttribute(string $name, string $tagName): bool
    {
        if (preg_match('/^on[a-z]/i', $name) === 1) {
            return true;
        }

        if (!array_key_exists($name, self::SAFE_TO_REMOVE_ATTRS)) {
            return false;
        }

        $allowedTags = self::SAFE_TO_REMOVE_ATTRS[$name];

        return $allowedTags === null || in_array($tagName, $allowedTags, true);
    }

    /**
     * Transform opening tags (respecting quoted attribute values) via callback.
     *
     * @param callable(string): string $transform
     */
    private static function transformOpeningTags(string $html, callable $transform): string
    {
        $out = '';
        $length = \strlen($html);
        $i = 0;

        while ($i < $length) {
            $lt = strpos($html, '<', $i);
            if ($lt === false) {
                $out .= substr($html, $i);
                break;
            }

            $out .= substr($html, $i, $lt - $i);
            $next = $html[$lt + 1] ?? '';

            if (!ctype_alpha($next) && $next !== '/') {
                $out .= '<';
                $i = $lt + 1;
                continue;
            }

            $j = $lt + 1;
            $quote = null;
            while ($j < $length) {
                $char = $html[$j];
                if ($quote !== null) {
                    if ($char === $quote) {
                        $quote = null;
                    }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '>') {
                    break;
                }
                $j++;
            }

            if ($j >= $length) {
                $out .= substr($html, $lt);
                break;
            }

            $tag = substr($html, $lt, $j - $lt + 1);
            $out .= $transform($tag);
            $i = $j + 1;
        }

        return $out;
    }

    /**
     * @return array{name: string, selfClosing: bool, attrs: list<array{name: string, value: ?string, quote: string}>}|null
     */
    private static function parseTag(string $tag): ?array
    {
        if (str_starts_with($tag, '</') || !str_ends_with($tag, '>')) {
            return null;
        }

        $inner = substr($tag, 1, -1);
        $length = \strlen($inner);
        $selfClosing = false;

        $trimmed = rtrim($inner);
        if (str_ends_with($trimmed, '/')) {
            $selfClosing = true;
            $inner = substr($trimmed, 0, -1);
            $length = \strlen($inner);
        }

        $i = 0;
        while ($i < $length && !ctype_space($inner[$i])) {
            $i++;
        }

        $name = substr($inner, 0, $i);
        if ($name === '') {
            return null;
        }

        $attrs = [];
        while ($i < $length) {
            while ($i < $length && ctype_space($inner[$i])) {
                $i++;
            }

            if ($i >= $length) {
                break;
            }

            $nameStart = $i;
            while ($i < $length && !ctype_space($inner[$i]) && $inner[$i] !== '=') {
                $i++;
            }

            $attrName = substr($inner, $nameStart, $i - $nameStart);
            if ($attrName === '') {
                $i++;
                continue;
            }

            while ($i < $length && ctype_space($inner[$i])) {
                $i++;
            }

            $value = null;
            $quote = '"';

            if ($i < $length && $inner[$i] === '=') {
                $i++;
                while ($i < $length && ctype_space($inner[$i])) {
                    $i++;
                }

                if ($i < $length && ($inner[$i] === '"' || $inner[$i] === "'")) {
                    $quote = $inner[$i];
                    $i++;
                    $valueStart = $i;
                    while ($i < $length && $inner[$i] !== $quote) {
                        $i++;
                    }
                    $value = substr($inner, $valueStart, $i - $valueStart);
                    if ($i < $length) {
                        $i++;
                    }
                } else {
                    $valueStart = $i;
                    while ($i < $length && !ctype_space($inner[$i])) {
                        $i++;
                    }
                    $value = substr($inner, $valueStart, $i - $valueStart);
                }
            }

            $attrs[] = ['name' => $attrName, 'value' => $value, 'quote' => $quote];
        }

        return ['name' => $name, 'selfClosing' => $selfClosing, 'attrs' => $attrs];
    }

    /**
     * @param array{name: string, selfClosing: bool, attrs: list<array{name: string, value: ?string, quote: string}>} $parsed
     */
    private static function serializeTag(array $parsed): string
    {
        $tag = '<' . $parsed['name'];

        foreach ($parsed['attrs'] as $attr) {
            $tag .= ' ' . $attr['name'];

            if ($attr['value'] === null) {
                continue;
            }

            $quote = $attr['quote'] === "'" ? "'" : '"';
            $value = $attr['value'];

            if ($quote === '"') {
                $value = str_replace('"', '&quot;', $value);
            } else {
                $value = str_replace("'", '&#39;', $value);
            }

            $tag .= '=' . $quote . $value . $quote;
        }

        if ($parsed['selfClosing']) {
            $tag .= '/';
        }

        return $tag . '>';
    }

    /**
     * Honor `<!-- htmlmin:ignore -->` marker pairs as do-not-minify fences.
     * Content between a matching pair passes through unminified; markers
     * themselves (including unmatched trailing markers) are stripped.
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

        $tokenized = self::stripHtmlminIgnoreMarkers($tokenized);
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

    private static function stripHtmlminIgnoreMarkers(string $html): string
    {
        return preg_replace('/\s*<!--\s*htmlmin:ignore\s*-->\s*/i', '', $html) ?? $html;
    }
}
