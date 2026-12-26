<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;
use Symfony\Component\CssSelector\CssSelectorConverter;

final class CssRuleMatcher
{
    /**
     * @return list<\DOMElement>
     */
    public static function find(\DOMDocument $document, string $css): array
    {
        $nonVisual = ['HEAD', 'TITLE', 'BASE', 'LINK', 'STYLE', 'META', 'SCRIPT', 'NOSCRIPT'];
        $converter = new CssSelectorConverter();
        $xpath = new \DOMXPath($document);
        $matched = [];

        foreach (CssRuleParser::parse($css) as $rule) {
            $prelude = $rule['prelude'];
            if ($prelude === '' || str_starts_with($prelude, '@')) {
                continue;
            }

            foreach (CssRuleParser::splitSelectors($prelude) as $selector) {
                $selector = trim($selector);
                if ($selector === '') {
                    continue;
                }

                // juice skips ignored pseudo selectors and pseudo-element rules.
                if (preg_match('/:(?:hover|active|focus|visited|link|before|after|first-line|first-letter)\b|::/i', $selector) === 1) {
                    continue;
                }

                try {
                    $expression = $converter->toXPath($selector);
                } catch (\Throwable) {
                    continue;
                }

                $nodes = $xpath->query($expression);
                if ($nodes === false) {
                    continue;
                }

                foreach ($nodes as $node) {
                    if (!$node instanceof \DOMElement) {
                        continue;
                    }
                    if (\in_array(strtoupper($node->tagName), $nonVisual, true)) {
                        continue;
                    }

                    $matched[spl_object_id($node)] = $node;
                }
            }
        }

        return array_values($matched);
    }
}
