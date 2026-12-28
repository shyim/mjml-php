<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Cache\ArrayCache;
use MjmlPHP\Cache\NodeCacheInterface;
use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Component\HeadComponent;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\MjmlOptions;
use MjmlPHP\MjmlResult;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Parser\Node;
use MjmlPHP\Parser\ParseException;
use MjmlPHP\Renderer\PostProcessor\CssInliner;
use MjmlPHP\Validation\Rule\ValidationRuleInterface;
use MjmlPHP\Validation\ValidationError;
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;
use MjmlPHP\Validation\Validator;
use MjmlPHP\Hook\PipelineHooks;

/**
 * @internal
 */
final class RenderingPipeline
{
    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly MjmlOptions $options,
        private readonly ?NodeCacheInterface $cache = null,
        /** @var list<PipelineHooks> */
        private readonly array $hooks = [],
        /** @var list<ValidationRuleInterface> */
        private readonly array $validationRules = [],
    ) {}

    /**
     * @throws \MjmlPHP\Parser\ParseException
     * @throws \MjmlPHP\Validation\ValidationException
     */
    public function execute(string $mjml): MjmlResult
    {
        foreach ($this->hooks as $hook) {
            $mjml = $hook->beforeParse($mjml);
        }

        $root = $this->parse($mjml);
        foreach ($this->hooks as $hook) {
            $root = $hook->afterParse($root);
        }

        $validationErrors = $this->validate($root);
        $globalContext = $this->createGlobalContext($root);
        $headNode = $root->findFirstByTag('mj-head');
        $bodyNode = $root->findFirstByTag('mj-body');

        if ($bodyNode === null) {
            throw new ParseException('Malformed MJML: no <mj-body> found inside the root element.');
        }

        if ($headNode !== null) {
            $this->processHead($headNode, $globalContext);
        }
        foreach ($this->hooks as $hook) {
            $hook->afterHeadProcessed($globalContext);
        }

        $bodyContent = $this->renderBodyContent($root, $bodyNode, $globalContext);
        $postProcessor = new HtmlPostProcessor($this->options);
        $bodyContent = $postProcessor->prepareBody($bodyContent);

        $skeleton = $this->options->skeleton;
        $html = $skeleton !== null
            ? $skeleton($bodyContent, $globalContext, $this->options)
            : (new Skeleton())->build($bodyContent, $globalContext, $this->options);

        $html = $postProcessor->applyHtmlAttributes($html, $globalContext);

        foreach ($this->hooks as $hook) {
            $html = $hook->afterBodyRendered($html);
        }

        $html = $postProcessor->finalize($html, $globalContext);
        foreach ($this->hooks as $hook) {
            $html = $hook->afterPostProcess($html);
        }

        return new MjmlResult(html: $html, ast: $root, errors: $validationErrors, warnings: $globalContext->getWarnings());
    }

    private function parse(string $mjml): Node
    {
        $cache = $this->cache;
        $cacheKey = $cache !== null ? $this->buildCacheKey($mjml) : '';
        $root = null;

        if ($cache !== null) {
            $cached = $cache->get($cacheKey);
            if ($cached !== null) {
                // Hooks below may mutate the tree; never hand out the cached instance.
                $root = $cached->cloneTree();
            }
        }

        if ($root === null) {
            $parser = new MjmlParser($this->registry, $this->options);
            $root = $parser->parse($mjml, $this->options->actualPath ?? $this->options->filePath);

            if ($cache !== null) {
                $cache->set($cacheKey, $root->cloneTree());
            }
        }

        return $root;
    }

    /** @return list<ValidationError> */
    private function validate(Node $root): array
    {
        if ($this->options->validationLevel === ValidationLevel::Skip) {
            return [];
        }

        $validationErrors = (new Validator($this->registry, $this->validationRules))->validate($root);
        if ($validationErrors !== [] && $this->options->validationLevel === ValidationLevel::Strict) {
            throw new ValidationException($validationErrors);
        }

        return $validationErrors;
    }

    private function createGlobalContext(Node $root): GlobalContext
    {
        $globalContext = new GlobalContext();

        // Root <mjml> attributes take precedence over options/defaults.
        $lang = $root->attributes['lang'] ?? '';
        $dir = $root->attributes['dir'] ?? '';

        $globalContext->setLanguage($lang !== '' ? $lang : $this->options->language);
        $globalContext->setDir($dir !== '' ? $dir : $this->options->dir);
        $globalContext->setForceOWADesktop(($root->attributes['owa'] ?? '') === 'desktop');
        $globalContext->setFonts($this->options->fonts);
        $globalContext->setAllowedUrlSchemes($this->options->allowedUrlSchemes);
        $this->reportUnknownOptions($globalContext);

        return $globalContext;
    }

    private function reportUnknownOptions(GlobalContext $globalContext): void
    {
        $supported = ['juiceOptions' => CssInliner::OPTIONS, 'minifyOptions' => HtmlMinifier::OPTIONS];

        foreach ($supported as $option => $names) {
            foreach ($this->options->{$option} ?? [] as $name => $value) {
                // Turning off something that is not supported is fine
                if (!\in_array($name, $names, true) && $value !== false && $value !== null) {
                    $globalContext->addWarning("Ignored the unsupported key \"{$name}\" in {$option}.");
                }
            }
        }
    }

    private function renderBodyContent(Node $root, Node $bodyNode, GlobalContext $globalContext): string
    {
        $rawBeforeDoctype = [];

        // MJML only honors the position directly in <mjml>
        foreach ($root->children as $child) {
            if ($child->tagName === 'mj-raw' && ($child->attributes['position'] ?? '') === 'file-start') {
                $rawBeforeDoctype[] = trim($child->content);
            }
        }

        $bodyContent = $this->renderBody($bodyNode, $globalContext);

        $globalContext->setBeforeDoctype(implode("\n", $rawBeforeDoctype));

        return $bodyContent;
    }

    /**
     * Key the parse cache on everything that influences parsing: the source,
     * include settings, effective working directory, and the registry's
     * ending/raw tag classification.
     */
    private function buildCacheKey(string $mjml): string
    {
        $tags = [];
        foreach ($this->registry->getTagNames() as $tagName) {
            $tags[$tagName] = [
                $this->registry->isEndingTag($tagName),
                $this->registry->isRawElement($tagName),
            ];
        }
        ksort($tags);

        $payload = serialize([
            'v' => 1,
            'mjml' => $mjml,
            'ignoreIncludes' => $this->options->ignoreIncludes,
            'keepComments' => $this->options->keepComments,
            'includePath' => $this->options->includePath ?? [],
            'filePath' => $this->options->filePath,
            'actualPath' => $this->options->actualPath,
            'cwd' => getcwd() ?: '.',
            'tags' => $tags,
        ]);

        return ArrayCache::hashKey($payload);
    }

    private function processHead(Node $headNode, GlobalContext $globalContext): void
    {
        $renderContext = new RenderContext();

        foreach ($headNode->children as $child) {
            $componentClass = $this->registry->get($child->tagName);

            if ($componentClass === null) {
                continue;
            }

            $component = new $componentClass(
                $child,
                $globalContext,
                $renderContext,
                $this->registry,
            );

            if ($component instanceof HeadComponent) {
                $component->handler();
                continue;
            }

            if ($component instanceof BodyComponent && $component::isRawElement()) {
                $globalContext->addHeadRaw($component->getContent());
            }
        }
    }

    private function renderBody(Node $bodyNode, GlobalContext $globalContext): string
    {
        $componentClass = $this->registry->get('mj-body');

        if ($componentClass === null) {
            return '';
        }

        $renderContext = new RenderContext(
            containerWidth: $bodyNode->attributes['width'] ?? '600px',
        );

        /** @var BodyComponent $component */
        $component = new $componentClass(
            $bodyNode,
            $globalContext,
            $renderContext,
            $this->registry,
        );

        return $component->render();
    }
}
