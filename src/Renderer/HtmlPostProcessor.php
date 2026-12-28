<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Renderer\PostProcessor\CssInliner;
use MjmlPHP\Renderer\PostProcessor\HtmlAttributeApplier;
use MjmlPHP\Renderer\PostProcessor\OutlookConditionalMerger;

/**
 * @internal
 */
final class HtmlPostProcessor
{
    public function __construct(private readonly MjmlOptions $options) {}

    public function prepareBody(string $bodyContent): string
    {
        $minifyOptions = $this->options->minifyOptions ?? [];
        $insertSpaces = $this->options->minify && HtmlMinifier::isWhitespaceCollapseEnabled($minifyOptions);
        $bodyContent = HtmlSpacingNormalizer::prepare($bodyContent, $insertSpaces);

        return OutlookConditionalMerger::minifyConditionalContent($bodyContent);
    }

    public function applyHtmlAttributes(string $html, GlobalContext $globalContext): string
    {
        return HtmlAttributeApplier::apply($html, $globalContext->getHtmlAttributes(), TemplateSyntax::resolve($this->options->templateSyntax));
    }

    public function finalize(string $html, GlobalContext $globalContext): string
    {
        $syntaxes = TemplateSyntax::resolve($this->options->templateSyntax);
        $inlineStyles = $globalContext->getInlineStyles();
        if ($inlineStyles !== []) {
            $html = CssInliner::inline($html, $inlineStyles, $this->options->juiceOptions ?? [], $syntaxes, $this->preservedCode());
        }

        if (str_contains($html, '<!--[if')) {
            $html = OutlookConditionalMerger::merge($html);
        }

        $html = $this->cleanOutput($html);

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

        return $html;
    }

    /**
     * @return list<string> Regular expressions for the `~` delimiter
     */
    private function preservedCode(): array
    {
        $patterns = [];
        foreach ($this->options->juicePreserveTags ?? [] as ['start' => $start, 'end' => $end]) {
            $patterns[] = str_replace('~', '\\x7E', "(?:{$start})[\\s\\S]*?(?:{$end})");
        }

        return $patterns;
    }

    private function cleanOutput(string $html): string
    {
        // Raw-text elements and Outlook conditionals retain their intentional whitespace.
        return self::transformOutsideProtectedRegions(
            $html,
            static fn(string $chunk): string => preg_replace('/^\s*\n/m', '', $chunk) ?? $chunk,
        );
    }

    /** @param callable(string): string $transform */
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
