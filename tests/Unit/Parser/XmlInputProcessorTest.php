<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Parser;

use MjmlPHP\Parser\XmlInputProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XmlInputProcessorTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function inputs(): iterable
    {
        $sentinel = "\u{E000}";
        yield 'empty' => ['', ''];
        yield 'bare ampersands' => ['<x href="/p?a=1&b=2">a&b</x>', '<x href="/p?a=1&amp;b=2">a&amp;b</x>'];
        yield 'literal entity references' => ['<x>&amp; &quot; &#38; &#x26; &unknown;</x>', '<x>' . $sentinel . 'amp; ' . $sentinel . 'quot; ' . $sentinel . '#38; ' . $sentinel . '#x26; ' . $sentinel . 'unknown;</x>'];
        yield 'comments and CDATA are untouched' => ['<x><!-- & &amp; --><![CDATA[& &amp;]]> &amp;</x>', '<x><!-- & &amp; --><![CDATA[& &amp;]]> ' . $sentinel . 'amp;</x>'];
        yield 'incomplete references' => ['<x>&amp &; &x; &#xZZ;</x>', '<x>&amp;amp &amp;; &amp;x; &amp;#xZZ;</x>'];
        yield 'existing sentinel is kept during preparation' => ['<x>' . $sentinel . '</x>', '<x>' . $sentinel . '</x>'];
    }

    #[DataProvider('inputs')]
    public function testPreparationPreservesExistingEntityAndTriviaSemantics(string $input, string $expected): void
    {
        self::assertSame($expected, XmlInputProcessor::prepare($input));
    }

    public function testRestorationWalksNestedAttributesAndTextWithoutDecodingReferences(): void
    {
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML(XmlInputProcessor::prepare('<root href="a&b&amp;c"><child title="&quot;">&amp; &#38; &unknown;</child><!-- &amp; --><![CDATA[&amp;]]></root>')));
        XmlInputProcessor::restore($document);
        $root = $document->documentElement;
        self::assertNotNull($root);
        $child = $root->getElementsByTagName('child')->item(0);
        self::assertNotNull($child);

        self::assertSame('a&b&amp;c', $root->getAttribute('href'));
        self::assertSame('&quot;', $child->getAttribute('title'));
        self::assertSame('&amp; &#38; &unknown;', $child->textContent);
        self::assertSame(' &amp; ', $root->childNodes->item(1)?->nodeValue);
        self::assertSame('&amp;', $root->childNodes->item(2)?->nodeValue);
    }
}
