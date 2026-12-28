<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\RenderException;

/**
 * An HTML document that is queried through a DOM but edited as text.
 *
 * Writing a DOMDocument back to HTML escapes template expressions, breaks PHP
 * tags, and adds line breaks between elements. So the DOM is only used to find
 * elements, and edits go into the original text. Everything else stays as is.
 *
 * @internal
 */
final class HtmlSource
{
    /** Links an element of the DOM to its start tag in the text. */
    private const MARKER = 'data-mjmlphp-tag';

    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Character class content: plain text in attribute values such as styles, URLs, and base64 data. */
    private const PLAIN = '\w\s+/=;:,.#-';

    private readonly \DOMDocument $document;

    /** @var array<int, array{name: string, offset: int, length: int, selfClosing: bool}> */
    private array $startTags = [];

    /** @var list<array{name: string, offset: int, index: int|null}> Start tags (with their index) and end tags in order */
    private array $boundaries = [];

    /** @var array<int, array<string, array{value: string, span: array{int, int}|null}>> */
    private array $attributes = [];

    /** @var array<int, array<string, string|null>> */
    private array $changedAttributes = [];

    /** @var array<int, string> Text offset => HTML inserted there */
    private array $insertions = [];

    private readonly string $attributePattern;

    /**
     * @param list<array{prefix: string, suffix: string}> $syntaxes Template delimiters, besides the common ones
     * @param list<string> $preserved Regular expressions (without delimiters) of code that is not HTML
     */
    public function __construct(private readonly string $html, array $syntaxes = [], array $preserved = [])
    {
        $code = implode('|', [...$preserved, ...TemplateSyntax::expressionPatterns($syntaxes)]);
        // Characters no expression starts with are read in one step, or long values run into the PCRE limits.
        $prefixes = implode('', array_map(static fn(array $syntax): string => $syntax['prefix'][0], $syntaxes));
        $plain = $preserved === [] && preg_match('~[' . self::PLAIN . ']~', $prefixes) !== 1 ? '[' . self::PLAIN . ']++|' : '';
        $value = "\"(?:{$plain}{$code}|[^\"])*+\"|'(?:{$plain}{$code}|[^'])*+'";
        $this->attributePattern = "~(?:{$code})(*SKIP)(*FAIL)|([^\\s=>\"'/]+)(?:\\s*+=\\s*+({$value}|[^\\s>\"']++))?~i";

        // Content before the doctype would make the parser open the body too early.
        $start = preg_match('/<!doctype\b/i', $html, $match, \PREG_OFFSET_CAPTURE) === 1 ? $match[0][1] : 0;
        $markup = $this->index(
            "~<!--(?:[^-]++|-(?!->))*+-->"
            . "|(?<code>{$code})"
            . '|<(?<raw>style|script|textarea|title)\b(?:' . $value . '|[^>"\'])*+>(?<text>(?:[^<]++|<(?!/(?P=raw)\s*+>))*+)</(?P=raw)\s*+>'
            . "|</(?<end>[a-z][^\\s/>]*+)[^>]*+>"
            . "|<(?<start>[a-z][^\\s/>]*+)(?:{$code}|{$value}|[^>\"'])*+>~i",
            $start,
        );

        $this->document = new \DOMDocument('1.0', 'UTF-8');
        $internalErrors = libxml_use_internal_errors(true);
        if (trim($markup) !== '') {
            $this->document->loadHTML(
                mb_encode_numericentity($markup, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'),
                \LIBXML_NONET | \LIBXML_PARSEHUGE,
            );
        }
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);
    }

    public function document(): \DOMDocument
    {
        return $this->document;
    }

    /**
     * The value as written in the source, or null if it is not set.
     */
    public function attribute(\DOMElement $element, string $name): ?string
    {
        $index = $this->indexOf($element);
        if ($index === null) {
            return null;
        }

        if (\array_key_exists($name, $this->changedAttributes[$index] ?? [])) {
            return $this->changedAttributes[$index][$name];
        }

        return $this->attributesOf($index)[$name]['value'] ?? null;
    }

    /**
     * Set an attribute to a value in source form, or remove it with null.
     */
    public function setAttribute(\DOMElement $element, string $name, ?string $value): void
    {
        $index = $this->indexOf($element);
        if ($index !== null) {
            $this->changedAttributes[$index][$name] = $value;
        }
    }

    public function prepend(\DOMElement $element, string $html): void
    {
        $index = $this->indexOf($element);
        if ($index === null || $this->isEmptyElement($index)) {
            return;
        }

        $offset = $this->startTags[$index]['offset'] + $this->startTags[$index]['length'];
        $this->insertions[$offset] = $html . ($this->insertions[$offset] ?? '');
    }

    public function append(\DOMElement $element, string $html): void
    {
        $index = $this->indexOf($element);
        $offset = $index === null ? null : $this->endOf($index);
        if ($offset !== null) {
            $this->insertions[$offset] = ($this->insertions[$offset] ?? '') . $html;
        }
    }

    public function toHtml(): string
    {
        /** @var array<int, array{int, string}> $edits Text offset => [replaced length, replacement] */
        $edits = [];
        foreach ($this->changedAttributes as $index => $changes) {
            $tag = $this->startTags[$index];
            $edits[$tag['offset']] = [$tag['length'], $this->rewriteTag($index, $changes)];
        }

        ksort($edits);
        ksort($this->insertions);

        $html = '';
        $position = 0;
        $insertions = $this->insertions;
        foreach ($edits as $offset => [$length, $replacement]) {
            $html .= $this->copy($position, $offset, $insertions) . $replacement;
            $position = $offset + $length;
        }

        return $html . $this->copy($position, \strlen($this->html), $insertions);
    }

    /**
     * Record all tags and return the markup for the DOM, with each start tag marked.
     */
    private function index(string $pattern, int $start): string
    {
        $count = preg_match_all($pattern, $this->html, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL, $start);
        if ($count === false) {
            throw new RenderException('Failed to read the rendered HTML: ' . preg_last_error_msg());
        }

        $markup = '';
        $position = $start;
        foreach ($matches as $match) {
            [$source, $offset] = $match[0];
            $markup .= substr($this->html, $position, $offset - $position);
            $position = $offset + \strlen((string) $source);

            if (isset($match['code'][0])) {
                $markup .= htmlspecialchars($match['code'][0], \ENT_QUOTES | \ENT_SUBSTITUTE);
            } elseif (isset($match['raw'][0])) {
                // The content is not HTML, and no selector depends on it.
                $length = $match['text'][1] - $offset;
                $markup .= $this->addStartTag($match['raw'][0], $offset, $length) . "</{$match['raw'][0]}>";
                $this->boundaries[] = ['name' => strtolower($match['raw'][0]), 'offset' => $match['text'][1] + \strlen((string) $match['text'][0]), 'index' => null];
            } elseif (isset($match['end'][0])) {
                $markup .= $source;
                $this->boundaries[] = ['name' => strtolower($match['end'][0]), 'offset' => $offset, 'index' => null];
            } elseif (isset($match['start'][0])) {
                $markup .= $this->addStartTag($match['start'][0], $offset, \strlen((string) $source));
            }
        }

        return $markup . substr($this->html, $position);
    }

    private function addStartTag(string $name, int $offset, int $length): string
    {
        $index = \count($this->startTags);
        $selfClosing = $this->html[$offset + $length - 2] === '/';
        $this->startTags[$index] = ['name' => strtolower($name), 'offset' => $offset, 'length' => $length, 'selfClosing' => $selfClosing];
        $this->boundaries[] = ['name' => strtolower($name), 'offset' => $offset, 'index' => $index];

        $tag = "<{$name} " . self::MARKER . "=\"{$index}\"";
        foreach ($this->attributesOf($index) as $attribute => ['value' => $value]) {
            $tag .= " {$attribute}=\"" . str_replace('"', '&quot;', $value) . '"';
        }

        return $tag . ($selfClosing ? '/>' : '>');
    }

    /**
     * @return array<string, array{value: string, span: array{int, int}|null}> Lowercase name => value, and its place in the tag
     */
    private function attributesOf(int $index): array
    {
        if (isset($this->attributes[$index])) {
            return $this->attributes[$index];
        }

        $tag = $this->startTags[$index];
        $source = substr($this->html, $tag['offset'], $tag['length']);
        $attributes = [];
        preg_match_all($this->attributePattern, $source, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL, \strlen($tag['name']) + 1);

        foreach ($matches as $match) {
            $name = strtolower((string) $match[1][0]);
            // The first of two attributes with the same name counts.
            if (isset($attributes[$name])) {
                continue;
            }
            $value = $match[2][0] ?? '';
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $value = substr($value, 1, -1);
            }
            $attributes[$name] = ['value' => $value, 'span' => [$match[0][1], \strlen((string) $match[0][0])]];
        }

        return $this->attributes[$index] = $attributes;
    }

    /**
     * @param array<string, string|null> $changes
     */
    private function rewriteTag(int $index, array $changes): string
    {
        $tag = $this->startTags[$index];
        $source = substr($this->html, $tag['offset'], $tag['length']);
        $added = '';
        $replacements = [];

        foreach ($changes as $name => $value) {
            $span = $this->attributesOf($index)[strtolower($name)]['span'] ?? null;
            $attribute = $value === null ? '' : $name . '="' . str_replace('"', '&quot;', $value) . '"';
            if ($span !== null) {
                $replacements[$span[0]] = [$span[1], $attribute];
            } elseif ($attribute !== '') {
                $added .= ' ' . $attribute;
            }
        }

        krsort($replacements);
        foreach ($replacements as $offset => [$length, $attribute]) {
            if ($attribute === '') {
                $length += strspn($source, " \t\r\n", $offset + $length);
            }
            $source = substr_replace($source, $attribute, $offset, $length);
        }

        if ($added === '') {
            return $source;
        }

        $end = $tag['selfClosing'] ? '/>' : '>';
        $inner = substr($source, 0, -\strlen($end));

        return rtrim($inner) . $added . ($tag['selfClosing'] ? ' ' : '') . $end;
    }

    /**
     * Copy a part of the source together with the insertions that fall into it.
     *
     * @param array<int, string> $insertions Sorted by offset; the ones used are removed
     */
    private function copy(int $from, int $to, array &$insertions): string
    {
        $html = '';
        foreach ($insertions as $offset => $insertion) {
            if ($offset > $to) {
                break;
            }
            $html .= substr($this->html, $from, $offset - $from) . $insertion;
            $from = $offset;
            unset($insertions[$offset]);
        }

        return $html . substr($this->html, $from, $to - $from);
    }

    private function indexOf(\DOMElement $element): ?int
    {
        $index = $element->getAttribute(self::MARKER);

        return $index !== '' && isset($this->startTags[(int) $index]) ? (int) $index : null;
    }

    private function isEmptyElement(int $index): bool
    {
        return $this->startTags[$index]['selfClosing'] || \in_array($this->startTags[$index]['name'], self::VOID_ELEMENTS, true);
    }

    /**
     * The offset of the element's end tag, or null if it has none.
     */
    private function endOf(int $index): ?int
    {
        if ($this->isEmptyElement($index)) {
            return null;
        }

        $name = $this->startTags[$index]['name'];
        $depth = 0;
        $inside = false;
        foreach ($this->boundaries as $boundary) {
            $inside = $inside || $boundary['index'] === $index;
            if (!$inside || $boundary['name'] !== $name) {
                continue;
            }
            if ($boundary['index'] === null) {
                $depth--;
            } elseif (!$this->startTags[$boundary['index']]['selfClosing']) {
                $depth++;
            }
            if ($depth === 0) {
                return $boundary['offset'];
            }
        }

        return null;
    }
}
