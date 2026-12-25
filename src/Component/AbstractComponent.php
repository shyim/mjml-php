<?php

declare(strict_types=1);

namespace MjmlPHP\Component;

use MjmlPHP\Attribute\AttributeMerger;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Parser\Node;

abstract class AbstractComponent implements ComponentInterface
{
    /** @var array<string, string|null> */
    protected array $attributes;

    public function __construct(
        protected readonly Node $node,
        protected readonly GlobalContext $globalContext,
        protected readonly RenderContext $renderContext,
        protected readonly ComponentRegistry $registry,
    ) {
        $this->attributes = $this->buildAttributes();
    }

    public static function isEndingTag(): bool
    {
        return false;
    }

    public static function isRawElement(): bool
    {
        return false;
    }

    public function getAttribute(string $name): ?string
    {
        return $this->attributes[$name] ?? null;
    }

    public function getContent(): string
    {
        return trim($this->node->content);
    }

    /**
     * Render an MJML string fragment within this component's context.
     */
    protected function renderMjml(string $mjml): string
    {
        $parser = new MjmlParser($this->registry);
        $node = $parser->parse("<fragment>{$mjml}</fragment>");

        $childContext = $this->renderContext->withParentMjClass($this->getNextParentMjClass());

        $output = '';
        foreach ($node->children as $child) {
            $output .= $this->processNode($child, $childContext);
        }

        return $output;
    }

    /**
     * Process a single Node into rendered HTML.
     */
    protected function processNode(Node $node, ?RenderContext $renderContext = null): string
    {
        $componentClass = $this->registry->get($node->tagName);

        if ($componentClass === null) {
            return '';
        }

        $component = new $componentClass(
            $node,
            $this->globalContext,
            $renderContext ?? $this->renderContext,
            $this->registry,
        );

        if ($component instanceof BodyComponent) {
            return $component->render();
        }

        if ($component instanceof HeadComponent) {
            $component->handler();
            return '';
        }

        return '';
    }

    /**
     * The mj-class chain that descendant components inherit from this node.
     * A node's own mj-class replaces the inherited chain, matching mjml-core.
     */
    protected function getNextParentMjClass(): string
    {
        return $this->node->attributes['mj-class'] ?? $this->renderContext->parentMjClass;
    }

    /**
     * Build the final attributes by merging defaults, global defaults, class defaults, and explicit values.
     *
     * @return array<string, string|null>
     */
    private function buildAttributes(): array
    {
        $componentName = static::getComponentName();

        // Start with component defaults
        $attrs = static::defaultAttributes();

        // Apply global defaults from mj-attributes (for mj-all)
        $defaultAttributes = $this->globalContext->getDefaultAttributes();
        if (isset($defaultAttributes['mj-all'])) {
            $attrs = array_merge($attrs, $defaultAttributes['mj-all']);
        }

        // Apply component-specific defaults from mj-attributes
        if (isset($defaultAttributes[$componentName])) {
            $attrs = array_merge($attrs, $defaultAttributes[$componentName]);
        }

        // Apply mj-class attributes declared on this node
        $mjClass = $this->node->attributes['mj-class'] ?? null;
        if ($mjClass !== null) {
            $classes = $this->globalContext->getClasses();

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
        $parentMjClass = $this->renderContext->parentMjClass;
        if (trim($parentMjClass) !== '') {
            $classesDefault = $this->globalContext->getClassesDefault();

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
        $explicit = $this->node->attributes;
        unset($explicit['mj-class']); // Don't include mj-class as a regular attribute

        $attrs = array_merge($attrs, $explicit);

        return AttributeMerger::merge($attrs, static::allowedAttributes());
    }
}
