<?php

declare(strict_types=1);

namespace MjmlPHP;

use MjmlPHP\Cache\NodeCacheInterface;
use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Component\HeadComponent;
use MjmlPHP\Hook\PipelineHooks;
use MjmlPHP\Renderer\RenderingPipeline;
use MjmlPHP\Validation\Rule\ValidationRuleInterface;

/**
 * Entry point: renders MJML and registers extensions.
 *
 * @api
 */
final class Mjml
{
    private ComponentRegistry $registry;

    private MjmlOptions $options;

    private ?NodeCacheInterface $cache;

    /** @var list<PipelineHooks> */
    private array $hooks = [];

    /** @var list<ValidationRuleInterface> */
    private array $validationRules = [];

    public function __construct(?MjmlOptions $options = null, ?NodeCacheInterface $cache = null)
    {
        $this->registry = ComponentRegistry::withDefaults();
        $this->options = $options ?? new MjmlOptions();
        $this->cache = $cache;
    }

    /**
     * Register a custom component class, replacing any component with the same tag name.
     *
     * The class must extend BodyComponent or HeadComponent.
     *
     * @param class-string<\MjmlPHP\Component\ComponentInterface> $componentClass
     *
     * @throws \InvalidArgumentException If the class extends neither.
     */
    public function registerComponent(string $componentClass): self
    {
        if (!is_subclass_of($componentClass, BodyComponent::class) && !is_subclass_of($componentClass, HeadComponent::class)) {
            throw new \InvalidArgumentException(\sprintf(
                'Component "%s" must extend %s or %s.',
                $componentClass,
                BodyComponent::class,
                HeadComponent::class,
            ));
        }

        $this->registry->register($componentClass);
        $this->registry->addDependencies($componentClass::dependencies());

        return $this;
    }

    /**
     * Allow additional child tags inside parent tags.
     *
     * Entries are merged into the existing rules. Components can declare their
     * own rules by overriding dependencies() instead.
     *
     * @param array<string, list<string>> $dependencies Parent tag => allowed child tags
     */
    public function registerDependencies(array $dependencies): self
    {
        $this->registry->addDependencies($dependencies);

        return $this;
    }

    /**
     * Add a validation rule that runs after the built-in ones.
     *
     * Rules do not run when the validation level is Skip.
     */
    public function addValidationRule(ValidationRuleInterface $rule): self
    {
        $this->validationRules[] = $rule;

        return $this;
    }

    /**
     * Register a pipeline hook for extending the render lifecycle.
     */
    public function addHook(PipelineHooks $hook): self
    {
        $this->hooks[] = $hook;

        return $this;
    }

    /**
     * Render MJML string to HTML.
     *
     * @throws \MjmlPHP\Parser\ParseException If the MJML has no mj-body or its includes are circular.
     * @throws \MjmlPHP\Validation\ValidationException If validation fails in Strict mode.
     */
    public function toHtml(string $mjml): MjmlResult
    {
        $pipeline = new RenderingPipeline($this->registry, $this->options, $this->cache, $this->hooks, $this->validationRules);

        return $pipeline->execute($mjml);
    }

    /**
     * Static convenience method to render MJML to HTML.
     *
     * @param list<class-string<\MjmlPHP\Component\ComponentInterface>> $components
     *        Optional extra component classes to register before rendering.
     *
     * @throws \MjmlPHP\Parser\ParseException If the MJML has no mj-body or its includes are circular.
     * @throws \MjmlPHP\Validation\ValidationException If validation fails in Strict mode.
     */
    public static function render(string $mjml, ?MjmlOptions $options = null, array $components = []): MjmlResult
    {
        $instance = new self($options);

        foreach ($components as $componentClass) {
            $instance->registerComponent($componentClass);
        }

        return $instance->toHtml($mjml);
    }
}
