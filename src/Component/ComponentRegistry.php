<?php

declare(strict_types=1);

namespace MjmlPHP\Component;

/**
 * Lookup of registered components and their nesting rules.
 *
 * Components and validation rules may read from it. Register components
 * through Mjml, not through the internal mutators here.
 *
 * @api
 */
final class ComponentRegistry
{
    /** @var array<string, class-string<ComponentInterface>> */
    private array $components = [];

    /** @var array<string, list<string>> Parent tag => allowed child tags */
    private array $dependencies = [];

    /**
     * Register a component class.
     *
     * @internal Use Mjml::registerComponent()
     *
     * @param class-string<ComponentInterface> $componentClass
     */
    public function register(string $componentClass): self
    {
        $this->components[$componentClass::getComponentName()] = $componentClass;

        return $this;
    }

    /**
     * Get a component class by tag name.
     *
     * @return class-string<ComponentInterface>|null
     */
    public function get(string $tagName): ?string
    {
        return $this->components[$tagName] ?? null;
    }

    public function has(string $tagName): bool
    {
        return isset($this->components[$tagName]);
    }

    /**
     * Check if a tag name corresponds to an ending tag component.
     */
    public function isEndingTag(string $tagName): bool
    {
        $class = $this->components[$tagName] ?? null;

        if ($class === null) {
            return false;
        }

        return $class::isEndingTag();
    }

    /**
     * Check if a tag name corresponds to a raw element.
     */
    public function isRawElement(string $tagName): bool
    {
        $class = $this->components[$tagName] ?? null;

        if ($class === null) {
            return false;
        }

        return $class::isRawElement();
    }

    /**
     * Set parent-child dependency rules.
     *
     * @internal
     *
     * @param array<string, list<string>> $dependencies
     */
    public function setDependencies(array $dependencies): self
    {
        $this->dependencies = $dependencies;

        return $this;
    }

    /**
     * Merge parent-child dependency rules into the existing ones.
     *
     * @internal Use Mjml::registerDependencies()
     *
     * @param array<string, list<string>> $dependencies
     */
    public function addDependencies(array $dependencies): self
    {
        foreach ($dependencies as $parentTag => $childTags) {
            $this->dependencies[$parentTag] = array_values(array_unique([
                ...$this->dependencies[$parentTag] ?? [],
                ...$childTags,
            ]));
        }

        return $this;
    }

    /**
     * Get allowed children for a parent tag.
     *
     * @return list<string>|null
     */
    public function getAllowedChildren(string $parentTag): ?array
    {
        return $this->dependencies[$parentTag] ?? null;
    }

    /**
     * Get all registered component tag names.
     *
     * @return list<string>
     */
    public function getTagNames(): array
    {
        return array_keys($this->components);
    }

    /**
     * Create a registry with all default MJML components.
     *
     * @internal
     */
    public static function withDefaults(): self
    {
        $registry = new self();

        // Head components
        $registry->register(\MjmlPHP\Component\Head\MjHead::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadTitle::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadPreview::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadFont::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadStyle::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadBreakpoint::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadAttributes::class);
        $registry->register(\MjmlPHP\Component\Head\MjHeadHtmlAttributes::class);

        // Body components
        $registry->register(\MjmlPHP\Component\Body\MjBody::class);
        $registry->register(\MjmlPHP\Component\Body\MjSection::class);
        $registry->register(\MjmlPHP\Component\Body\MjColumn::class);
        $registry->register(\MjmlPHP\Component\Body\MjWrapper::class);
        $registry->register(\MjmlPHP\Component\Body\MjGroup::class);
        $registry->register(\MjmlPHP\Component\Body\MjText::class);
        $registry->register(\MjmlPHP\Component\Body\MjImage::class);
        $registry->register(\MjmlPHP\Component\Body\MjButton::class);
        $registry->register(\MjmlPHP\Component\Body\MjDivider::class);
        $registry->register(\MjmlPHP\Component\Body\MjSpacer::class);
        $registry->register(\MjmlPHP\Component\Body\MjTable::class);
        $registry->register(\MjmlPHP\Component\Body\MjRaw::class);
        $registry->register(\MjmlPHP\Component\Body\MjHero::class);
        $registry->register(\MjmlPHP\Component\Body\MjCarousel::class);
        $registry->register(\MjmlPHP\Component\Body\MjCarouselImage::class);
        $registry->register(\MjmlPHP\Component\Body\MjAccordion::class);
        $registry->register(\MjmlPHP\Component\Body\MjAccordionElement::class);
        $registry->register(\MjmlPHP\Component\Body\MjAccordionTitle::class);
        $registry->register(\MjmlPHP\Component\Body\MjAccordionText::class);
        $registry->register(\MjmlPHP\Component\Body\MjNavbar::class);
        $registry->register(\MjmlPHP\Component\Body\MjNavbarLink::class);
        $registry->register(\MjmlPHP\Component\Body\MjSocial::class);
        $registry->register(\MjmlPHP\Component\Body\MjSocialElement::class);

        // Dependencies (parent → allowed children), aligned with MJML 5.4.1
        // (mjml-preset-core/lib/dependencies.js). The '*' entry allows any
        // registered child tag.
        $registry->setDependencies([
            'mjml' => ['mj-body', 'mj-head', 'mj-raw'],
            'mj-head' => [
                'mj-attributes', 'mj-breakpoint', 'mj-font',
                'mj-html-attributes', 'mj-preview', 'mj-style', 'mj-title', 'mj-raw',
            ],
            'mj-body' => ['mj-raw', 'mj-section', 'mj-wrapper', 'mj-hero'],
            'mj-section' => ['mj-column', 'mj-group', 'mj-raw'],
            'mj-wrapper' => ['mj-hero', 'mj-raw', 'mj-section'],
            'mj-group' => ['mj-column', 'mj-raw'],
            'mj-column' => [
                'mj-accordion', 'mj-button', 'mj-carousel', 'mj-divider',
                'mj-image', 'mj-raw', 'mj-social', 'mj-spacer', 'mj-table',
                'mj-text', 'mj-navbar',
            ],
            'mj-hero' => [
                'mj-accordion', 'mj-button', 'mj-carousel', 'mj-divider',
                'mj-image', 'mj-social', 'mj-spacer', 'mj-table', 'mj-text',
                'mj-navbar', 'mj-raw',
            ],
            'mj-accordion' => ['mj-accordion-element', 'mj-raw'],
            'mj-accordion-element' => ['mj-accordion-title', 'mj-accordion-text', 'mj-raw'],
            'mj-accordion-title' => [],
            'mj-accordion-text' => [],
            'mj-navbar' => ['mj-navbar-link', 'mj-raw'],
            'mj-carousel' => ['mj-carousel-image'],
            'mj-carousel-image' => [],
            'mj-social' => ['mj-social-element', 'mj-raw'],
            'mj-social-element' => [],
            'mj-attributes' => ['*'],
            'mj-html-attributes' => ['mj-selector'],
            'mj-html-attribute' => [],
            'mj-selector' => ['mj-html-attribute'],
            'mj-button' => [],
            'mj-divider' => [],
            'mj-image' => [],
            'mj-raw' => [],
            'mj-spacer' => [],
            'mj-table' => [],
            'mj-text' => [],
        ]);

        return $registry;
    }
}
