<?php

declare(strict_types=1);

namespace MjmlPHP\Attribute;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Parser\Node;

/**
 * @internal
 */
final class AttributeMerger
{
    /**
     * @param array<string, string|null> $componentDefaults
     * @param array<string, string> $allowedAttributes
     * @return array<string, string|null>
     */
    public static function resolve(
        Node $node,
        GlobalContext $globalContext,
        RenderContext $renderContext,
        string $componentName,
        array $componentDefaults,
        array $allowedAttributes,
    ): array {
        $attrs = $componentDefaults;

        // Apply global defaults from mj-attributes (for mj-all)
        $defaultAttributes = $globalContext->getDefaultAttributes();
        if (isset($defaultAttributes['mj-all'])) {
            $attrs = array_merge($attrs, $defaultAttributes['mj-all']);
        }

        $attrs = array_merge($attrs, $node->inheritedAttributes);

        // Apply component-specific defaults from mj-attributes
        if (isset($defaultAttributes[$componentName])) {
            $attrs = array_merge($attrs, $defaultAttributes[$componentName]);
        }

        // Apply mj-class attributes declared on this node
        $mjClass = $node->attributes['mj-class'] ?? null;
        if ($mjClass !== null) {
            $classes = $globalContext->getClasses();

            foreach (explode(' ', $mjClass) as $className) {
                $className = trim($className);
                if ($className === '' || !isset($classes[$className])) {
                    continue;
                }

                $classValues = $classes[$className];

                // Merge css-class values instead of overwriting
                if (isset($attrs['css-class'], $classValues['css-class'])) {
                    $classValues['css-class'] = $attrs['css-class'] . ' ' . $classValues['css-class'];
                }

                $attrs = array_merge($attrs, $classValues);
            }
        }

        // Apply descendant defaults inherited from ancestor mj-class values
        $parentMjClass = $renderContext->parentMjClass;
        if (trim($parentMjClass) !== '') {
            $classesDefault = $globalContext->getClassesDefault();

            foreach (explode(' ', $parentMjClass) as $className) {
                $className = trim($className);
                if ($className === '' || !isset($classesDefault[$className])) {
                    continue;
                }

                if (isset($classesDefault[$className]['mj-all'])) {
                    $attrs = array_merge($attrs, $classesDefault[$className]['mj-all']);
                }

                if (isset($classesDefault[$className][$componentName])) {
                    $attrs = array_merge($attrs, $classesDefault[$className][$componentName]);
                }
            }
        }

        // Apply explicit attributes (highest priority)
        $explicit = $node->attributes;
        unset($explicit['mj-class']); // Don't include mj-class as a regular attribute

        $attrs = array_merge($attrs, $explicit);

        return self::merge($attrs, $allowedAttributes);
    }

    /**
     * Merge and format attributes against their type definitions.
     *
     * @param array<string, string|null> $attributes Raw attribute values
     * @param array<string, string> $allowedAttributes Attribute name => type string
     * @return array<string, string|null> Merged attributes
     */
    public static function merge(array $attributes, array $allowedAttributes): array
    {
        $result = [];

        foreach ($attributes as $name => $value) {
            if (!isset($allowedAttributes[$name])) {
                // Pass through attributes not in allowed list (e.g., mj-class, css-class)
                $result[$name] = $value;
                continue;
            }

            if ($allowedAttributes[$name] === 'color' && \is_string($value)) {
                $value = self::expandShorthandHexColor($value);
            }

            $result[$name] = $value;
        }

        return $result;
    }

    /**
     * Expand 3-digit shorthand hex colors (#abc) to 6-digit hex (#aabbcc),
     * matching mjml-core's Color type normalization.
     */
    private static function expandShorthandHexColor(string $value): string
    {
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $value, $matches) !== 1) {
            return $value;
        }

        return '#' . $matches[1] . $matches[1]
            . $matches[2] . $matches[2]
            . $matches[3] . $matches[3];
    }
}
