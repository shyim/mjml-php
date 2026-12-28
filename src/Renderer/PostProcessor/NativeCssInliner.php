<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * @internal
 */
final class NativeCssInliner
{
    /**
     * @param list<list<string>>|null $originalStyleOrder
     * @param array<string, list<array{string, string}>> $declarationCache
     */
    public static function convert(string $html, string $css, ?array &$originalStyleOrder = null, array &$declarationCache = []): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $internalErrors = libxml_use_internal_errors(true);
        $document->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'));
        libxml_use_internal_errors($internalErrors);
        $document->formatOutput = true;

        if ($originalStyleOrder !== null) {
            $originalStyleOrder = InlineStyleProcessor::collectDocumentPropertyOrder($document, $declarationCache);
        }

        $rules = InlineCssRules::compile($css);
        if ($rules !== []) {
            $matcher = new CssRuleMatcher($document);
            /** @var \SplObjectStorage<\DOMElement, array<string, array{string, string, bool}>> $styles */
            $styles = new \SplObjectStorage();
            foreach ($rules as $rule) {
                if ($rule['declarations'] === []) {
                    continue;
                }
                foreach ($matcher->match($rule['selector']) as $element) {
                    $properties = $styles->offsetExists($element) ? $styles[$element] : [];
                    foreach ($rule['declarations'] as $declaration) {
                        $name = $declaration[0];
                        if (isset($properties[$name]) && $properties[$name][2] && !$declaration[2]) {
                            continue;
                        }
                        // Rules are specificity-sorted; replacing also moves the declaration to the end.
                        unset($properties[$name]);
                        $properties[$name] = $declaration;
                    }
                    $styles[$element] = $properties;
                }
            }

            $inlineCache = [];
            foreach ($styles as $element) {
                $properties = $styles[$element];
                $style = $element->getAttribute('style');
                $inline = [];
                foreach ($inlineCache[$style] ??= InlineCssRules::parseDeclarations($style) as $declaration) {
                    if (isset($inline[$declaration[0]]) && $inline[$declaration[0]][2] && !$declaration[2]) {
                        continue;
                    }
                    $inline[$declaration[0]] = $declaration;
                }
                foreach ($inline as $name => $declaration) {
                    // Inline styles win unless only the rule is !important.
                    if (isset($properties[$name]) && $properties[$name][2] && !$declaration[2]) {
                        unset($inline[$name]);
                    } else {
                        unset($properties[$name]);
                    }
                }
                $parts = [];
                foreach (array_merge($properties, $inline) as [$name, $value]) {
                    $parts[] = $name . ': ' . $value . ';';
                }
                $element->setAttribute('style', implode(' ', $parts));
            }
        }

        $root = $document->documentElement;
        if ($root === null) {
            throw new \RuntimeException('Failed to get HTML from empty document.');
        }
        $serialized = HtmlDocumentSerializer::serialize($document, $root);
        if ($serialized === false) {
            throw new \RuntimeException('Failed to get HTML from document.');
        }
        $document->removeChild($root);
        $doctype = trim($document->saveHTML() ?: '');
        if ($doctype === '<!DOCTYPE html>') {
            $doctype = strtolower($doctype);
        }

        return $doctype . "\n" . trim($serialized);
    }
}
