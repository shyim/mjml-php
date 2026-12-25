<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Helper\TemplateSyntax;

/**
 * HTML minifier matching MJML 5.4.1's htmlnano safe-preset pipeline:
 * attribute normalization, list-attribute sorting, conservative whitespace
 * collapsing, CSS minification, empty/boolean attribute handling, comment
 * removal, and JSON content minification.
 */
final class HtmlMinifier
{
    /** Void elements closed immediately by the HTML parser. */
    private const HTML_VOID_ELEMENTS = [
        'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'command', 'embed',
        'frame', 'hr', 'img', 'input', 'isindex', 'keygen', 'link', 'menuitem',
        'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Tags rendered without a closing tag (posthtml-render default). */
    private const SINGLE_TAGS = [
        'area', 'base', 'br', 'col', 'command', 'embed', 'hr', 'img', 'input',
        'keygen', 'link', 'menuitem', 'meta', 'param', 'source', 'track', 'wbr',
    ];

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

    private const ATTRIBUTES_WITH_LISTS = [
        'class' => [],
        'dropzone' => [],
        'rel' => [],
        'ping' => [],
        'sandbox' => [],
        'sizes' => ['link'],
        'headers' => [],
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
        $nodes = self::parseHtml($html);

        $collapseMode = self::resolveCollapseMode($options['collapseWhitespace'] ?? true);
        if ($collapseMode !== null) {
            self::collapseWhitespace($nodes, $collapseMode);
        }

        $sortType = self::resolveSortType($options['sortAttributesWithLists'] ?? 'alphabetical');
        if ($sortType !== null) {
            self::sortListAttributes($nodes, $sortType);
        }

        $cssEnabled = self::isCssMinifyEnabled($options);
        if ($cssEnabled) {
            self::minifyCssInTree($nodes, $syntaxes);
        }

        $removeComments = $options['removeComments'] ?? ($keepComments ? false : 'safe');
        self::processAttributeHandlers($nodes, $options, $removeComments);

        return self::renderNodes($nodes);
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
     * Parse HTML into a posthtml-like tree: text/comments/doctypes are strings,
     * elements are `['tag' => string, 'attrs' => array<string, string|bool>, 'children' => list]`.
     *
     * @return list<mixed>
     */
    private static function parseHtml(string $html): array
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

    /**
     * @param list<mixed> $nodes
     */
    private static function renderNodes(array $nodes): string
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
                $output .= '>' . self::renderNodes($node['children']);
            } else {
                $output .= '>' . self::renderNodes($node['children']) . '</' . $tag . '>';
            }
        }

        return $output;
    }

    /**
     * @param list<mixed> $nodes
     */
    private static function sortListAttributes(array &$nodes, string $sortType): void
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

            self::sortListAttributes($nodes[$index]['children'], $sortType);
        }
    }

    /**
     * @param list<mixed> $nodes
     * @param array{node: array<string, mixed>, prevNode: mixed}|null $parent
     */
    private static function collapseWhitespace(array &$nodes, string $mode, ?array $parent = null): void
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
                self::collapseWhitespace($children, $mode, ['node' => $node, 'prevNode' => $prevNode]);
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
            return self::jsTrim($text);
        }

        if (
            $mode === 'aggressive'
            && self::jsTrim($text) === ''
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
        return str_starts_with(self::jsTrim($text), '<!--');
    }

    private static function jsTrim(string $text): string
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

    /**
     * @param list<mixed> $nodes
     * @param list<array{prefix: string, suffix: string}> $syntaxes
     */
    private static function minifyCssInTree(array &$nodes, array $syntaxes): void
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
                $nodes[$index]['attrs']['style'] = CssMinifier::minifyStyleAttribute($attrs['style'], $syntaxes);
            }

            $children = $nodes[$index]['children'];
            self::minifyCssInTree($children, $syntaxes);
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
     * @param list<mixed> $nodes
     * @param array<string, mixed> $options
     */
    private static function processAttributeHandlers(array &$nodes, array $options, mixed $removeComments): void
    {
        $normalizeAttributes = (bool) ($options['normalizeAttributeValues'] ?? true);
        $removeEmpty = (bool) ($options['removeEmptyAttributes'] ?? true);
        $collapseAttrWhitespace = (bool) ($options['collapseAttributeWhitespace'] ?? true);
        $collapseBoolean = $options['collapseBooleanAttributes'] ?? ['amphtml' => false];
        $deduplicate = (bool) ($options['deduplicateAttributeValues'] ?? true);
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
            $nodes[$index]['attrs'] = $attrs;

            $children = $nodes[$index]['children'];
            self::filterComments($children, $removeType);
            $children = self::minifyJsonContent($children, $attrs);
            self::processAttributeHandlers($children, $options, $removeComments);
            $nodes[$index]['children'] = $children;
        }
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

        $clean = self::jsTrim($text);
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
        $trimmed = self::jsTrim($text);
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
