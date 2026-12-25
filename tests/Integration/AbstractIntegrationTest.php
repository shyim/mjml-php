<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use PHPUnit\Framework\TestCase;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;
use Symfony\Component\CssSelector\CssSelectorConverter;

abstract class AbstractIntegrationTest extends TestCase
{
    protected function renderMjml(string $mjml, ?MjmlOptions $options = null): string
    {
        return Mjml::render($mjml, $options ?? new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
        ))->html;
    }

    /**
     * Extract a CSS style value from an element matching a CSS-like selector in the HTML.
     * Uses DOMXPath under the hood with cssToXPath conversion.
     */
    protected function extractStyleValue(string $html, string $selector, string $property): ?string
    {
        $node = $this->querySelectorAll($html, $selector)->item(0);

        if (!$node instanceof \DOMElement) {
            return null;
        }

        $style = $node->attributes->getNamedItem('style')?->nodeValue;

        if ($style === null) {
            return null;
        }

        return $this->extractCssProperty($style, $property);
    }

    /**
     * Extract an HTML attribute from the first element matching a CSS-like selector.
     */
    protected function extractAttribute(string $html, string $selector, string $attribute): ?string
    {
        $node = $this->querySelectorAll($html, $selector)->item(0);

        if (!$node instanceof \DOMElement) {
            return null;
        }

        return $node->attributes->getNamedItem($attribute)?->nodeValue;
    }

    /**
     * Query the rendered HTML using a CSS selector (via symfony/css-selector).
     *
     * @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode>
     */
    protected function querySelectorAll(string $html, string $selector): \DOMNodeList
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML($html, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD | \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false) {
            throw new \RuntimeException('Could not parse rendered HTML.');
        }

        $xpath = new \DOMXPath($doc);
        $result = $xpath->query((new CssSelectorConverter())->toXPath($selector));

        if ($result === false) {
            throw new \RuntimeException('Invalid CSS selector: ' . $selector);
        }

        return $result;
    }

    /**
     * Extract a CSS property value from an inline style string.
     */
    protected function extractCssProperty(string $style, string $property): ?string
    {
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', trim($declaration), 2);
            if (\count($parts) !== 2) {
                continue;
            }

            if (trim($parts[0]) === $property) {
                return trim($parts[1]);
            }
        }

        return null;
    }

    /**
     * Collect style values from all matched elements for a given CSS property.
     *
     * @return list<string|null>
     */
    protected function collectStyleValues(string $html, string $selector, string $property): array
    {
        $nodes = $this->querySelectorAll($html, $selector);
        $values = [];

        for ($i = 0; $i < $nodes->length; $i++) {
            $node = $nodes->item($i);
            $style = $node instanceof \DOMElement ? $node->attributes->getNamedItem('style')?->nodeValue : null;

            if ($style === null) {
                $values[] = null;
                continue;
            }

            $values[] = $this->extractCssProperty($style, $property);
        }

        return $values;
    }

    /**
     * Collect attribute values from all matched elements.
     *
     * @return list<string|null>
     */
    protected function collectAttributeValues(string $html, string $selector, string $attribute): array
    {
        $nodes = $this->querySelectorAll($html, $selector);
        $values = [];

        for ($i = 0; $i < $nodes->length; $i++) {
            $node = $nodes->item($i);
            $values[] = $node instanceof \DOMElement ? $node->attributes->getNamedItem($attribute)?->nodeValue : null;
        }

        return $values;
    }
}
