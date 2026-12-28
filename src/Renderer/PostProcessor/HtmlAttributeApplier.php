<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\TemplateSyntax;

/**
 * @internal
 */
final class HtmlAttributeApplier
{
    /**
     * Apply HTML attributes to elements matching CSS selectors.
     *
     * @param array<string, array<string, string>> $htmlAttributes Selector => [attr => value]
     * @param list<array{prefix: string, suffix: string}> $syntaxes Template delimiters protected in text
     */
    public static function apply(string $html, array $htmlAttributes, array $syntaxes = []): string
    {
        if ($htmlAttributes === []) {
            return $html;
        }

        ['content' => $protected, 'tokens' => $expressions] = TemplateSyntax::protectText($html, $syntaxes);

        // Protect remaining template syntax and other non-HTML content that contains < or >
        // from being mangled by DOMDocument (e.g. "{ if item < 5 }")
        $placeholders = [];
        $counter = 0;
        $protected = preg_replace_callback(
            '/\{[^}]*[<>][^}]*\}/',
            static function (array $match) use (&$placeholders, &$counter): string {
                $key = "___MJML_PLACEHOLDER_{$counter}___";
                $placeholders[$key] = $match[0];
                $counter++;
                return $key;
            },
            $protected,
        ) ?? $protected;

        $doc = new \DOMDocument();

        // Route libxml errors to internal buffer (HTML5 tags would otherwise
        // emit warnings). LIBXML_NONET prevents any network access for DTDs.
        $libxml = new \MjmlPHP\Parser\LibXmlErrorCollector();
        $libxml->start();
        $wrappedHtml = '<?xml encoding="UTF-8">' . $protected;
        $doc->loadHTML($wrappedHtml, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD | \LIBXML_NONET);
        $libxml->collect(restorePrevious: true);

        // Newer libxml2 versions turn the XML declaration into a comment node,
        // which saveHTML() would otherwise emit as `<!--?xml encoding="UTF-8"-->`.
        foreach (iterator_to_array($doc->childNodes) as $child) {
            if ($child instanceof \DOMProcessingInstruction && $child->target === 'xml') {
                $doc->removeChild($child);
            } elseif ($child instanceof \DOMComment && str_contains($child->data, '?xml encoding="UTF-8"')) {
                $doc->removeChild($child);
            }
        }

        $xpath = new \DOMXPath($doc);

        foreach ($htmlAttributes as $selector => $attributes) {
            // Values are MJML source text; serializing the document escapes them again.
            $attributes = array_map(
                static fn(string $value): string => html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'),
                $attributes,
            );
            $xpathQuery = self::cssToXPath($selector);

            if ($xpathQuery === null) {
                continue;
            }

            $previousUseErrors = libxml_use_internal_errors(true);
            $elements = $xpath->query($xpathQuery);
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);

            if ($elements === false) {
                continue;
            }

            foreach ($elements as $element) {
                if (!$element instanceof \DOMElement) {
                    continue;
                }

                foreach ($attributes as $attrName => $attrValue) {
                    $element->setAttribute($attrName, $attrValue);
                }
            }
        }

        // Extract the body content back
        $result = HtmlDocumentSerializer::serialize($doc);

        if ($result === false) {
            return $html;
        }

        // Remove the XML encoding declaration we added
        $result = str_replace(
            ['<?xml encoding="UTF-8">', '<!--?xml encoding="UTF-8"-->'],
            '',
            $result,
        );

        // DOMDocument wraps content in html/body tags when using loadHTML,
        // so we need to extract just the inner content
        if (preg_match('/<body>([\s\S]*)<\/body>/i', $result, $matches)) {
            $result = $matches[1];
        }

        // Restore protected template syntax
        if ($placeholders !== []) {
            $result = str_replace(array_keys($placeholders), array_values($placeholders), $result);
        }

        return TemplateSyntax::restore($result, $expressions);
    }

    /**
     * Convert a CSS selector to an XPath expression.
     *
     * Supports the full CSS selector syntax (combinators, selector lists,
     * pseudo-classes, attribute selectors) via symfony/css-selector.
     */
    private static function cssToXPath(string $selector): ?string
    {
        $selector = trim($selector);

        if ($selector === '') {
            return null;
        }

        try {
            // Use an absolute prefix so selectors are evaluated against the
            // whole document rather than only the first root element.
            return (new \Symfony\Component\CssSelector\CssSelectorConverter())->toXPath($selector, '//');
        } catch (\Symfony\Component\CssSelector\Exception\ExceptionInterface) {
            return null;
        }
    }
}
