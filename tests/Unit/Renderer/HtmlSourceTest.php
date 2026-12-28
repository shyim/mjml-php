<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\HtmlSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlSourceTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function untouchedMarkup(): iterable
    {
        yield 'entities and whitespace' => ["<!doctype html>\n<html><body><p>a&nbsp;&copy;  b</p><p>c</p>\n\n</body></html>"];
        yield 'unquoted and duplicate attributes' => ['<html><body><p ID=x id="y" hidden>a</p></body></html>'];
        yield 'template code' => ['<html><body><p title="{{ a && b }}"><?= $a->b ?> {% if a < b %}x{% endif %}</p></body></html>'];
        yield 'unclosed tags' => ['<html><body><p>a<p>b<table><tr><td>c</body></html>'];
        yield 'code before the doctype' => ['<?php $a = "<p>"; ?><!doctype html><html><body><p>a</p></body></html>'];
        yield 'conditional comments' => ['<html><body><!--[if mso]><table><tr><td><![endif]--><p>a</p></body></html>'];
    }

    #[DataProvider('untouchedMarkup')]
    public function testMarkupStaysAsWrittenExceptForChanges(string $html): void
    {
        $source = new HtmlSource($html);
        self::assertSame($html, $source->toHtml());

        $paragraph = $source->document()->getElementsByTagName('p')->item(0);
        self::assertInstanceOf(\DOMElement::class, $paragraph);
        $source->setAttribute($paragraph, 'data-new', 'a && "b"');

        self::assertSame(1, substr_count($source->toHtml(), 'data-new='));
        self::assertStringContainsString('data-new="a && &quot;b&quot;"', $source->toHtml());
        self::assertSame($html, str_replace(' data-new="a && &quot;b&quot;"', '', $source->toHtml()));
    }

    public function testReplacesExistingAttributes(): void
    {
        $source = new HtmlSource('<html><body><p class="a" Title=\'b\'>x</p></body></html>');
        $paragraph = $source->document()->getElementsByTagName('p')->item(0);
        self::assertInstanceOf(\DOMElement::class, $paragraph);

        self::assertSame('b', $source->attribute($paragraph, 'title'));
        $source->setAttribute($paragraph, 'title', 'c');

        self::assertSame('c', $source->attribute($paragraph, 'title'));
        self::assertStringNotContainsString("'b'", $source->toHtml());
    }
}
