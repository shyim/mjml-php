<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Context\GlobalContext;

/**
 * @internal
 */
final class HeadStyleBuilder
{
    public function buildMediaQueriesTags(GlobalContext $context, bool $printerSupport = false): string
    {
        $mediaQueries = $context->getMediaQueries();
        if ($mediaQueries === []) {
            return '';
        }

        $baseRules = $this->groupMediaQueries($mediaQueries);
        $thunderbirdRules = $this->groupMediaQueries($mediaQueries, '.moz-text-html ');
        $owaRules = array_map(
            static fn(string $rule): string => '[owa] ' . $rule,
            $baseRules,
        );

        $breakpoint = $context->getBreakpoint();
        $baseRulesStr = implode("\n", $baseRules);
        $thunderbirdRulesStr = implode("\n", $thunderbirdRules);

        $output = <<<HTML

    <style type="text/css">
      @media only screen and (min-width:{$breakpoint}) {
        {$baseRulesStr}
      }
    </style>
    <style media="screen and (min-width:{$breakpoint})">
      {$thunderbirdRulesStr}
    </style>


HTML;

        if ($printerSupport) {
            $output .= <<<HTML
    <style type="text/css">
      @media only print {
        {$baseRulesStr}
      }
    </style>

HTML;
        }

        if ($context->getForceOWADesktop()) {
            $owaRulesStr = implode("\n", $owaRules);

            $output .= <<<HTML
<style type="text/css">
{$owaRulesStr}
</style>
HTML;
        }

        return $output;
    }

    /**
     * Group selectors that share an identical rule body, matching MJML's
     * mediaQueries.js (`.a, .b { ... }`).
     *
     * @param array<string, string> $mediaQueries
     * @return list<string>
     */
    private function groupMediaQueries(array $mediaQueries, string $prefix = ''): array
    {
        /** @var array<string, list<string>> $grouped */
        $grouped = [];

        foreach ($mediaQueries as $className => $rule) {
            $grouped[$rule][] = $prefix . '.' . $className;
        }

        $rules = [];
        foreach ($grouped as $rule => $selectors) {
            $rules[] = implode(', ', $selectors) . ' ' . $rule;
        }

        return $rules;
    }

    public function buildStyleFromComponents(GlobalContext $context): string
    {
        $componentsHeadStyle = $context->getComponentsHeadStyle();
        $headStyle = $context->getHeadStyle();

        if ($componentsHeadStyle === [] && $headStyle === []) {
            return '';
        }

        $breakpoint = $context->getBreakpoint();
        $styles = '';

        foreach ($componentsHeadStyle as $styleFunc) {
            $result = $styleFunc($breakpoint);
            if ($result !== '') {
                $styles .= $result . "\n";
            }
        }

        foreach ($headStyle as $styleFunc) {
            $result = $styleFunc($breakpoint);
            if ($result !== '') {
                $styles .= $result . "\n";
            }
        }

        if ($styles === '') {
            return '';
        }

        return "    <style type=\"text/css\">\n{$styles}    </style>";
    }

    public function buildStyleFromTags(GlobalContext $context): string
    {
        $styles = $context->getStyles();
        if ($styles === []) {
            return '';
        }

        $stylesStr = implode("\n", $styles);

        return "    <style type=\"text/css\">\n{$stylesStr}\n    </style>";
    }
}
