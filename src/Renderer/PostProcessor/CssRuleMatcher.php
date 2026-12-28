<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;
use Symfony\Component\CssSelector\CssSelectorConverter;

/**
 * Finds the elements a CSS selector matches.
 *
 * Besides CSS, it knows the selectors that MJML supports through cheerio:
 * `:has()`, `:contains()`, and the position filters such as `:first` and `:eq()`.
 *
 * @internal
 */
final class CssRuleMatcher
{
    private const POSITION_FILTERS = ['first', 'last', 'eq', 'nth', 'gt', 'lt', 'even', 'odd'];

    /** Marks the elements that the rest of a selector starts from. */
    private const CONTEXT = 'data-mjmlphp-context';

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

        if (preg_match('/:(?:has|contains|' . implode('|', self::POSITION_FILTERS) . ')(?![\w-])/i', $selector) !== 1) {
            return $this->query($selector);
        }

        $matched = [];
        foreach (CssRuleParser::splitSelectors($selector) as $part) {
            foreach ($this->matchExtended(trim($part)) as $element) {
                $matched[spl_object_id($element)] = $element;
            }
        }

        return array_values($matched);
    }

    /**
     * @return list<\DOMElement>
     */
    private function query(string $selector): array
    {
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
     * Match a single selector that contains filters CSS does not have: match
     * up to the first filter, apply it, and match the rest from there.
     *
     * @return list<\DOMElement>
     */
    private function matchExtended(string $selector): array
    {
        $filter = self::findFilter($selector);
        if ($filter === null) {
            return $this->query($selector);
        }

        ['offset' => $offset, 'length' => $length, 'name' => $name, 'argument' => $argument] = $filter;
        $before = substr($selector, 0, $offset);
        if ($before === '' || preg_match('/[\s>+~]$/', $before) === 1) {
            $before .= '*';
        }

        $elements = $this->query($before);
        $elements = match ($name) {
            'has' => array_filter($elements, fn(\DOMElement $element): bool => $this->has($element, (string) $argument)),
            'contains' => array_filter($elements, static fn(\DOMElement $element): bool => str_contains($element->textContent, self::unquote((string) $argument))),
            default => self::filterByPosition($elements, $name, (int) $argument),
        };

        $after = substr($selector, $offset + $length);
        if ($after === '') {
            return array_values($elements);
        }

        return $this->withContext($elements, fn(string $context): array => $this->matchExtended($context . $after));
    }

    private function has(\DOMElement $element, string $argument): bool
    {
        foreach (CssRuleParser::splitSelectors($argument) as $selector) {
            $matched = $this->withContext([$element], fn(string $context): array => $this->matchExtended($context . ' ' . trim($selector)));
            if ($matched !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<\DOMElement> $elements
     * @param callable(string): list<\DOMElement> $match Receives a selector for the given elements
     * @return list<\DOMElement>
     */
    private function withContext(array $elements, callable $match): array
    {
        static $contexts = 0;
        $name = self::CONTEXT . '-' . ++$contexts;

        foreach ($elements as $element) {
            $element->setAttribute($name, '');
        }

        try {
            return $match("[{$name}]");
        } finally {
            foreach ($elements as $element) {
                $element->removeAttribute($name);
            }
        }
    }

    /**
     * @param list<\DOMElement> $elements
     * @return list<\DOMElement>
     */
    private static function filterByPosition(array $elements, string $name, int $position): array
    {
        if ($position < 0) {
            $position += \count($elements);
        }

        return array_values(array_filter($elements, static fn(int $index): bool => match ($name) {
            'first' => $index === 0,
            'last' => $index === \count($elements) - 1,
            'eq', 'nth' => $index === $position,
            'gt' => $index > $position,
            'lt' => $index < $position,
            'even' => $index % 2 === 0,
            default => $index % 2 === 1,
        }, \ARRAY_FILTER_USE_KEY));
    }

    /**
     * Find the first filter that is not inside brackets, quotes, or another pseudo-class.
     *
     * @return array{offset: int, length: int, name: string, argument: string|null}|null
     */
    private static function findFilter(string $selector): ?array
    {
        $argument = '\((?<argument>(?:"[^"]*"|\'[^\']*\'|[^()"\']|(?<nested>\((?:[^()]|(?&nested))*\)))*)\)';
        $pattern = '/(?:"[^"]*"|\'[^\']*\'|\[(?:"[^"]*"|\'[^\']*\'|[^\]"\'])*\]|\\\\.)(*SKIP)(*FAIL)'
            . '|:(?<name>[a-z-]+)(?:' . $argument . ')?/i';

        if (preg_match_all($pattern, $selector, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }

        foreach ($matches as $match) {
            $name = strtolower((string) $match['name'][0]);
            if ($name === 'has' || $name === 'contains' || \in_array($name, self::POSITION_FILTERS, true)) {
                return [
                    'offset' => $match[0][1],
                    'length' => \strlen((string) $match[0][0]),
                    'name' => $name,
                    'argument' => $match['argument'][0] ?? null,
                ];
            }
        }

        return null;
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);

        return preg_match('/^(["\'])(.*)\1$/s', $value, $match) === 1 ? $match[2] : $value;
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
}
