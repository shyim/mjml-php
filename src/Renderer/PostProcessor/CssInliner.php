<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use Symfony\Component\CssSelector\CssSelectorConverter;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

final class CssInliner
{
    /**
     * Matches a downlevel-*hidden* Outlook conditional comment (`<!--[if …]>…<![endif]-->`).
     *
     * The negative lookahead excludes the downlevel-*revealed* form
     * (`<!--[if …]><!-->…<!--<![endif]-->`), whose body is live DOM for every
     * non-Word parser and must therefore still be inlined into.
     */
    private const CONDITIONAL_COMMENT = '/<!--\[if\s[^\]]*\]>(?!<!-->)[\s\S]*?<!\[endif\]-->/';

    private const STYLE_TAG = '/<style[^>]*>.*?<\/style>/si';

    /**
     * Inline CSS styles into HTML elements.
     *
     * Only inlines the explicitly passed CSS rules (like the JS "juice" library
     * with applyStyleTags: false). Does NOT inline styles from <style> tags
     * unless `applyStyleTags` is enabled.
     *
     * @param list<string> $inlineStyles Extra CSS rules to inline
     * @param array<string, mixed> $options Supported keys: `applyStyleTags` (bool), `removeStyleTags` (bool)
     */
    public static function inline(string $html, array $inlineStyles, array $options = []): string
    {
        $applyStyleTags = (bool) ($options['applyStyleTags'] ?? false);
        $removeStyleTags = (bool) ($options['removeStyleTags'] ?? false);

        if ($inlineStyles === [] && !$applyStyleTags && !$removeStyleTags) {
            return $html;
        }

        $extraCss = implode('', $inlineStyles);

        /** @var array<string, string> $placeholders */
        $placeholders = [];

        // Protect downlevel-hidden conditional comments *before* the <style> pass.
        // Their bodies are inert comment text to every non-Word parser, so juice
        // never inlines into them either — but stashing the <style> they contain
        // would replace it with a placeholder whose own "-->" closes the enclosing
        // conditional early, and the DOM round trip below then drops the orphaned
        // "<![endif]-->". Word is the only engine that scans for that token, so the
        // result renders everywhere except Outlook for Windows.
        $protected = self::stash($html, self::CONDITIONAL_COMMENT, 'COND', $placeholders);

        // Always stash style tags and drive inlining from a single ordered CSS
        // string, matching juice's style-tags-then-extraCss order.
        $protected = self::stash($protected, self::STYLE_TAG, 'STYLE', $placeholders);

        $styleCss = '';
        foreach ($placeholders as $token => $original) {
            if (str_starts_with($token, '<!--MJMLPHP_STYLE_') && preg_match('/<style\b[^>]*>([\s\S]*?)<\/style\s*>/i', $original, $match) === 1) {
                $styleCss .= $match[1] . "\n";
            }
        }

        $rulesCss = ($applyStyleTags ? $styleCss : '') . $extraCss;

        $originalStyleOrder = self::collectStylePropertyOrder($protected);

        $inliner = new CssToInlineStyles();
        $result = $inliner->convert($protected, $rulesCss);
        $result = self::applyAttributeShortcuts($result, $rulesCss, $options, $originalStyleOrder);

        // Restore. No stashed payload contains another payload's token, so the
        // order the placeholders are replaced in does not matter.
        foreach ($placeholders as $token => $original) {
            $result = str_replace($token, $original, $result);
        }

        if ($removeStyleTags) {
            // Conditional comments may contain their own <style> (e.g. the
            // Outlook group-fix reset); leave those untouched like juice does.
            $conditionalPlaceholders = [];
            $protectedResult = self::stash(
                $result,
                self::CONDITIONAL_COMMENT,
                'CONDREMOVE',
                $conditionalPlaceholders,
            );
            $protectedResult = preg_replace_callback(
                self::STYLE_TAG,
                static function (array $match): string {
                    $tag = $match[0];
                    if (preg_match('/^(<style\b[^>]*>)([\s\S]*?)(<\/style\s*>)$/i', $tag, $parts) !== 1) {
                        return '';
                    }

                    $preserved = self::preserveNonInlinableRules($parts[2]);

                    return trim($preserved) === '' ? '' : $parts[1] . $preserved . $parts[3];
                },
                $protectedResult,
            ) ?? $protectedResult;

            foreach ($conditionalPlaceholders as $token => $original) {
                $protectedResult = str_replace($token, $original, $protectedResult);
            }

            $result = $protectedResult;
        }

        return $result;
    }

    /**
     * Apply juice's HTML attribute shortcuts (width/height/table attributes) to
     * elements that were matched by inlined CSS rules.
     *
     * @param array<string, mixed> $options
     */
    /**
     * @param array<string, mixed> $options
     * @param list<list<string>>|null $originalStyleOrder
     */
    private static function applyAttributeShortcuts(string $html, string $css, array $options, ?array $originalStyleOrder = null): string
    {
        if (trim($css) === '') {
            return $html;
        }

        $prefix = '';
        $source = $html;
        if (preg_match('/^\s*<!doctype[^>]*>\s*/i', $html, $match) === 1) {
            $prefix = $match[0];
            $source = substr($html, strlen($match[0]));
        }

        $document = self::loadHtmlDocument($source);
        if ($document === null) {
            return $html;
        }

        $document->formatOutput = true;

        $elements = self::findElementsMatchedByCss($document, $css);
        if ($elements === []) {
            return $html;
        }

        $changed = false;

        if ($originalStyleOrder !== null && $document->documentElement !== null) {
            $allElements = self::collectElements($document->documentElement);
            if (\count($allElements) === \count($originalStyleOrder)) {
                foreach ($allElements as $index => $element) {
                    $originalProperties = $originalStyleOrder[$index];
                    if ($originalProperties === []) {
                        continue;
                    }

                    if (self::reorderStyleDeclarations($element, $originalProperties)) {
                        $changed = true;
                    }
                }
            }
        }

        foreach ($elements as $element) {
            if (self::applyAttributeShortcutsToElement($element, $options)) {
                $changed = true;
            }
        }

        if (!$changed) {
            return $html;
        }

        $htmlElement = $document->documentElement;
        if ($htmlElement === null) {
            return $html;
        }

        $serialized = $document->saveHTML($htmlElement);

        return $serialized === false ? $html : $prefix . trim($serialized);
    }

    private static function loadHtmlDocument(string $html): ?\DOMDocument
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $internalErrors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'));
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);

        return $loaded ? $document : null;
    }

    /**
     * @return list<list<string>>
     */
    private static function collectStylePropertyOrder(string $html): array
    {
        $document = self::loadHtmlDocument($html);
        if ($document === null || $document->documentElement === null) {
            return [];
        }

        $order = [];
        foreach (self::collectElements($document->documentElement) as $element) {
            $properties = [];
            $style = $element->getAttribute('style');
            if ($style !== '') {
                foreach (self::parseStyleDeclarations($style) as [$property]) {
                    $properties[] = strtolower($property);
                }
            }
            $order[] = $properties;
        }

        return $order;
    }

    /**
     * @return list<\DOMElement>
     */
    private static function collectElements(\DOMElement $root): array
    {
        $elements = [$root];
        foreach ($root->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                foreach (self::collectElements($child) as $element) {
                    $elements[] = $element;
                }
            }
        }

        return $elements;
    }

    /**
     * juice sorts final declarations by specificity ascending: non-important
     * CSS rule properties, then existing inline declarations, then !important
     * declarations. Tijs keeps a different order, so reorder while keeping
     * Tijs's computed values.
     *
     * @param list<string> $originalProperties
     */
    private static function reorderStyleDeclarations(\DOMElement $element, array $originalProperties): bool
    {
        $style = $element->getAttribute('style');
        if ($style === '') {
            return false;
        }

        $current = self::parseStyleDeclarations($style);
        if ($current === []) {
            return false;
        }

        $original = array_fill_keys($originalProperties, true);
        $cssNormal = [];
        $inline = [];
        $important = [];

        foreach ($current as $declaration) {
            $name = strtolower($declaration[0]);
            if (preg_match('/!important\s*$/i', $declaration[1]) === 1) {
                $important[] = $declaration;
            } elseif (isset($original[$name])) {
                $inline[] = $declaration;
            } else {
                $cssNormal[] = $declaration;
            }
        }

        $ordered = array_merge($cssNormal, $inline, $important);

        $currentNames = array_map(static fn(array $declaration): string => strtolower($declaration[0]), $current);
        $orderedNames = array_map(static fn(array $declaration): string => strtolower($declaration[0]), $ordered);
        if ($currentNames === $orderedNames) {
            return false;
        }

        $parts = array_map(
            static fn(array $declaration): string => $declaration[0] . ': ' . $declaration[1] . ';',
            $ordered,
        );
        $element->setAttribute('style', implode(' ', $parts));

        return true;
    }

    /**
     * @return list<\DOMElement>
     */
    private static function findElementsMatchedByCss(\DOMDocument $document, string $css): array
    {
        $nonVisual = ['HEAD', 'TITLE', 'BASE', 'LINK', 'STYLE', 'META', 'SCRIPT', 'NOSCRIPT'];
        $converter = new CssSelectorConverter();
        $xpath = new \DOMXPath($document);
        $matched = [];

        foreach (self::parseCssRules($css) as $rule) {
            $prelude = $rule['prelude'];
            if ($prelude === '' || str_starts_with($prelude, '@')) {
                continue;
            }

            foreach (self::splitTopLevel($prelude, ',') as $selector) {
                $selector = trim($selector);
                if ($selector === '') {
                    continue;
                }

                // juice skips ignored pseudo selectors and pseudo-element rules.
                if (preg_match('/:(?:hover|active|focus|visited|link|before|after|first-line|first-letter)\b|::/i', $selector) === 1) {
                    continue;
                }

                try {
                    $expression = $converter->toXPath($selector);
                } catch (\Throwable) {
                    continue;
                }

                $nodes = $xpath->query($expression);
                if ($nodes === false) {
                    continue;
                }

                foreach ($nodes as $node) {
                    if (!$node instanceof \DOMElement) {
                        continue;
                    }
                    if (\in_array(strtoupper($node->tagName), $nonVisual, true)) {
                        continue;
                    }

                    $matched[spl_object_id($node)] = $node;
                }
            }
        }

        return array_values($matched);
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function applyAttributeShortcutsToElement(\DOMElement $element, array $options): bool
    {
        $tag = strtoupper($element->tagName);
        $tableElements = ['TABLE', 'TH', 'TR', 'TD', 'CAPTION', 'COLGROUP', 'COL', 'THEAD', 'TBODY', 'TFOOT'];
        $dimensionElements = ['TABLE', 'TD', 'TH', 'IMG'];
        $styleToAttribute = [
            'background-color' => 'bgcolor',
            'background-image' => 'background',
            'text-align' => 'align',
            'vertical-align' => 'valign',
        ];

        $preserveImportant = (bool) ($options['preserveImportant'] ?? false);
        $applyWidth = (bool) ($options['applyWidthAttributes'] ?? true);
        $applyHeight = (bool) ($options['applyHeightAttributes'] ?? true);
        $applyTableAttributes = (bool) ($options['applyAttributesTableElements'] ?? true);
        $changed = false;

        $styleAttribute = $element->getAttribute('style');
        if ($styleAttribute === '') {
            return false;
        }

        // juice strips !important from inlined styles unless preserveImportant is set.
        if (!$preserveImportant && preg_match('/!important\b/i', $styleAttribute) === 1) {
            $styleAttribute = trim(preg_replace('/\s*!important\b/i', '', $styleAttribute) ?? $styleAttribute);
            $element->setAttribute('style', $styleAttribute);
            $changed = true;
        }

        $declarations = self::parseStyleDeclarations($styleAttribute);
        if ($declarations === []) {
            return $changed;
        }

        foreach (['width' => $applyWidth, 'height' => $applyHeight] as $dimension => $enabled) {
            if (!$enabled || !\in_array($tag, $dimensionElements, true)) {
                continue;
            }

            foreach ($declarations as [$property, $value]) {
                if ($property !== $dimension) {
                    continue;
                }

                $value = preg_replace('/\s*!important$/i', '', $value) ?? $value;

                if (preg_match('/(px|auto)/', $value) === 1) {
                    $element->setAttribute($dimension, preg_replace('/px/', '', $value, 1) ?? $value);
                    $changed = true;
                    break;
                }

                if (\in_array($tag, $tableElements, true) && str_contains($value, '%')) {
                    $element->setAttribute($dimension, $value);
                    $changed = true;
                    break;
                }
            }
        }

        if ($applyTableAttributes && \in_array($tag, $tableElements, true)) {
            foreach ($declarations as [$property, $value]) {
                if (!isset($styleToAttribute[$property])) {
                    continue;
                }

                $value = preg_replace('/\s*!important$/i', '', $value) ?? $value;

                $attribute = $styleToAttribute[$property];
                if ($attribute === 'background' && preg_match('/^url\((["\'])?([^"\']+)\1\)$/', $value, $match) === 1) {
                    $value = $match[2];
                }

                if (preg_match('/(linear|radial)-gradient\(/i', $value) === 1) {
                    continue;
                }

                $element->setAttribute($attribute, $value);
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function parseStyleDeclarations(string $style): array
    {
        $declarations = [];
        $length = strlen($style);
        $start = 0;
        $quote = null;
        $paren = 0;
        $brace = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $style[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $paren++;
            } elseif ($char === ')') {
                $paren = max(0, $paren - 1);
            } elseif ($char === '{') {
                $brace++;
            } elseif ($char === '}') {
                $brace = max(0, $brace - 1);
            } elseif ($char === ';' && $paren === 0 && $brace === 0) {
                $declarations[] = substr($style, $start, $i - $start);
                $start = $i + 1;
            }
        }

        $declarations[] = substr($style, $start);

        $result = [];
        foreach ($declarations as $declaration) {
            $parts = explode(':', trim($declaration), 2);
            if (\count($parts) === 2) {
                $result[] = [trim($parts[0]), trim($parts[1])];
            }
        }

        return $result;
    }

    private static function preserveNonInlinableRules(string $css): string
    {
        $preserved = [];

        foreach (self::parseCssRules($css) as $rule) {
            $prelude = $rule['prelude'];
            if ($prelude === '') {
                continue;
            }

            if (str_starts_with($prelude, '@')) {
                if (preg_match('/^@(?:media|font-face|(?:-[a-z]+-)?keyframes)\b/i', $prelude) === 1) {
                    $preserved[] = $rule['raw'];
                }
                continue;
            }

            $selectors = self::splitTopLevel($prelude, ',');
            $firstSelector = trim($selectors[0] ?? '');
            if (preg_match('/:(?:hover|active|focus|visited|link)\b/i', $firstSelector) === 1) {
                $preserved[] = $rule['raw'];
            }
        }

        return implode("\n", $preserved);
    }

    /**
     * @return list<array{prelude: string, raw: string}>
     */
    private static function parseCssRules(string $css): array
    {
        $rules = [];
        $length = strlen($css);
        $i = 0;

        while ($i < $length) {
            $i = self::skipCssTrivia($css, $i);
            if ($i >= $length) {
                break;
            }

            $start = $i;
            $delimiter = self::findCssDelimiter($css, $i);
            if ($delimiter === null) {
                break;
            }

            if ($css[$delimiter] === ';') {
                $i = $delimiter + 1;
                continue;
            }

            $close = self::findClosingBrace($css, $delimiter);
            if ($close === null) {
                break;
            }

            $prelude = trim(substr($css, $start, $delimiter - $start));
            $prelude = trim(preg_replace('/\/\*[\s\S]*?\*\//', '', $prelude) ?? $prelude);
            $rules[] = [
                'prelude' => $prelude,
                'raw' => trim(substr($css, $start, $close - $start + 1)),
            ];

            $i = $close + 1;
        }

        return $rules;
    }

    private static function skipCssTrivia(string $css, int $i): int
    {
        $length = strlen($css);

        while ($i < $length) {
            if (ctype_space($css[$i])) {
                $i++;
                continue;
            }

            if ($css[$i] === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return $length;
                }
                $i = $end + 2;
                continue;
            }

            break;
        }

        return $i;
    }

    private static function findCssDelimiter(string $css, int $i): ?int
    {
        $length = strlen($css);
        $quote = null;

        for (; $i < $length; $i++) {
            $char = $css[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 1;
            } elseif ($char === '{' || $char === ';') {
                return $i;
            }
        }

        return null;
    }

    private static function findClosingBrace(string $css, int $open): ?int
    {
        $length = strlen($css);
        $depth = 0;
        $quote = null;

        for ($i = $open; $i < $length; $i++) {
            $char = $css[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 1;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function splitTopLevel(string $value, string $separator): array
    {
        $parts = [];
        $length = strlen($value);
        $start = 0;
        $quote = null;
        $paren = 0;
        $bracket = 0;

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                $paren++;
            } elseif ($char === ')') {
                $paren = max(0, $paren - 1);
            } elseif ($char === '[') {
                $bracket++;
            } elseif ($char === ']') {
                $bracket = max(0, $bracket - 1);
            } elseif ($char === $separator && $paren === 0 && $bracket === 0) {
                $parts[] = substr($value, $start, $i - $start);
                $start = $i + 1;
            }
        }

        $parts[] = substr($value, $start);

        return $parts;
    }

    /**
     * @param array<string, string> $placeholders
     */
    private static function stash(string $html, string $pattern, string $kind, array &$placeholders): string
    {
        return preg_replace_callback(
            $pattern,
            static function (array $match) use ($kind, &$placeholders): string {
                $token = '<!--MJMLPHP_' . $kind . '_' . \count($placeholders) . '-->';
                $placeholders[$token] = $match[0];

                return $token;
            },
            $html,
        ) ?? $html;
    }
}
