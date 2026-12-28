<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;
use Symfony\Component\CssSelector\CssSelectorConverter;

/**
 * @internal
 */
final class CssRuleMatcher
{
    private readonly \DOMXPath $xpath;
    private readonly CssSelectorConverter $converter;

    /** @var array<string, list<\DOMElement>>|null */
    private ?array $classes = null;

    public function __construct(private readonly \DOMDocument $document)
    {
        $this->xpath = new \DOMXPath($document);
        $this->converter = new CssSelectorConverter();
    }

    /**
     * @return list<\DOMElement>
     */
    public function match(string $selector): array
    {
        if (preg_match('/^\.([a-zA-Z_][a-zA-Z0-9_-]*)(?:[ \t\r\n]+([a-zA-Z][a-zA-Z0-9]*))?$/D', $selector, $parts) === 1) {
            $roots = $this->classIndex()[$parts[1]] ?? [];
            if (!isset($parts[2])) {
                return $roots;
            }

            $matched = [];
            foreach ($roots as $root) {
                foreach ($root->getElementsByTagName(strtolower($parts[2])) as $element) {
                    if ($element->namespaceURI === null) {
                        $matched[spl_object_id($element)] = $element;
                    }
                }
            }

            return array_values($matched);
        }

        try {
            $expression = $this->converter->toXPath($selector);
        } catch (\Throwable) {
            return [];
        }

        $nodes = $this->xpath->query($expression);
        if ($nodes === false) {
            return [];
        }

        $matched = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $matched[] = $node;
            }
        }

        return $matched;
    }

    /**
     * @return array<string, list<\DOMElement>>
     */
    private function classIndex(): array
    {
        if ($this->classes !== null) {
            return $this->classes;
        }

        $this->classes = [];
        foreach ($this->document->getElementsByTagName('*') as $element) {
            $value = $element->getAttribute('class');
            if ($value === '') {
                continue;
            }
            foreach (array_unique(preg_split('/[ \t\r\n]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: []) as $class) {
                $this->classes[$class][] = $element;
            }
        }

        return $this->classes;
    }

    /**
     * @return list<\DOMElement>
     */
    public static function find(\DOMDocument $document, string $css): array
    {
        $nonVisual = ['HEAD', 'TITLE', 'BASE', 'LINK', 'STYLE', 'META', 'SCRIPT', 'NOSCRIPT'];
        $matcher = new self($document);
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

                foreach ($matcher->match($selector) as $node) {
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
