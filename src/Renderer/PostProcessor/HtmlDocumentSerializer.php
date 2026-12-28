<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * Serializes a DOMDocument without percent-encoding URL attributes.
 *
 * libxml URI-escapes href, src, action, and a[name] when writing HTML, which
 * turns `{{ url }}` into `%7B%7B%20url%20%7D%7D`. MJML leaves these untouched.
 *
 * @internal
 */
final class HtmlDocumentSerializer
{
    /**
     * Replaces URL attribute values in the document with tokens, so the
     * document must not be read again after this call.
     */
    public static function serialize(\DOMDocument $document, ?\DOMNode $node = null): string|false
    {
        /** @var list<string> $values */
        $values = [];
        $attributes = (new \DOMXPath($document))->query('//@href | //@src | //@action | //a/@name');

        foreach ($attributes !== false ? $attributes : [] as $attribute) {
            if (!$attribute instanceof \DOMAttr || $attribute->value === '' || $attribute->ownerElement === null) {
                continue;
            }

            $values[] = $attribute->value;
            $attribute->ownerElement->setAttribute($attribute->name, 'MJMLPHP_URL_' . (\count($values) - 1));
        }

        $html = $document->saveHTML($node);
        if ($html === false || $values === []) {
            return $html;
        }

        return preg_replace_callback(
            '/"MJMLPHP_URL_(\d+)"/',
            static fn(array $match): string => isset($values[(int) $match[1]]) ? self::quote($values[(int) $match[1]]) : $match[0],
            $html,
        ) ?? false;
    }

    /**
     * `<` and `>` stay literal: they are valid inside a quoted value, and
     * template expressions such as `{{ $user->url }}` need them.
     */
    private static function quote(string $value): string
    {
        $value = str_replace(['&', "\u{A0}"], ['&amp;', '&nbsp;'], $value);

        if (str_contains($value, '"') && !str_contains($value, "'")) {
            return "'" . $value . "'";
        }

        return '"' . str_replace('"', '&quot;', $value) . '"';
    }
}
