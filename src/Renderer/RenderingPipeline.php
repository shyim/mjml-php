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
use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\MjmlOptions;
use MjmlPHP\MjmlResult;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Parser\Node;
use MjmlPHP\Renderer\HtmlSpacingNormalizer;
use MjmlPHP\Renderer\PostProcessor\CssInliner;
use MjmlPHP\Renderer\PostProcessor\HtmlAttributeApplier;
use MjmlPHP\Renderer\PostProcessor\OutlookConditionalMerger;
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;
use MjmlPHP\Validation\Validator;
use MjmlPHP\Hook\PipelineHooks;

final class RenderingPipeline
{
    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly MjmlOptions $options,
        private readonly ?NodeCacheInterface $cache = null,
        /** @var list<PipelineHooks> */
        private readonly array $hooks = [],
    ) {}

    /**
     * @throws \MjmlPHP\Parser\ParseException
     * @throws \MjmlPHP\Validation\ValidationException
     */
    public function execute(string $mjml): MjmlResult
    {
        // 0. Before-parse hooks
        foreach ($this->hooks as $hook) {
            $mjml = $hook->beforeParse($mjml);
        }

        // 1. Parse MJML string to Node tree (with optional caching)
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

        // After-parse hooks
        foreach ($this->hooks as $hook) {
            $root = $hook->afterParse($root);
        }

        // 2. Validate (if not Skip)
        $validationErrors = [];
        if ($this->options->validationLevel !== ValidationLevel::Skip) {
            $validator = new Validator($this->registry);
            $validationErrors = $validator->validate($root);

            if ($validationErrors !== [] && $this->options->validationLevel === ValidationLevel::Strict) {
                throw new ValidationException($validationErrors);
            }
        }

        // 3. Initialize global context
        $globalContext = new GlobalContext();

        // Root <mjml> attributes take precedence over options/defaults.
        $lang = $root->attributes['lang'] ?? '';
        $dir = $root->attributes['dir'] ?? '';

        $globalContext->setLanguage($lang !== '' ? $lang : $this->options->language);
        $globalContext->setDir($dir !== '' ? $dir : $this->options->dir);
        $globalContext->setForceOWADesktop(($root->attributes['owa'] ?? '') === 'desktop');
        $globalContext->setFonts($this->options->fonts);

        // 4. Find mj-head and mj-body nodes
        $headNode = $root->findFirstByTag('mj-head');
        $bodyNode = $root->findFirstByTag('mj-body');

        // 5. Process mj-head (populates globalContext)
        if ($headNode !== null) {
            $this->processHead($headNode, $globalContext);
        }

        // After-head-processed hooks
        foreach ($this->hooks as $hook) {
            $hook->afterHeadProcessed($globalContext);
        }

        // 6. Render mj-body
        $bodyContent = '';
        $rawBeforeDoctype = '';

        foreach ($root->children as $child) {
            if ($child->tagName === 'mj-raw' && ($child->attributes['position'] ?? '') === 'file-start') {
                $rawBeforeDoctype .= trim($child->content);
            }
        }

        if ($bodyNode !== null) {
            // Handle raw elements at file-start position
            foreach ($bodyNode->children as $child) {
                if ($child->tagName === 'mj-raw' && ($child->attributes['position'] ?? '') === 'file-start') {
                    $rawBeforeDoctype .= trim($child->content);
                }
            }

            $bodyContent = $this->renderBody($bodyNode, $globalContext);
        }

        $globalContext->setBeforeDoctype($rawBeforeDoctype);

        // 7. Resolve user-content markers and prepare body whitespace for minification
        $minifyOptions = $this->options->minifyOptions ?? [];
        $insertSpaces = $this->options->minify && HtmlMinifier::isWhitespaceCollapseEnabled($minifyOptions);
        $bodyContent = HtmlSpacingNormalizer::prepare($bodyContent, $insertSpaces);
        $bodyContent = OutlookConditionalMerger::minifyConditionalContent($bodyContent);

        // 8. Apply HTML attributes via post-processing
        $htmlAttributes = $globalContext->getHtmlAttributes();
        if ($htmlAttributes !== []) {
            $bodyContent = HtmlAttributeApplier::apply($bodyContent, $htmlAttributes);
        }

        // 9. Wrap in HTML skeleton
        $skeleton = $this->options->skeleton;
        $html = $skeleton !== null
            ? $skeleton($bodyContent, $globalContext, $this->options)
            : (new Skeleton())->build($bodyContent, $globalContext, $this->options);

        // After-body-rendered hooks
        foreach ($this->hooks as $hook) {
            $html = $hook->afterBodyRendered($html);
        }

        // 10. Inline CSS only when mj-style inline blocks exist, matching MJML's juice invocation
        $inlineStyles = $globalContext->getInlineStyles();
        if ($inlineStyles !== []) {
            $html = CssInliner::inline($html, $inlineStyles, $this->options->juiceOptions ?? []);
        }

        // 11. Merge Outlook conditionals (skip when the output contains none)
        if (str_contains($html, '<!--[if')) {
            $html = OutlookConditionalMerger::merge($html);
        }

        // 12. Clean up extra whitespace in output
        $html = $this->cleanOutput($html);

        $syntaxes = TemplateSyntax::resolve($this->options->templateSyntax);

        $shouldValidateStyles = false;
        $sanitizeContext = '';
        if ($this->options->sanitizeStyles) {
            if ($this->options->minify) {
                $shouldValidateStyles = HtmlMinifier::isCssMinifyEnabled($this->options->minifyOptions ?? []);
                $sanitizeContext = 'CSS minification';
            } elseif ($this->options->beautify) {
                $shouldValidateStyles = true;
                $sanitizeContext = 'beautification';
            }
        }

        if ($shouldValidateStyles) {
            TemplateSyntax::validateCssInHtml(
                $html,
                $syntaxes,
                $this->options->allowMixedSyntax,
                $sanitizeContext,
            );
        }

        if ($this->options->minify) {
            $html = HtmlMinifier::minify(
                $html,
                $this->options->keepComments,
                $this->options->minifyOptions ?? [],
                $syntaxes,
            );
        } elseif ($this->options->beautify) {
            $html = HtmlFormatter::beautify($html);
        }

        // After-post-process hooks
        foreach ($this->hooks as $hook) {
            $html = $hook->afterPostProcess($html);
        }

        return new MjmlResult(html: $html, ast: $root, errors: $validationErrors);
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

    private function cleanOutput(string $html): string
    {
        // Remove empty lines that accumulate from template concatenation, but
        // protect content inside <style>, <pre>, <textarea>, and Outlook
        // conditional comments from getting their intentional whitespace
        // collapsed.
        return self::transformOutsideProtectedRegions(
            $html,
            static fn(string $chunk): string => preg_replace('/^\s*\n/m', '', $chunk) ?? $chunk,
        );
    }

    /**
     * Apply $transform to regions of $html that are not inside <style>, <pre>,
     * <textarea>, or Outlook conditional comments. Protected regions are
     * passed through unchanged.
     *
     * @param callable(string): string $transform
     */
    private static function transformOutsideProtectedRegions(string $html, callable $transform): string
    {
        $pattern = '/(<style\b[^>]*>[\s\S]*?<\/style\s*>|<pre\b[^>]*>[\s\S]*?<\/pre\s*>|<textarea\b[^>]*>[\s\S]*?<\/textarea\s*>|<!--\[if\s[^\]]*\]>(?!<!-->)[\s\S]*?<!\[endif\]-->)/i';

        $parts = preg_split($pattern, $html, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $transform($html);
        }

        $out = '';
        foreach ($parts as $index => $segment) {
            // Even indices are outside protected regions; odd indices are the
            // protected regions themselves and must be preserved verbatim.
            $out .= $index % 2 === 0 ? $transform($segment) : $segment;
        }

        return $out;
    }
}
