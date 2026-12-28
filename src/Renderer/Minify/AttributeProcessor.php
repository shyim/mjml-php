<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\Minify;

/**
 * @internal
 */
final class AttributeProcessor
{
    private const ATTRIBUTES_WITH_LISTS = [
        'class' => [],
        'dropzone' => [],
        'rel' => [],
        'ping' => [],
        'sandbox' => [],
        'sizes' => ['link'],
        'headers' => [],
    ];

    /** Attribute values that are the default anyway: tag => [attribute => value] */
    private const REDUNDANT_ATTRIBUTES = [
        'form' => ['method' => 'get'],
        'input' => ['type' => 'text'],
        'button' => ['type' => 'submit'],
        'script' => ['language' => 'javascript'],
        'style' => ['media' => 'all', 'type' => 'text/css'],
        'link' => ['media' => 'all'],
        'img' => ['loading' => 'eager', 'decoding' => 'auto'],
        'iframe' => ['loading' => 'eager'],
        'track' => ['kind' => 'subtitles'],
        'textarea' => ['wrap' => 'soft'],
        'area' => ['shape' => 'rect'],
    ];

    private const ATTRIBUTES_WITH_SINGLE_VALUE = [
        'accept' => ['input'],
        'action' => ['form'],
        'accesskey' => [],
        'accept-charset' => ['form'],
        'cite' => ['blockquote', 'del', 'ins', 'q'],
        'cols' => ['textarea'],
        'colspan' => ['td', 'th'],
        'data' => ['object'],
        'dropzone' => [],
        'formaction' => ['button', 'input'],
        'height' => ['canvas', 'embed', 'iframe', 'img', 'input', 'object', 'video'],
        'high' => ['meter'],
        'href' => ['a', 'area', 'base', 'link'],
        'itemid' => [],
        'low' => ['meter'],
        'manifest' => ['html'],
        'max' => ['meter', 'progress'],
        'maxlength' => ['input', 'textarea'],
        'media' => ['source'],
        'min' => ['meter'],
        'minlength' => ['input', 'textarea'],
        'optimum' => ['meter'],
        'ping' => ['a', 'area'],
        'poster' => ['video'],
        'profile' => ['head'],
        'rows' => ['textarea'],
        'rowspan' => ['td', 'th'],
        'size' => ['input', 'select'],
        'span' => ['col', 'colgroup'],
        'src' => ['audio', 'embed', 'iframe', 'img', 'input', 'script', 'source', 'track', 'video'],
        'start' => ['ol'],
        'step' => ['input'],
        'style' => [],
        'tabindex' => [],
        'usemap' => ['img', 'object'],
        'value' => ['li', 'meter', 'progress'],
        'width' => ['canvas', 'embed', 'iframe', 'img', 'input', 'object', 'video'],
    ];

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

    private const HTML_BOOLEAN_ATTRIBUTES = [
        'allowfullscreen', 'allowpaymentrequest', 'allowtransparency', 'async',
        'autofocus', 'autoplay', 'checked', 'compact', 'controls', 'declare',
        'default', 'defaultchecked', 'defaultmuted', 'defaultselected', 'defer',
        'disabled', 'enabled', 'formnovalidate', 'hidden', 'indeterminate',
        'inert', 'ismap', 'itemscope', 'loop', 'multiple', 'muted', 'nohref',
        'nomodule', 'noresize', 'noshade', 'novalidate', 'nowrap', 'open',
        'pauseonexit', 'playsinline', 'readonly', 'required', 'reversed',
        'scoped', 'seamless', 'selected', 'sortable', 'truespeed',
        'typemustmatch', 'visible',
    ];

    private const AMPHTML_BOOLEAN_ATTRIBUTES = [
        '⚡', 'amp', '⚡4ads', 'amp4ads', '⚡4email', 'amp4email', 'amp-custom',
        'amp-boilerplate', 'amp4ads-boilerplate', 'amp4email-boilerplate',
        'allow-blocked-ranges', 'amp-access-hide', 'amp-access-template',
        'amp-keyframes', 'animate', 'arrows', 'data-block-on-consent',
        'data-enable-refresh', 'data-multi-size', 'date-template',
        'disable-double-tap', 'disable-session-states', 'disableremoteplayback',
        'dots', 'expand-single-section', 'expanded', 'fallback', 'first',
        'fullscreen', 'inline', 'lightbox', 'noaudio', 'noautoplay', 'noloading',
        'once', 'open-after-clear', 'open-after-select', 'open-button',
        'placeholder', 'preload', 'reset-on-refresh', 'reset-on-resize',
        'resizable', 'rotate-to-fullscreen', 'second', 'standalone', 'stereo',
        'submit-error', 'submit-success', 'submitting', 'subscriptions-actions',
        'subscriptions-dialog',
    ];

    private const CASE_INSENSITIVE_ATTRIBUTES = [
        'autocomplete' => ['form'],
        'charset' => ['meta', 'script'],
        'contenteditable' => null,
        'crossorigin' => ['audio', 'img', 'link', 'script', 'video'],
        'dir' => null,
        'draggable' => null,
        'dropzone' => null,
        'formmethod' => ['button', 'input'],
        'inputmode' => ['input', 'textarea'],
        'kind' => ['track'],
        'method' => ['form'],
        'preload' => ['audio', 'video'],
        'referrerpolicy' => null,
        'sandbox' => ['iframe'],
        'spellcheck' => null,
        'scope' => ['th'],
        'shape' => ['area'],
        'sizes' => ['link'],
        'step' => ['input'],
        'translate' => null,
        'type' => ['a', 'link', 'button', 'embed', 'object', 'script', 'source', 'style', 'input', 'menu', 'menuitem'],
        'wrap' => ['textarea'],
    ];

    /** @var array<string, array{tag: list<string>|null, default: string, valid: list<string>}> */
    private const INVALID_VALUE_DEFAULT = [
        'crossorigin' => ['tag' => null, 'default' => 'anonymous', 'valid' => ['', 'anonymous', 'use-credentials']],
        'referrerpolicy' => ['tag' => null, 'default' => '', 'valid' => ['', 'url', 'origin', 'no-referrer', 'no-referrer-when-downgrade', 'same-origin', 'origin-when-cross-origin', 'strict-origin-when-cross-origin', 'unsafe-url']],
        'loading' => ['tag' => ['img', 'iframe'], 'default' => 'eager', 'valid' => ['lazy', 'eager']],
        'decoding' => ['tag' => ['img'], 'default' => 'auto', 'valid' => ['auto', 'sync', 'async']],
        'kind' => ['tag' => ['track'], 'default' => 'metadata', 'valid' => ['subtitles', 'captions', 'descriptions', 'chapters', 'metadata']],
        'type' => ['tag' => ['button'], 'default' => 'submit', 'valid' => ['submit', 'reset', 'button']],
        'wrap' => ['tag' => ['textarea'], 'default' => 'soft', 'valid' => ['soft', 'hard']],
        'hidden' => ['tag' => null, 'default' => 'hidden', 'valid' => ['hidden', 'until-found']],
        'autocapitalize' => ['tag' => null, 'default' => 'sentences', 'valid' => ['none', 'off', 'on', 'sentences', 'words', 'characters']],
        'behavior' => ['tag' => ['marquee'], 'default' => 'scroll', 'valid' => ['scroll', 'slide', 'alternate']],
        'direction' => ['tag' => ['marquee'], 'default' => 'left', 'valid' => ['left', 'right', 'up', 'down']],
    ];

    /**
     * @param list<mixed> $nodes
     */
    public static function sortLists(array &$nodes, string $sortType): void
    {
        foreach ($nodes as $index => $node) {
            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $tagLower = strtolower($node['tag']);

            foreach ($node['attrs'] as $name => $value) {
                if (!is_string($value)) {
                    continue;
                }
                if (!self::isListAttribute(strtolower($name), $tagLower)) {
                    continue;
                }

                $values = preg_split('/\s+/', $value, -1, \PREG_SPLIT_NO_EMPTY);
                if ($values === false || \count($values) < 2) {
                    continue;
                }

                if ($sortType === 'alphabetical') {
                    usort($values, static fn(string $a, string $b): int => strcmp($a, $b));
                }

                $nodes[$index]['attrs'][$name] = implode(' ', $values);
            }

            self::sortLists($nodes[$index]['children'], $sortType);
        }
    }

    /**
     * @param list<mixed> $nodes
     * @param array<string, mixed> $options
     */
    public static function process(array &$nodes, array $options, mixed $removeComments): void
    {
        $normalizeAttributes = (bool) ($options['normalizeAttributeValues'] ?? true);
        $removeEmpty = (bool) ($options['removeEmptyAttributes'] ?? true);
        $collapseAttrWhitespace = (bool) ($options['collapseAttributeWhitespace'] ?? true);
        $collapseBoolean = $options['collapseBooleanAttributes'] ?? ['amphtml' => false];
        $deduplicate = (bool) ($options['deduplicateAttributeValues'] ?? true);
        $removeRedundant = (bool) ($options['removeRedundantAttributes'] ?? false);
        $minifyAttributes = $options['minifyAttributes'] ?? ['metaContent' => true, 'redundantWhitespaces' => 'safe'];

        $amphtml = false;
        if (is_array($collapseBoolean)) {
            $amphtml = (bool) ($collapseBoolean['amphtml'] ?? false);
        } elseif ($collapseBoolean === false) {
            $collapseBoolean = false;
        }

        $removeType = self::normalizeRemoveType($removeComments);

        self::filterComments($nodes, $removeType);

        foreach ($nodes as $index => $node) {
            if (!is_array($node) || !isset($node['tag'])) {
                continue;
            }

            $attrs = [];
            foreach ($node['attrs'] as $name => $value) {
                $attrs[strtolower($name)] = $value;
            }

            if ($normalizeAttributes) {
                $attrs = self::normalizeAttributeValues($attrs, $node['tag']);
            }
            if ($removeEmpty) {
                $attrs = self::removeEmptyAttributes($attrs, $node['tag']);
            }
            if ($collapseAttrWhitespace) {
                $attrs = self::collapseAttributeWhitespace($attrs, $node['tag']);
            }
            if ($collapseBoolean !== false) {
                $attrs = self::collapseBooleanAttributes($attrs, $node['tag'], $amphtml);
            }
            if ($deduplicate) {
                $attrs = self::deduplicateAttributeValues($attrs, $node['tag']);
            }
            if ($minifyAttributes !== false) {
                $attrs = self::minifyAttributes($attrs, $node['tag'], $minifyAttributes);
            }
            if ($removeRedundant) {
                $attrs = self::removeRedundantAttributes($attrs, strtolower($node['tag']));
            }
            $nodes[$index]['attrs'] = $attrs;

            $children = $nodes[$index]['children'];
            self::filterComments($children, $removeType);
            $children = self::minifyJsonContent($children, $attrs);
            self::process($children, $options, $removeComments);
            $nodes[$index]['children'] = $children;
        }
    }

    /**
     * Remove attributes that only repeat the default of HTML.
     *
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function removeRedundantAttributes(array $attrs, string $tag): array
    {
        $normalized = array_map(static fn(string|bool $value): string => is_string($value) ? strtolower(trim($value)) : '', $attrs);

        foreach (self::REDUNDANT_ATTRIBUTES[$tag] ?? [] as $name => $value) {
            if (($normalized[$name] ?? null) === $value) {
                unset($attrs[$name]);
            }
        }

        $type = $normalized['type'] ?? '';
        if ($tag === 'link' && $type === 'text/css' && preg_match('/(?:^|\s)stylesheet(?:\s|$)/', $normalized['rel'] ?? '') === 1) {
            unset($attrs['type']);
        }
        if ($tag === 'script') {
            if (preg_match('~^(?:(?:application|text)/(?:x-)?(?:java|ecma)script|text/(?:javascript1\.[0-5]|jscript|livescript))$~', $type) === 1) {
                unset($attrs['type']);
            }
            if (!isset($attrs['src'])) {
                unset($attrs['charset']);
            }
        }

        return $attrs;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function normalizeAttributeValues(array $attrs, string $tag): array
    {
        foreach ($attrs as $attrName => $attrValue) {
            $caseInsensitive = self::CASE_INSENSITIVE_ATTRIBUTES[$attrName] ?? null;
            $hasCaseInsensitive = array_key_exists($attrName, self::CASE_INSENSITIVE_ATTRIBUTES)
                && ($caseInsensitive === null || ($tag !== '' && in_array($tag, $caseInsensitive, true)));
            $invalidMeta = self::INVALID_VALUE_DEFAULT[$attrName] ?? null;
            $appliesInvalidDefault = $invalidMeta !== null
                && ($invalidMeta['tag'] === null || in_array($tag, $invalidMeta['tag'], true));
            $shouldNormalizeCase = $hasCaseInsensitive || $appliesInvalidDefault;

            $newValue = $attrValue;
            if (is_string($attrValue) && $shouldNormalizeCase) {
                $newValue = strtolower(trim($attrValue));
            }
            if ($appliesInvalidDefault) {
                if (!is_string($newValue) || !in_array($newValue, $invalidMeta['valid'], true)) {
                    $newValue = $invalidMeta['default'];
                }
            }
            $attrs[$attrName] = $newValue;
        }

        return $attrs;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function removeEmptyAttributes(array $attrs, string $tag): array
    {
        $result = $attrs;
        $tagLower = strtolower($tag);

        foreach ($attrs as $attrName => $attrValue) {
            $normalized = strtolower($attrName);
            $safe = array_key_exists($normalized, self::SAFE_TO_REMOVE_ATTRS)
                ? self::SAFE_TO_REMOVE_ATTRS[$normalized]
                : false;
            $isSafe = self::isEventHandler($attrName)
                || ($safe !== false && ($safe === null || ($tagLower !== '' && in_array($tagLower, $safe, true))));

            if (!$isSafe) {
                continue;
            }

            if (is_string($attrValue) && trim($attrValue) === '') {
                unset($result[$attrName]);
            }
        }

        return $result;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function collapseAttributeWhitespace(array $attrs, string $tag): array
    {
        $tagLower = strtolower($tag);

        foreach ($attrs as $attrName => $attrValue) {
            if (!is_string($attrValue)) {
                continue;
            }
            $normalized = strtolower($attrName);
            if (self::isListAttribute($normalized, $tagLower)) {
                $attrs[$attrName] = trim(preg_replace('/\s+/', ' ', $attrValue) ?? $attrValue);
            } elseif (self::isEventHandler($attrName)) {
                $attrs[$attrName] = trim($attrValue);
            } elseif (self::isSingleValueAttribute($normalized, $tagLower)) {
                $attrs[$attrName] = trim($attrValue);
            }
        }

        return $attrs;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function collapseBooleanAttributes(array $attrs, string $tag, bool $amphtml): array
    {
        $tagLower = strtolower($tag);

        if ($tagLower === 'audio' || $tagLower === 'video') {
            if (isset($attrs['preload']) && is_string($attrs['preload']) && strtolower($attrs['preload']) === 'auto') {
                $attrs['preload'] = true;
            }
        }

        foreach (array_keys($attrs) as $attrName) {
            $attrNameLower = strtolower($attrName);
            if ($attrNameLower === 'visible' && str_starts_with($tagLower, 'a-')) {
                continue;
            }
            if (in_array($attrNameLower, self::HTML_BOOLEAN_ATTRIBUTES, true)) {
                $attrs[$attrName] = true;
                continue;
            }

            $attrValue = $attrs[$attrName];
            if (!is_string($attrValue)) {
                continue;
            }
            $attrValueLower = strtolower($attrValue);

            if (
                $amphtml
                && in_array($attrNameLower, self::AMPHTML_BOOLEAN_ATTRIBUTES, true)
                && ($attrValue === '' || $attrValueLower === 'true' || $attrValueLower === $attrNameLower)
            ) {
                $attrs[$attrName] = true;
                continue;
            }

            if ($attrValue === '') {
                $attrs[$attrName] = true;
                continue;
            }

            if ($attrNameLower === 'crossorigin' && $attrValueLower === 'anonymous') {
                $attrs[$attrName] = true;
            }
        }

        return $attrs;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @return array<string, string|bool>
     */
    private static function deduplicateAttributeValues(array $attrs, string $tag): array
    {
        $tagLower = strtolower($tag);
        $caseInsensitive = ['rel', 'sandbox', 'dropzone', 'sizes'];

        foreach ($attrs as $attrName => $attrValue) {
            if (!is_string($attrValue)) {
                continue;
            }
            $attrNameLower = strtolower($attrName);
            if (!self::isListAttribute($attrNameLower, $tagLower)) {
                continue;
            }

            $parts = preg_split('/\s/', $attrValue);
            if ($parts === false) {
                continue;
            }

            $seen = [];
            $deduplicated = [];
            foreach ($parts as $part) {
                if ($part === '') {
                    $deduplicated[] = '';
                    continue;
                }
                $key = in_array($attrNameLower, $caseInsensitive, true) ? strtolower($part) : $part;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $deduplicated[] = $part;
            }
            $attrs[$attrName] = implode(' ', $deduplicated);
        }

        return $attrs;
    }

    /**
     * @param array<string, string|bool> $attrs
     * @param mixed $moduleOptions
     * @return array<string, string|bool>
     */
    private static function minifyAttributes(array $attrs, string $tag, mixed $moduleOptions): array
    {
        $metaContent = true;
        $redundant = 'safe';
        if (is_array($moduleOptions)) {
            $metaContent = ($moduleOptions['metaContent'] ?? true) !== false;
            $value = $moduleOptions['redundantWhitespaces'] ?? 'safe';
            if ($value === 'aggressive') {
                $redundant = 'agressive';
            } elseif (in_array($value, ['safe', 'agressive', false], true)) {
                $redundant = $value;
            }
        }

        $tagLower = strtolower($tag);

        if ($metaContent && $tagLower === 'meta') {
            $httpEquiv = $attrs['http-equiv'] ?? null;
            $content = $attrs['content'] ?? null;
            if (is_string($httpEquiv) && strtolower(trim($httpEquiv)) === 'refresh' && is_string($content)) {
                $minified = self::minifyMetaRefresh($content);
                if ($minified !== null && $minified !== $content) {
                    $attrs['content'] = $minified;
                }
            }
        }

        if ($redundant === false) {
            return $attrs;
        }

        foreach ($attrs as $attrName => $attrValue) {
            if (!is_string($attrValue)) {
                continue;
            }
            $attrNameLower = strtolower($attrName);
            if (self::isListAttribute($attrNameLower, $tagLower)) {
                $collapsed = trim(preg_replace('/\s+/', ' ', $attrValue) ?? $attrValue);
                if ($collapsed !== $attrValue) {
                    $attrs[$attrName] = $collapsed;
                }
            } elseif (self::isEventHandler($attrName) || self::isSingleValueAttribute($attrNameLower, $tagLower)) {
                $trimmed = trim($attrValue);
                if ($trimmed !== $attrValue) {
                    $attrs[$attrName] = $trimmed;
                }
            } elseif ($redundant === 'agressive') {
                $trimmed = trim($attrValue);
                if ($trimmed !== $attrValue) {
                    $attrs[$attrName] = $trimmed;
                }
            }
        }

        return $attrs;
    }

    private static function minifyMetaRefresh(string $value): ?string
    {
        $length = \strlen($value);
        $pos = 0;
        while ($pos < $length && ctype_space($value[$pos])) {
            $pos++;
        }
        $timeStart = $pos;
        while ($pos < $length && ctype_digit($value[$pos])) {
            $pos++;
        }
        if ($pos === $timeStart) {
            return null;
        }
        $time = substr($value, $timeStart, $pos - $timeStart);
        while ($pos < $length && (ctype_digit($value[$pos]) || $value[$pos] === '.')) {
            $pos++;
        }
        while ($pos < $length && ctype_space($value[$pos])) {
            $pos++;
        }
        if ($pos >= $length) {
            return $time;
        }
        $separator = $value[$pos];
        if ($separator !== ';' && $separator !== ',') {
            return null;
        }
        $pos++;
        while ($pos < $length && ctype_space($value[$pos])) {
            $pos++;
        }
        if ($pos >= $length) {
            return $time;
        }

        $hasUrlPrefix = false;
        if ($value[$pos] === 'u' || $value[$pos] === 'U') {
            if (strtolower(substr($value, $pos, 3)) === 'url') {
                $prefixPos = $pos + 3;
                while ($prefixPos < $length && ctype_space($value[$prefixPos])) {
                    $prefixPos++;
                }
                if ($prefixPos < $length && $value[$prefixPos] === '=') {
                    $prefixPos++;
                    while ($prefixPos < $length && ctype_space($value[$prefixPos])) {
                        $prefixPos++;
                    }
                    $hasUrlPrefix = true;
                    $pos = $prefixPos;
                }
            }
        }

        if ($pos >= $length) {
            return $time;
        }

        $first = $value[$pos];
        if ($first === '"' || $first === "'") {
            if (!$hasUrlPrefix) {
                return null;
            }
            $quote = $first;
            $urlStart = $pos + 1;
            $quoteIndex = strpos($value, $quote, $urlStart);
            $url = $quoteIndex === false ? substr($value, $urlStart) : substr($value, $urlStart, $quoteIndex - $urlStart);
            if ($url === '') {
                return $time;
            }
            $closing = $quoteIndex === false ? '' : $quote;

            return $time . $separator . ' URL=' . $quote . $url . $closing;
        }

        $url = trim(substr($value, $pos));
        if ($url === '') {
            return $time;
        }

        return $time . $separator . ' ' . $url;
    }

    /**
     * @param list<mixed> $nodes
     */
    private static function filterComments(array &$nodes, string $removeType): void
    {
        if ($removeType === '') {
            return;
        }

        $filtered = [];
        foreach ($nodes as $node) {
            if (is_string($node) && self::isCommentToRemove($node, $removeType)) {
                continue;
            }
            $filtered[] = $node;
        }
        $nodes = $filtered;
    }

    private static function normalizeRemoveType(mixed $removeType): string
    {
        if ($removeType === false || $removeType === null || $removeType === '' || $removeType === 'false') {
            return '';
        }
        if ($removeType === 'all') {
            return 'all';
        }

        return 'safe';
    }

    private static function isCommentToRemove(string $text, string $removeType): bool
    {
        if (!self::isCommentString($text)) {
            return false;
        }

        if ($removeType === 'all') {
            return true;
        }

        $body = self::getCommentBody($text);
        if ($body !== null) {
            if (preg_match('/^\s*\/?\s*noindex\s*$/i', $body) === 1) {
                return false;
            }
            if (preg_match('/^\s*\/?\s*sse\s*$/i', $body) === 1) {
                return false;
            }
        }

        $clean = WhitespaceCollapser::trim($text);
        if (str_starts_with($clean, '<!--[if') || $clean === '<!--<![endif]-->') {
            return false;
        }

        if ($body !== null && preg_match('/^\s*more\b/i', $body) === 1) {
            return false;
        }

        return true;
    }

    private static function getCommentBody(string $text): ?string
    {
        $trimmed = WhitespaceCollapser::trim($text);
        if (preg_match('/^<!--([\s\S]*?)-->$/', $trimmed, $match) === 1) {
            return $match[1];
        }

        return null;
    }

    /**
     * @param list<mixed> $children
     * @param array<string, string|bool> $attrs
     * @return list<mixed>
     */
    private static function minifyJsonContent(array $children, array $attrs): array
    {
        if (array_key_exists('integrity', $attrs)) {
            return $children;
        }

        $type = $attrs['type'] ?? null;
        if (!is_string($type)) {
            return $children;
        }

        $normalized = strtolower(trim(explode(';', trim($type))[0]));
        if ($normalized === '' || preg_match('/(?:\/|\+)json$/', $normalized) !== 1) {
            return $children;
        }

        $allStrings = true;
        foreach ($children as $child) {
            if (!is_string($child)) {
                $allStrings = false;
                break;
            }
        }
        if (!$allStrings) {
            return $children;
        }

        $json = implode('', $children);
        $decoded = json_decode($json, true);
        if (json_last_error() !== \JSON_ERROR_NONE) {
            return $children;
        }

        $encoded = json_encode($decoded, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        return $encoded === false ? $children : [$encoded];
    }

    private static function isEventHandler(string $name): bool
    {
        return \strlen($name) >= 5 && str_starts_with(strtolower($name), 'on');
    }

    private static function isListAttribute(string $attrName, ?string $tagName): bool
    {
        if (!array_key_exists($attrName, self::ATTRIBUTES_WITH_LISTS)) {
            return false;
        }
        $tags = self::ATTRIBUTES_WITH_LISTS[$attrName];
        if ($tags === []) {
            return true;
        }
        if ($tagName === null) {
            return false;
        }

        return in_array($tagName, $tags, true);
    }

    private static function isSingleValueAttribute(string $attrName, ?string $tagName): bool
    {
        if (!array_key_exists($attrName, self::ATTRIBUTES_WITH_SINGLE_VALUE)) {
            return false;
        }
        $tags = self::ATTRIBUTES_WITH_SINGLE_VALUE[$attrName];
        if ($tagName === null) {
            return false;
        }
        if ($tags === []) {
            return true;
        }

        return in_array($tagName, $tags, true);
    }

    private static function isCommentString(string $text): bool
    {
        return str_starts_with(WhitespaceCollapser::trim($text), '<!--');
    }
}
