<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

use MjmlPHP\Component\ComponentRegistry;

/**
 * @internal
 */
final class EndingTagExtractor
{
    // Embedded HTML must be protected before XML parsing, with same-name nesting respected.
    public static function extract(string $mjml, ComponentRegistry $registry): string
    {
        $endingTags = [];
        foreach ($registry->getTagNames() as $tagName) {
            if ($registry->isEndingTag($tagName)) {
                $endingTags[$tagName] = true;
            }
        }

        if ($endingTags === []) {
            return $mjml;
        }

        $length = strlen($mjml);
        $out = '';
        $i = 0;

        while ($i < $length) {
            $lt = strpos($mjml, '<', $i);
            if ($lt === false) {
                $out .= substr($mjml, $i);
                break;
            }

            // Emit text up to the '<'
            $out .= substr($mjml, $i, $lt - $i);
            $i = $lt;

            // Skip XML comments verbatim
            if (substr_compare($mjml, '<!--', $i, 4) === 0) {
                $end = strpos($mjml, '-->', $i + 4);
                if ($end === false) {
                    $out .= substr($mjml, $i);
                    break;
                }
                $out .= substr($mjml, $i, $end - $i + 3);
                $i = $end + 3;
                continue;
            }

            // CDATA sections and processing instructions / doctypes pass through
            if (substr_compare($mjml, '<![CDATA[', $i, 9) === 0) {
                $end = strpos($mjml, ']]>', $i + 9);
                if ($end === false) {
                    $out .= substr($mjml, $i);
                    break;
                }
                $out .= substr($mjml, $i, $end - $i + 3);
                $i = $end + 3;
                continue;
            }

            // Try to parse an opening tag for an ending-tag component
            $match = self::matchOpeningTag($mjml, $i, $endingTags);
            if ($match === null) {
                // Not a recognized ending-tag open — emit the '<' and continue
                $out .= '<';
                $i++;
                continue;
            }

            [$tagName, $openTag, $isSelfClosing, $afterOpen] = $match;

            if ($isSelfClosing) {
                $out .= $openTag;
                $i = $afterOpen;
                continue;
            }

            // Scan forward, depth-aware, until the matching closing tag
            $contentStart = $afterOpen;
            $contentEnd = self::findMatchingClose($mjml, $contentStart, $tagName);

            if ($contentEnd === null) {
                // Unbalanced — emit the open and let the XML parser fail loudly
                $out .= $openTag;
                $i = $afterOpen;
                continue;
            }

            $content = substr($mjml, $contentStart, $contentEnd - $contentStart);
            $closeLen = strlen('</' . $tagName . '>');

            if (trim($content) === '') {
                $out .= $openTag . '</' . $tagName . '>';
            } else {
                $encoded = base64_encode($content);
                $openTagWithAttr = substr($openTag, 0, -1) . " __mjml_content__=\"{$encoded}\">";
                $out .= $openTagWithAttr . '</' . $tagName . '>';
            }

            $i = $contentEnd + $closeLen;
        }

        return $out;
    }

    /**
     * Try to parse an opening tag at $pos. Returns null if it's not an
     * opening tag for a registered ending-tag component.
     *
     * @param array<string, true> $endingTags
     * @return array{0: string, 1: string, 2: bool, 3: int}|null
     *         [tagName, fullOpenTag (incl. '>'), isSelfClosing, posAfterOpenTag]
     */
    private static function matchOpeningTag(string $mjml, int $pos, array $endingTags): ?array
    {
        if (!isset($mjml[$pos]) || $mjml[$pos] !== '<') {
            return null;
        }

        // Closing tag start (handled by caller)
        if (isset($mjml[$pos + 1]) && $mjml[$pos + 1] === '/') {
            return null;
        }

        // Extract the tag name
        $nameStart = $pos + 1;
        $nameEnd = $nameStart;
        $len = strlen($mjml);
        while ($nameEnd < $len) {
            $c = $mjml[$nameEnd];
            if ($c === '>' || $c === '/' || $c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                break;
            }
            $nameEnd++;
        }

        if ($nameEnd === $nameStart) {
            return null;
        }

        $tagName = substr($mjml, $nameStart, $nameEnd - $nameStart);
        if (!isset($endingTags[$tagName])) {
            return null;
        }

        // Walk through attributes to find the end of the opening tag.
        // Attribute values may contain '>' so we must respect quoted strings.
        $i = $nameEnd;
        $inQuote = null;
        while ($i < $len) {
            $c = $mjml[$i];

            if ($inQuote !== null) {
                if ($c === $inQuote) {
                    $inQuote = null;
                }
                $i++;
                continue;
            }

            if ($c === '"' || $c === '\'') {
                $inQuote = $c;
                $i++;
                continue;
            }

            if ($c === '>') {
                $isSelfClosing = $i > 0 && $mjml[$i - 1] === '/';
                $openTag = substr($mjml, $pos, $i - $pos + 1);
                return [$tagName, $openTag, $isSelfClosing, $i + 1];
            }

            $i++;
        }

        return null;
    }

    /**
     * Find the position of the matching '</tagName>' starting at $pos,
     * tracking nested opens of the same tag. Comments, CDATA, and quoted
     * attribute values are skipped so the depth counter is not fooled.
     */
    private static function findMatchingClose(string $mjml, int $pos, string $tagName): ?int
    {
        $depth = 1;
        $len = strlen($mjml);
        $openMarker = '<' . $tagName;
        $closeMarker = '</' . $tagName;
        $openMarkerLen = strlen($openMarker);
        $closeMarkerLen = strlen($closeMarker);

        while ($pos < $len) {
            $next = strpos($mjml, '<', $pos);
            if ($next === false) {
                return null;
            }

            // Comments
            if (substr_compare($mjml, '<!--', $next, 4) === 0) {
                $end = strpos($mjml, '-->', $next + 4);
                if ($end === false) {
                    return null;
                }
                $pos = $end + 3;
                continue;
            }

            // CDATA
            if (substr_compare($mjml, '<![CDATA[', $next, 9) === 0) {
                $end = strpos($mjml, ']]>', $next + 9);
                if ($end === false) {
                    return null;
                }
                $pos = $end + 3;
                continue;
            }

            // Closing tag for this name?
            if (substr_compare($mjml, $closeMarker, $next, $closeMarkerLen) === 0) {
                $after = $next + $closeMarkerLen;
                if ($after < $len) {
                    $c = $mjml[$after];
                    // Permit </tag> and </tag > but not </tagFoo>
                    if ($c === '>' || $c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                        // Find the closing '>'
                        $gt = strpos($mjml, '>', $after);
                        if ($gt === false) {
                            return null;
                        }
                        $depth--;
                        if ($depth === 0) {
                            return $next; // position of the '<' of the closing tag
                        }
                        $pos = $gt + 1;
                        continue;
                    }
                }
            }

            // Nested opening tag of the same name?
            if (substr_compare($mjml, $openMarker, $next, $openMarkerLen) === 0) {
                $after = $next + $openMarkerLen;
                if ($after < $len) {
                    $c = $mjml[$after];
                    if ($c === '>' || $c === '/' || $c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                        // Skip over this opening tag, accounting for quoted attrs
                        $tagEnd = self::skipToTagEnd($mjml, $after);
                        if ($tagEnd === null) {
                            return null;
                        }
                        // If self-closing, depth is unchanged
                        if ($mjml[$tagEnd - 1] !== '/') {
                            $depth++;
                        }
                        $pos = $tagEnd + 1;
                        continue;
                    }
                }
            }

            $pos = $next + 1;
        }

        return null;
    }

    /**
     * Given a position inside an opening tag (after the tag name), return the
     * index of the closing '>' respecting quoted attribute values.
     */
    private static function skipToTagEnd(string $mjml, int $pos): ?int
    {
        $len = strlen($mjml);
        $inQuote = null;

        while ($pos < $len) {
            $c = $mjml[$pos];

            if ($inQuote !== null) {
                if ($c === $inQuote) {
                    $inQuote = null;
                }
                $pos++;
                continue;
            }

            if ($c === '"' || $c === '\'') {
                $inQuote = $c;
                $pos++;
                continue;
            }

            if ($c === '>') {
                return $pos;
            }

            $pos++;
        }

        return null;
    }
}
