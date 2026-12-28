<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Snapshot;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Snapshot tests that compare PHP rendering output against the original JS MJML CLI output.
 *
 * Reference HTML files are generated with: npx mjml <fixture>.mjml -o <fixture>.html
 * using mjml-core 5.4.1 / mjml-cli 5.4.1
 *
 * To regenerate reference files:
 *   for f in tests/Snapshot/Fixtures/*.mjml; do npx mjml@5.4.1 "$f" --no-minify -o "${f%.mjml}.html"; done
 *
 * Carousel ids are random. The fixtures use zeros instead: see the "Snapshot Drift" job for how.
 *
 * Both documents are parsed into a DOM and compared structurally. Only
 * known cosmetic differences from the JS CLI's beautification pass are
 * normalised away (whitespace inside tags/conditional comments, formatting
 * inside <style> blocks, and empty attributes that JS emits as style="").
 * Attribute order, inline style declaration order, text content, and element
 * structure are compared strictly.
 */
final class SnapshotTest extends TestCase
{
    private const FIXTURES_DIR = __DIR__ . '/Fixtures';

    #[DataProvider('fixtureProvider')]
    public function testSnapshotMatchesJsOutput(string $name, string $mjmlFile, string $htmlFile): void
    {
        $mjml = file_get_contents($mjmlFile);
        self::assertNotFalse($mjml, "Could not read MJML fixture: {$mjmlFile}");

        $expectedHtml = file_get_contents($htmlFile);
        self::assertNotFalse($expectedHtml, "Could not read reference HTML: {$htmlFile}. Run: npx mjml {$mjmlFile} -o {$htmlFile}");

        $result = Mjml::render($mjml, new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
        ));

        $expected = self::canonicalize($expectedHtml);
        $actual = self::canonicalize(self::fixCarouselIds($result->html));

        self::assertSame(
            $expected,
            $actual,
            sprintf(
                "Snapshot mismatch for '%s'.\n\nTo debug, compare:\n  - Expected (JS): %s\n  - Actual (PHP):  run Mjml::render() on %s\n",
                $name,
                $htmlFile,
                $mjmlFile,
            ),
        );
    }

    #[DataProvider('fixtureProvider')]
    public function testMinifiedSnapshotMatchesJsOutput(string $name, string $mjmlFile, string $htmlFile): void
    {
        $mjml = file_get_contents($mjmlFile);
        self::assertNotFalse($mjml, "Could not read MJML fixture: {$mjmlFile}");

        $minifiedFile = preg_replace('/\.html$/', '.min.html', $htmlFile) ?? $htmlFile;
        self::assertFileExists($minifiedFile, "Missing minified reference: {$minifiedFile}. Regenerate snapshot references.");

        $expectedHtml = file_get_contents($minifiedFile);
        self::assertNotFalse($expectedHtml, "Could not read minified reference HTML: {$minifiedFile}");

        $result = Mjml::render($mjml, new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            minify: true,
        ));

        self::assertSame(
            $expectedHtml,
            self::fixCarouselIds($result->html, minified: true),
            sprintf(
                "Minified snapshot mismatch for '%s'.\n\nRegenerate with mjml@5.4.1 (minify=true, beautify=false) from %s\n",
                $name,
                $mjmlFile,
            ),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function fixtureProvider(): iterable
    {
        $dir = self::FIXTURES_DIR;
        $files = glob("{$dir}/*.mjml");
        if ($files === false) {
            return;
        }

        foreach ($files as $mjmlFile) {
            $name = basename($mjmlFile, '.mjml');
            $htmlFile = "{$dir}/{$name}.html";

            if (!file_exists($htmlFile)) {
                continue;
            }

            yield $name => [$name, $mjmlFile, $htmlFile];
        }
    }

    /** mj-carousel gets a random id on every render; the fixtures use zeros instead. */
    private static function fixCarouselIds(string $html, bool $minified = false): string
    {
        $html = preg_replace('/mj-carousel-(radio-)?[0-9a-f]{16}/', 'mj-carousel-${1}0000000000000000', $html) ?? $html;

        // Minifying sorts class names, so their order depends on the id
        return preg_replace_callback('/class="([^"]*mj-carousel-0{16}[^"]*)"/', static function (array $matches) use ($minified): string {
            $classes = explode(' ', $matches[1]);
            if ($minified) {
                sort($classes, SORT_STRING);
            }

            return 'class="' . implode(' ', $classes) . '"';
        }, $html) ?? $html;
    }

    private static function canonicalize(string $html): string
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="utf-8" ?>' . $html,
            LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::assertNotFalse($loaded, 'Could not parse HTML for structural comparison.');

        return self::canonicalizeNode($document);
    }

    private static function canonicalizeNode(\DOMNode $node): string
    {
        if ($node instanceof \DOMDocument) {
            return self::canonicalizeChildren($node);
        }

        if ($node instanceof \DOMElement) {
            $tag = strtolower($node->nodeName);
            $attributes = [];

            foreach ($node->attributes as $attribute) {
                $value = $attribute->nodeValue ?? '';
                // The JS CLI emits empty style="" in a few places where PHP omits the attribute.
                if ($value === '') {
                    continue;
                }

                if (strtolower($attribute->nodeName) === 'style') {
                    $value = CssMinifier::minifyStyleAttribute($value, self::syntaxes());
                }

                $attributes[] = strtolower($attribute->nodeName) . '=' . json_encode($value);
            }

            $attributeString = $attributes === [] ? '' : ' ' . implode(' ', $attributes);

            if ($tag === 'style' || $tag === 'script') {
                $content = CssMinifier::minify($node->textContent, self::syntaxes());
                // PHP emits selectors without spaces around combinators while JS keeps them.
                $content = preg_replace('/\s*([>~,])\s*/', '$1', $content) ?? $content;
                $content = preg_replace('/\s*\+\s*(?=[a-z*.#\[])/', '+', $content) ?? $content;

                return "<{$tag}{$attributeString}>{$content}</{$tag}>";
            }

            if ($tag === 'pre' || $tag === 'textarea') {
                return "<{$tag}{$attributeString}>" . json_encode($node->textContent) . "</{$tag}>";
            }

            return "<{$tag}{$attributeString}>" . self::canonicalizeChildren($node) . "</{$tag}>";
        }

        if ($node instanceof \DOMText) {
            $text = preg_replace('/[ \t\r\n\f]+/', ' ', $node->nodeValue ?? '') ?? '';
            if (trim($text) === '') {
                return '';
            }

            return 'T(' . $text . ')';
        }

        if ($node instanceof \DOMComment) {
            $comment = $node->nodeValue ?? '';
            // JS templates emit empty class=""/style="" attributes that PHP omits.
            $comment = preg_replace('/\s+[a-zA-Z_:][a-zA-Z0-9_.:-]*=""/', '', $comment) ?? $comment;
            // Imaginary tags inside Outlook conditional comments differ only in spacing.
            $comment = preg_replace('/\s+>/', '>', $comment) ?? $comment;
            $comment = preg_replace('/>\s+</', '><', $comment) ?? $comment;
            $comment = preg_replace('/\s+/', ' ', $comment) ?? $comment;

            return 'C(' . trim($comment) . ')';
        }

        if ($node instanceof \DOMDocumentType) {
            return 'D(' . $node->name . ')';
        }

        return '';
    }

    private static function canonicalizeChildren(\DOMNode $node): string
    {
        $result = '';

        foreach ($node->childNodes as $child) {
            $result .= self::canonicalizeNode($child);
        }

        return $result;
    }

    /**
     * @return list<array{prefix: string, suffix: string}>
     */
    private static function syntaxes(): array
    {
        return TemplateSyntax::resolve(null);
    }
}
