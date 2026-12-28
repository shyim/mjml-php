<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * @internal
 */
final class HtmlAttributeApplier
{
    /**
     * Apply HTML attributes to the body and the elements in it that match CSS selectors.
     *
     * @param array<string, array<string, string>> $htmlAttributes Selector => [attr => value]
     * @param list<array{prefix: string, suffix: string}> $syntaxes Template delimiters, besides the common ones
     */
    public static function apply(string $html, array $htmlAttributes, array $syntaxes = []): string
    {
        if ($htmlAttributes === []) {
            return $html;
        }

        $source = new HtmlSource($html, $syntaxes);
        $matcher = new CssRuleMatcher($source->document());
        $body = $source->document()->getElementsByTagName('body')->item(0);

        foreach ($htmlAttributes as $selector => $attributes) {
            foreach ($matcher->match(trim($selector)) as $element) {
                if (!self::isInBody($element, $body)) {
                    continue;
                }

                foreach ($attributes as $name => $value) {
                    $source->setAttribute($element, $name, $value);
                }
            }
        }

        return $source->toHtml();
    }

    private static function isInBody(\DOMElement $element, ?\DOMElement $body): bool
    {
        for ($node = $element; $node !== null; $node = $node->parentNode) {
            if ($node === $body) {
                return true;
            }
        }

        return false;
    }
}
