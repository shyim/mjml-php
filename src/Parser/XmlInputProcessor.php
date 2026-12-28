<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

/**
 * @internal
 */
final class XmlInputProcessor
{
    /** Placeholder used to keep entity references literal across DOMDocument::loadXML. */
    private const ENTITY_SENTINEL = "\u{E000}";

    public static function prepare(string $mjml): string
    {
        return self::escapeBareAmpersands(self::protectEntities($mjml));
    }

    /**
     * Keep entity references in attributes/text literal (matching the JS
     * parser), so "&amp;" stays "&amp;" while a bare "&" stays "&".
     */
    private static function protectEntities(string $mjml): string
    {
        $parts = preg_split(
            '/(<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>)/',
            $mjml,
            -1,
            \PREG_SPLIT_DELIM_CAPTURE,
        );

        if ($parts === false) {
            return $mjml;
        }

        $out = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $part = preg_replace(
                    '/&(?=(?:[A-Za-z][A-Za-z0-9]+|#[0-9]+|#x[0-9A-Fa-f]+);)/',
                    self::ENTITY_SENTINEL,
                    $part,
                ) ?? $part;
            }
            $out .= $part;
        }

        return $out;
    }

    public static function restore(\DOMDocument $doc): void
    {
        $walk = static function (\DOMNode $node) use (&$walk): void {
            if ($node instanceof \DOMElement) {
                foreach ($node->attributes ?? [] as $attr) {
                    /** @var \DOMAttr $attr */
                    if (str_contains($attr->value, self::ENTITY_SENTINEL)) {
                        $node->setAttribute($attr->name, str_replace(self::ENTITY_SENTINEL, '&', $attr->value));
                    }
                }
            } elseif ($node instanceof \DOMText) {
                if (str_contains($node->nodeValue ?? '', self::ENTITY_SENTINEL)) {
                    $node->nodeValue = str_replace(self::ENTITY_SENTINEL, '&', $node->nodeValue ?? '');
                }
            }

            foreach ($node->childNodes as $child) {
                $walk($child);
            }
        };

        $walk($doc);
    }

    /**
     * MJML is not strict XML: query strings use a raw "&". libxml treats that as
     * an entity reference and, on failure, drops the whole document. Named,
     * decimal and hexadecimal entities are left untouched. Comments and CDATA
     * may contain a literal "&", so they are skipped.
     */
    private static function escapeBareAmpersands(string $mjml): string
    {
        $parts = preg_split(
            '/(<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>)/',
            $mjml,
            -1,
            \PREG_SPLIT_DELIM_CAPTURE,
        );

        if ($parts === false) {
            return self::replaceBareAmpersands($mjml);
        }

        $escaped = '';
        foreach ($parts as $index => $part) {
            $escaped .= $index % 2 === 0 ? self::replaceBareAmpersands($part) : $part;
        }

        return $escaped;
    }

    private static function replaceBareAmpersands(string $value): string
    {
        return preg_replace(
            '/&(?!(?:[A-Za-z][A-Za-z0-9]+|#[0-9]+|#x[0-9A-Fa-f]+);)/',
            '&amp;',
            $value,
        ) ?? $value;
    }
}
