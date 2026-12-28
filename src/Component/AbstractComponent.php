<?php

declare(strict_types=1);

namespace MjmlPHP\Component;

use MjmlPHP\Attribute\AttributeMerger;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Parser\Node;

/**
 * Shared behaviour of BodyComponent and HeadComponent; extend one of those instead.
 *
 * @api
 */
abstract class AbstractComponent implements ComponentInterface
{
    /** @var array<string, string|null> */
    protected array $attributes;

    /**
     * The renderer instantiates components itself, so subclasses must keep this signature.
     */
    public function __construct(
        protected readonly Node $node,
        protected readonly GlobalContext $globalContext,
        protected readonly RenderContext $renderContext,
        protected readonly ComponentRegistry $registry,
    ) {
        $this->attributes = AttributeMerger::resolve(
            $this->node,
            $this->globalContext,
            $this->renderContext,
            static::getComponentName(),
            static::defaultAttributes(),
            static::allowedAttributes(),
        );
    }

    public static function isEndingTag(): bool
    {
        return false;
    }

    public static function isRawElement(): bool
    {
        return false;
    }

    /**
     * Nesting rules to add when this component is registered, as parent tag => allowed child tags.
     *
     * Entries are merged into the existing rules, so a component can allow
     * itself inside a built-in parent: ['mj-column' => ['mj-custom']].
     * Mirrors the static "dependencies" property of JS MJML components.
     *
     * @return array<string, list<string>>
     */
    public static function dependencies(): array
    {
        return [];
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
}
