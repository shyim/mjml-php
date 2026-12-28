<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;

/**
 * @internal
 */
final class InlineStyleProcessor
{
    /**
     * @param array<string, mixed> $options
     * @param list<list<string>>|null $originalStyleOrder
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     */
    public static function apply(string $html, string $css, array $options, ?array $originalStyleOrder = null, array &$declarationCache = []): string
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

        $elements = CssRuleMatcher::find($document, $css);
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

                    if (self::reorderStyleDeclarations($element, $originalProperties, $declarationCache)) {
                        $changed = true;
                    }
                }
            }
        }

        foreach ($elements as $element) {
            if (self::applyAttributeShortcutsToElement($element, $options, $declarationCache)) {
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

        $serialized = HtmlDocumentSerializer::serialize($document, $htmlElement);

        return $serialized === false ? $html : $prefix . trim($serialized);
    }

    /**
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     * @return list<array{0: string, 1: string}>
     */
    private static function parseDeclarations(string $style, array &$declarationCache): array
    {
        return $declarationCache[$style] ??= CssRuleParser::parseDeclarations($style);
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
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     * @return list<list<string>>
     */
    public static function collectPropertyOrder(string $html, array &$declarationCache = []): array
    {
        $document = self::loadHtmlDocument($html);

        return $document === null ? [] : self::collectDocumentPropertyOrder($document, $declarationCache);
    }

    /**
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     * @return list<list<string>>
     */
    public static function collectDocumentPropertyOrder(\DOMDocument $document, array &$declarationCache = []): array
    {
        if ($document->documentElement === null) {
            return [];
        }

        $order = [];
        foreach (self::collectElements($document->documentElement) as $element) {
            $properties = [];
            $style = $element->getAttribute('style');
            if ($style !== '') {
                foreach (self::parseDeclarations($style, $declarationCache) as [$property]) {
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
     * declarations. Reorder without changing the cascade's computed values.
     *
     * @param list<string> $originalProperties
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     */
    private static function reorderStyleDeclarations(\DOMElement $element, array $originalProperties, array &$declarationCache): bool
    {
        $style = $element->getAttribute('style');
        if ($style === '') {
            return false;
        }

        $current = self::parseDeclarations($style, $declarationCache);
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
     * @param array<string, mixed> $options
     * @param array<string, list<array{0: string, 1: string}>> $declarationCache
     */
    private static function applyAttributeShortcutsToElement(\DOMElement $element, array $options, array &$declarationCache): bool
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

        $declarations = self::parseDeclarations($styleAttribute, $declarationCache);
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
}
