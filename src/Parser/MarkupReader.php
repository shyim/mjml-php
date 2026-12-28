<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

/**
 * Reads MJML as a series of tags, texts, and comments.
 *
 * Follows the rules of htmlparser2, which MJML uses: nothing is a syntax
 * error, tag names are case-insensitive, attribute values may be unquoted or
 * missing, and entities stay as written.
 *
 * @internal
 */
final class MarkupReader
{
    /** Elements whose content is text, even if it looks like tags. */
    private const RAW_TEXT_ELEMENTS = ['script', 'style', 'title', 'textarea', 'xmp'];

    private int $position = 0;

    private int $line = 1;

    private int $countedTo = 0;

    /** Name of the element whose raw text comes next. */
    private ?string $rawText = null;

    public function __construct(private readonly string $markup) {}

    /**
     * @return array{type: 'open', name: string, attributes: array<string, string>, selfClosing: bool, line: int}|array{type: 'close', name: string}|array{type: 'text'|'comment', text: string, line: int}|null
     */
    public function next(): ?array
    {
        $length = \strlen($this->markup);

        while ($this->position < $length) {
            $start = $this->position;

            if ($this->rawText !== null) {
                $text = $this->readRawText($this->rawText);
                $this->rawText = null;
                if ($text !== '') {
                    return ['type' => 'text', 'text' => $text, 'line' => $this->lineAt($start)];
                }
                continue;
            }

            if ($this->match('/\G<!--((?:[^-]++|-(?!->))*+)-->/', $match)) {
                return ['type' => 'comment', 'text' => $match[1], 'line' => $this->lineAt($start)];
            }

            if ($this->match('/\G<!\[CDATA\[((?:[^\]]++|\](?!\]>))*+)\]\]>/', $match)) {
                return ['type' => 'text', 'text' => $match[1], 'line' => $this->lineAt($start)];
            }

            // Doctypes, processing instructions, and end tags without a valid name have no meaning.
            if ($this->match('~\G<(?:[!?]|/(?!\s*[a-z]))[^>]*>~i', $match)) {
                continue;
            }

            if ($this->match('~\G</\s*([a-z][^\s>]*)[^>]*>~i', $match)) {
                return ['type' => 'close', 'name' => strtolower($match[1])];
            }

            if ($this->match('~\G<([a-z][^\s/>]*)~i', $match)) {
                $attributes = $this->readAttributes($selfClosing);
                if ($attributes === null) {
                    // The tag never ends, so there is nothing left to read.
                    $this->position = $length;
                    return null;
                }

                $name = strtolower($match[1]);
                if (!$selfClosing && \in_array($name, self::RAW_TEXT_ELEMENTS, true)) {
                    $this->rawText = $name;
                }

                return ['type' => 'open', 'name' => $name, 'attributes' => $attributes, 'selfClosing' => $selfClosing, 'line' => $this->lineAt($start)];
            }

            $this->position = strpos($this->markup, '<', $start + 1) ?: $length;

            return ['type' => 'text', 'text' => substr($this->markup, $start, $this->position - $start), 'line' => $this->lineAt($start)];
        }

        return null;
    }

    /**
     * Skip the content of an element that holds HTML, and return it as written.
     *
     * The element ends at its own end tag, or before the end tag of an element
     * around it if its own is missing. MJML drops the content in that case.
     *
     * @param list<string> $parents Names of the elements around it
     */
    public function readContent(string $name, array $parents): string
    {
        $start = $this->position;
        $names = implode('|', array_map(static fn(string $parent): string => preg_quote($parent, '~'), [$name, ...array_unique($parents)]));
        $pattern = '~<!--(?:[^-]++|-(?!->))*+-->|<!\[CDATA\[(?:[^\]]++|\](?!\]>))*+\]\]>|<\?(?:php\b|=)(?:[^?]++|\?(?!>))*+\?>'
            . "|</(?<close>{$names})(?=[\\s>])[^>]*+>"
            . "|<(?<open>{$names})(?=[\\s/>])(?:\"[^\"]*+\"|'[^']*+'|[^>\"']++)*+>~i";

        $this->rawText = null;
        /** @var array<string, int> $depths Open elements inside the content, by name */
        $depths = [];
        while (($found = preg_match($pattern, $this->markup, $match, \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL, $this->position)) === 1) {
            [$source, $offset] = $match[0];
            $source = (string) $source;

            if (isset($match['close'][0])) {
                $closed = strtolower($match['close'][0]);
                $depths[$closed] = ($depths[$closed] ?? 0) - 1;
                if ($depths[$closed] < 0) {
                    $isOwnEnd = $closed === $name;
                    $this->position = $isOwnEnd ? $offset + \strlen($source) : $offset;

                    return $isOwnEnd ? substr($this->markup, $start, $offset - $start) : '';
                }
            } elseif (isset($match['open'][0]) && !str_ends_with($source, '/>')) {
                $opened = strtolower($match['open'][0]);
                $depths[$opened] = ($depths[$opened] ?? 0) + 1;
            }

            $this->position = $offset + \strlen($source);
        }

        $this->assertMatched($found);
        $this->position = \strlen($this->markup);

        return '';
    }

    /**
     * @param-out bool $selfClosing
     * @return array<string, string>|null Null if the tag does not end
     */
    private function readAttributes(?bool &$selfClosing): ?array
    {
        $attributes = [];
        $selfClosing = false;

        while (true) {
            $this->match('~\G(?:\s+|/(?!\s*>))+~', $match);

            if ($this->match('~\G(/?)\s*>~', $match)) {
                $selfClosing = $match[1] === '/';
                return $attributes;
            }

            if (!$this->match('~\G([^\s/>][^\s/>=]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|(?!["\'])[^\s>]*|(?<unclosed>["\'])))?~', $match) || isset($match['unclosed'])) {
                return null;
            }

            $value = $match[2] ?? '';
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $value = substr($value, 1, -1);
            }
            // The first of several attributes with the same name counts.
            $attributes[$match[1]] ??= $value;
        }
    }

    private function readRawText(string $name): string
    {
        $start = $this->position;
        $end = preg_match('~</' . $name . '(?=[\s>])~i', $this->markup, $match, \PREG_OFFSET_CAPTURE, $start) === 1
            ? $match[0][1]
            : \strlen($this->markup);
        $this->position = $end;

        return substr($this->markup, $start, $end - $start);
    }

    /**
     * Match at the current position, and move past the match.
     *
     * @param array<int|string, string>|null $match
     * @param-out array<int|string, string> $match
     */
    private function match(string $pattern, ?array &$match): bool
    {
        $found = preg_match($pattern, $this->markup, $match, 0, $this->position);
        $this->assertMatched($found);
        if ($found !== 1) {
            return false;
        }
        $this->position += \strlen($match[0]);

        return true;
    }

    /**
     * Running into a PCRE limit must not look like the end of the markup, which would drop content.
     *
     * @phpstan-assert int $found
     */
    private function assertMatched(int|false $found): void
    {
        if ($found === false) {
            throw new ParseException('Cannot read the MJML markup: ' . preg_last_error_msg() . '.');
        }
    }

    private function lineAt(int $offset): int
    {
        $this->line += substr_count($this->markup, "\n", $this->countedTo, $offset - $this->countedTo);
        $this->countedTo = $offset;

        return $this->line;
    }
}
