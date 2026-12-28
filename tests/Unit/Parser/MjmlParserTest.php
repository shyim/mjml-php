<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Parser\IncludeResolver;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Parser\Node;
use MjmlPHP\Parser\ParseException;
use MjmlPHP\Validation\ValidationLevel;

final class MjmlParserTest extends TestCase
{
    private MjmlParser $parser;

    protected function setUp(): void
    {
        $this->parser = new MjmlParser(ComponentRegistry::withDefaults());
    }

    public function testSpecialCharacters(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section background-color="#CCCCCC" full-width="full-width">
              <mj-button href="https://mjml.io?encodedUrl=https%3A%2F%2Fmjml.io&amp;coin=coi">
                Blu &amp; end
                &amp;
                lorem
              </mj-button>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);

        self::assertSame('mjml', $node->tagName);
        self::assertCount(1, $node->children);

        $body = $node->children[0];
        self::assertSame('mj-body', $body->tagName);
        self::assertCount(1, $body->children);

        $section = $body->children[0];
        self::assertSame('mj-section', $section->tagName);
        self::assertSame('#CCCCCC', $section->attributes['background-color']);
        self::assertSame('full-width', $section->attributes['full-width']);
        self::assertCount(1, $section->children);

        $button = $section->children[0];
        self::assertSame('mj-button', $button->tagName);
        // Existing entity references are preserved literally, like the JS parser
        self::assertSame('https://mjml.io?encodedUrl=https%3A%2F%2Fmjml.io&amp;coin=coi', $button->attributes['href']);
        // Content is extracted before XML parsing, so &amp; is preserved as-is
        self::assertStringContainsString('Blu &amp; end', $button->content);
        self::assertStringContainsString('&amp;', $button->content);
        self::assertStringContainsString('lorem', $button->content);
    }

    public function testEncodedUrlInContent(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-button href="test">https%3A%2F%2Fmjml.io</mj-button>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];
        $button = $column->children[0];

        self::assertSame('mj-button', $button->tagName);
        self::assertSame('https%3A%2F%2Fmjml.io', trim($button->content));
    }

    public function testSimilarTags(): void
    {
        // mj-text-test-wrapper is not a registered component, so it will be parsed
        // as a regular element with mj-text children
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>MJML</mj-text>
                <mj-text attr="val">FTW</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];

        self::assertCount(2, $column->children);

        $text1 = $column->children[0];
        self::assertSame('mj-text', $text1->tagName);
        self::assertSame('MJML', trim($text1->content));

        $text2 = $column->children[1];
        self::assertSame('mj-text', $text2->tagName);
        self::assertSame('val', $text2->attributes['attr']);
        self::assertSame('FTW', trim($text2->content));
    }

    public function testSimilarTagsReversedOrder(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text attr="val">FTW</mj-text>
                <mj-text>MJML</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];

        self::assertCount(2, $column->children);

        $text1 = $column->children[0];
        self::assertSame('mj-text', $text1->tagName);
        self::assertSame('val', $text1->attributes['attr']);
        self::assertSame('FTW', trim($text1->content));

        $text2 = $column->children[1];
        self::assertSame('mj-text', $text2->tagName);
        self::assertSame('MJML', trim($text2->content));
    }

    public function testSelfClosingTagsInAttributes(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-text color="blue" />
              <mj-text font-size="40px" />
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>
                  Hello !
                </mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);

        self::assertSame('mjml', $node->tagName);
        self::assertCount(2, $node->children);

        // mj-head
        $head = $node->children[0];
        self::assertSame('mj-head', $head->tagName);
        self::assertCount(1, $head->children);

        // mj-attributes with two self-closing mj-text children
        $attributes = $head->children[0];
        self::assertSame('mj-attributes', $attributes->tagName);
        self::assertCount(2, $attributes->children);

        $attrText1 = $attributes->children[0];
        self::assertSame('mj-text', $attrText1->tagName);
        self::assertSame('blue', $attrText1->attributes['color']);

        $attrText2 = $attributes->children[1];
        self::assertSame('mj-text', $attrText2->tagName);
        self::assertSame('40px', $attrText2->attributes['font-size']);

        // mj-body
        $body = $node->children[1];
        self::assertSame('mj-body', $body->tagName);

        $section = $body->children[0];
        $column = $section->children[0];
        $text = $column->children[0];
        self::assertSame('mj-text', $text->tagName);
        self::assertSame('Hello !', trim($text->content));
    }

    public function testMultilineAttributes(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text
                    padding-left="16px"

                    padding-right="16px">
                    <a href="https://www.test.com" style="color: #60788c">View blog ]]post</a>
                </mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];
        $text = $column->children[0];

        self::assertSame('mj-text', $text->tagName);
        self::assertSame('16px', $text->attributes['padding-left']);
        self::assertSame('16px', $text->attributes['padding-right']);
        self::assertStringContainsString('<a href="https://www.test.com" style="color: #60788c">View blog ]]post</a>', $text->content);
    }

    public function testSelfClosingEndingTags(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-title></mj-title>
            <mj-attributes>
              <mj-text font-size="27px" />
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column width="65%">
                <mj-text mj-class="small" align="left" font-family="Helvetica" color="#000000" padding-top="20px">
                  coin
                  <a href="https://test" style="text-decoration:underline;color:#336666;font-weight:bold" class="mobile-small-letters">Majors and Minors</a>
                  bla
                  <a href="https://test" style="text-decoration:underline;color:#336666;font-weight:bold" class="mobile-small-letters">Majors and Minors</a>
                  <mj-raw>
                    coin
                  </mj-raw>
                </mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);

        self::assertSame('mjml', $node->tagName);
        self::assertCount(2, $node->children);

        // mj-head
        $head = $node->children[0];
        self::assertSame('mj-head', $head->tagName);
        self::assertCount(2, $head->children);

        $title = $head->children[0];
        self::assertSame('mj-title', $title->tagName);

        $attrs = $head->children[1];
        self::assertSame('mj-attributes', $attrs->tagName);
        self::assertCount(1, $attrs->children);
        self::assertSame('mj-text', $attrs->children[0]->tagName);
        self::assertSame('27px', $attrs->children[0]->attributes['font-size']);

        // mj-body
        $body = $node->children[1];
        $section = $body->children[0];
        $column = $section->children[0];

        self::assertSame('65%', $column->attributes['width']);
        self::assertCount(1, $column->children);

        $text = $column->children[0];
        self::assertSame('mj-text', $text->tagName);
        self::assertSame('small', $text->attributes['mj-class']);
        self::assertSame('left', $text->attributes['align']);
        self::assertSame('Helvetica', $text->attributes['font-family']);
        self::assertSame('#000000', $text->attributes['color']);
        self::assertSame('20px', $text->attributes['padding-top']);

        // Content should contain all the inner HTML including links and mj-raw
        self::assertStringContainsString('coin', $text->content);
        self::assertStringContainsString('Majors and Minors', $text->content);
        self::assertStringContainsString('bla', $text->content);
        self::assertStringContainsString('<mj-raw>', $text->content);
    }

    public function testInclude(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            ignoreIncludes: false,
            filePath: $fixtureDir,
        );
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-include path="incl.mjml" />
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

        self::assertSame('mjml', $node->tagName);

        $body = $node->children[0];
        self::assertSame('mj-body', $body->tagName);

        $section = $body->children[0];
        self::assertSame('mj-section', $section->tagName);
        self::assertCount(1, $section->children);

        // The included file contains mj-column with two mj-text children
        $column = $section->children[0];
        self::assertSame('mj-column', $column->tagName);
        self::assertCount(2, $column->children);

        $text1 = $column->children[0];
        self::assertSame('mj-text', $text1->tagName);
        self::assertSame('22px', $text1->attributes['font-size']);
        self::assertStringContainsString('COIN', $text1->content);
        self::assertStringContainsString('<a src="test">aze</a>', $text1->content);

        $text2 = $column->children[1];
        self::assertSame('mj-text', $text2->tagName);
        self::assertSame('22px', $text2->attributes['font-size']);
        self::assertStringContainsString('COIN2', $text2->content);
        self::assertStringContainsString('<a src="test">aze2</a>', $text2->content);
    }

    public function testSingleOpeningTagInEndingTagSingleLine(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw test="test"><?php endif ?></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];

        self::assertCount(1, $column->children);

        $raw = $column->children[0];
        self::assertSame('mj-raw', $raw->tagName);
        self::assertSame('test', $raw->attributes['test']);
        self::assertSame('<?php endif ?>', trim($raw->content));
    }

    public function testIncludeIgnoredByDefault(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        // Default options have ignoreIncludes: true
        $parser = new MjmlParser(ComponentRegistry::withDefaults());

        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-include path="incl.mjml" />
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

        $body = $node->children[0];
        $section = $body->children[0];
        // Include was ignored — section should have no children
        self::assertCount(0, $section->children);
    }

    public function testIncludeDeniedPathTraversal(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            ignoreIncludes: false,
            filePath: $fixtureDir,
        );
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-include path="../outside.mjml" />
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

        $body = $node->children[0];
        $section = $body->children[0];
        // Path traversal should produce a denial comment
        self::assertCount(1, $section->children);
        self::assertSame('mj-raw', $section->children[0]->tagName);
        self::assertStringContainsString('mj-include denied', $section->children[0]->content);
    }

    public function testIncludeDeniedAbsolutePath(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            ignoreIncludes: false,
            filePath: $fixtureDir,
        );
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-include path="/etc/passwd" />
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

        $body = $node->children[0];
        $section = $body->children[0];
        self::assertCount(1, $section->children);
        self::assertSame('mj-raw', $section->children[0]->tagName);
        self::assertStringContainsString('mj-include denied', $section->children[0]->content);
    }

    public function testIncludeCssType(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        // Create a temp CSS file
        $cssFile = $fixtureDir . '/test-include.css';
        file_put_contents($cssFile, '.test { color: red; }');

        try {
            $options = new MjmlOptions(
                validationLevel: ValidationLevel::Skip,
                ignoreIncludes: false,
                filePath: $fixtureDir,
            );
            $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

            $mjml = <<<MJML
            <mjml>
              <mj-body>
                <mj-section>
                  <mj-include path="test-include.css" type="css" />
                </mj-section>
              </mj-body>
            </mjml>
            MJML;

            $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

            // CSS include should create mj-head with mj-style child
            $head = $node->findFirstByTag('mj-head');
            self::assertNotNull($head);
            self::assertCount(1, $head->children);
            self::assertSame('mj-style', $head->children[0]->tagName);
            self::assertStringContainsString('.test { color: red; }', $head->children[0]->content);
        } finally {
            @unlink($cssFile);
        }
    }

    public function testIncludeHtmlType(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        // Create a temp HTML file
        $htmlFile = $fixtureDir . '/test-include.html';
        file_put_contents($htmlFile, '<div>Custom HTML</div>');

        try {
            $options = new MjmlOptions(
                validationLevel: ValidationLevel::Skip,
                ignoreIncludes: false,
                filePath: $fixtureDir,
            );
            $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

            $mjml = <<<MJML
            <mjml>
              <mj-body>
                <mj-section>
                  <mj-include path="test-include.html" type="html" />
                </mj-section>
              </mj-body>
            </mjml>
            MJML;

            $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

            $body = $node->children[0];
            $section = $body->children[0];
            // HTML include should become mj-raw
            self::assertCount(1, $section->children);
            self::assertSame('mj-raw', $section->children[0]->tagName);
            self::assertStringContainsString('<div>Custom HTML</div>', $section->children[0]->content);
        } finally {
            @unlink($htmlFile);
        }
    }

    public function testIncludeDeniedNullByte(): void
    {
        $fixtureDir = __DIR__ . '/Fixtures';
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            ignoreIncludes: false,
            filePath: $fixtureDir,
        );
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), $options);

        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-include path="incl.mjml%00" />
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml, $fixtureDir . '/test.mjml');

        $body = $node->children[0];
        $section = $body->children[0];
        self::assertCount(1, $section->children);
        self::assertSame('mj-raw', $section->children[0]->tagName);
        self::assertStringContainsString('mj-include denied', $section->children[0]->content);
    }

    public function testIncludeWithIncludePath(): void
    {
        $rootDir = sys_get_temp_dir() . '/mjml-include-root-' . bin2hex(random_bytes(4));
        $extraDir = sys_get_temp_dir() . '/mjml-include-extra-' . bin2hex(random_bytes(4));
        mkdir($rootDir);
        mkdir($extraDir);
        file_put_contents($extraDir . '/extra.mjml', '<mj-text>From extra dir</mj-text>');

        try {
            $relativePath = $this->relativePath($rootDir, $extraDir . '/extra.mjml');

            $deniedOptions = new MjmlOptions(
                validationLevel: ValidationLevel::Skip,
                ignoreIncludes: false,
                filePath: $rootDir,
            );
            $deniedParser = new MjmlParser(ComponentRegistry::withDefaults(), $deniedOptions);

            $mjml = <<<MJML
            <mjml>
              <mj-body>
                <mj-section>
                  <mj-include path="{$relativePath}" />
                </mj-section>
              </mj-body>
            </mjml>
            MJML;

            $deniedNode = $deniedParser->parse($mjml, $rootDir . '/template.mjml');
            $deniedSection = $deniedNode->children[0]->children[0];
            self::assertSame('mj-raw', $deniedSection->children[0]->tagName);
            self::assertStringContainsString('mj-include denied', $deniedSection->children[0]->content);

            $allowedOptions = new MjmlOptions(
                validationLevel: ValidationLevel::Skip,
                ignoreIncludes: false,
                filePath: $rootDir,
                includePath: [$extraDir],
            );
            $allowedParser = new MjmlParser(ComponentRegistry::withDefaults(), $allowedOptions);

            $allowedNode = $allowedParser->parse($mjml, $rootDir . '/template.mjml');
            $allowedSection = $allowedNode->children[0]->children[0];
            self::assertCount(1, $allowedSection->children);
            self::assertSame('mj-text', $allowedSection->children[0]->tagName);
            self::assertSame('From extra dir', trim($allowedSection->children[0]->content));
        } finally {
            @unlink($extraDir . '/extra.mjml');
            @rmdir($extraDir);
            @rmdir($rootDir);
        }
    }

    public function testCommentsAreKeptByDefault(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <!-- root comment -->
            <mj-section />
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];

        self::assertSame('mj-raw', $body->children[0]->tagName);
        self::assertSame('<!-- root comment -->', $body->children[0]->content);
    }

    public function testCommentsCanBeRemoved(): void
    {
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            keepComments: false,
        ));

        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <!-- root comment -->
            <mj-section />
          </mj-body>
        </mjml>
        MJML;

        $node = $parser->parse($mjml);
        $body = $node->children[0];

        self::assertCount(1, $body->children);
        self::assertSame('mj-section', $body->children[0]->tagName);
    }

    private function relativePath(string $from, string $to): string
    {
        $from = explode(DIRECTORY_SEPARATOR, trim(realpath($from) ?: $from, DIRECTORY_SEPARATOR));
        $to = explode(DIRECTORY_SEPARATOR, trim(realpath($to) ?: $to, DIRECTORY_SEPARATOR));

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return str_repeat('..' . DIRECTORY_SEPARATOR, count($from)) . implode(DIRECTORY_SEPARATOR, $to);
    }

    public function testNestedSameNameEndingTagsAreNotMisPaired(): void
    {
        // mj-text inside another mj-text used to confuse the regex extractor
        // by stopping at the first </mj-text>.
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Outer <span>before</span><mj-text>NestedInner</mj-text> tail</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $body = $node->children[0];
        $section = $body->children[0];
        $column = $section->children[0];

        self::assertCount(1, $column->children);

        $text = $column->children[0];
        self::assertSame('mj-text', $text->tagName);
        // The outer tag must capture the full inner content including the nested mj-text
        self::assertStringContainsString('Outer', $text->content);
        self::assertStringContainsString('NestedInner', $text->content);
        self::assertStringContainsString('tail', $text->content);
    }

    public function testGreaterThanInsideAttributeValueIsRespected(): void
    {
        // The opening-tag scanner must respect quoted attribute values
        // when locating the end of <mj-text ...>.
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Hello <a title="if x > 0">link</a> world</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $text = $node->children[0]->children[0]->children[0]->children[0];

        self::assertSame('mj-text', $text->tagName);
        self::assertStringContainsString('link', $text->content);
        self::assertStringContainsString('Hello', $text->content);
    }

    public function testOutlookConditionalCommentInsideEndingTag(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text><!--[if mso]>outlook only<![endif]-->Hello</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $text = $node->children[0]->children[0]->children[0]->children[0];

        self::assertSame('mj-text', $text->tagName);
        self::assertStringContainsString('outlook only', $text->content);
        self::assertStringContainsString('Hello', $text->content);
    }

    public function testEmptyInputProducesEmptyMjmlNode(): void
    {
        $node = $this->parser->parse('');
        self::assertSame('mjml', $node->tagName);
        self::assertSame([], $node->children);
    }

    public function testWhitespaceOnlyInputProducesEmptyMjmlNode(): void
    {
        $node = $this->parser->parse("   \n\t  ");
        self::assertSame('mjml', $node->tagName);
        self::assertSame([], $node->children);
    }

    #[DataProvider('brokenMarkup')]
    public function testBrokenMarkupIsReadLikeMjmlDoes(string $broken, string $repaired): void
    {
        self::assertSame(self::outline($this->parser->parse($repaired)), self::outline($this->parser->parse($broken)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function brokenMarkup(): iterable
    {
        $wrap = static fn(string $content): string => '<mjml><mj-body><mj-section><mj-column>' . $content . '</mj-column></mj-section></mj-body></mjml>';

        yield 'duplicate attribute' => [$wrap('<mj-text color="red" color="blue">a</mj-text>'), $wrap('<mj-text color="red">a</mj-text>')];
        yield 'attribute without a value' => [$wrap('<mj-image src="a.png" fluid-on-mobile />'), $wrap('<mj-image src="a.png" fluid-on-mobile="" />')];
        yield 'unquoted value' => [$wrap('<mj-image src=/a.png width = 10px />'), $wrap('<mj-image src="/a.png" width="10px" />')];
        yield 'missing end tag' => ['<mjml><mj-body><mj-section><mj-column><mj-text>a</mj-text></mj-column></mj-body></mjml>', $wrap('<mj-text>a</mj-text>')];
        yield 'no end tags at all' => ['<mjml><mj-body><mj-section><mj-column><mj-text>a</mj-text>', $wrap('<mj-text>a</mj-text>')];
        yield 'missing end tag of a content element' => [$wrap('<mj-button>b</mj-button><mj-text>a'), $wrap('<mj-button>b</mj-button><mj-text></mj-text>')];
        yield 'extra end tag' => [$wrap('</mj-hero><mj-text>a</mj-text></mj-text>'), $wrap('<mj-text>a</mj-text>')];
        yield 'end tags in the wrong order' => ['<mjml><mj-body><mj-section><mj-column><mj-text>a</mj-text></mj-section></mj-column></mj-body></mjml>', $wrap('<mj-text>a</mj-text>')];
        yield 'mixed case' => ['<MJML><mj-body><MJ-Section><mj-column><mj-text>a</MJ-TEXT></mj-column></mj-section></mj-body></MJML>', $wrap('<mj-text>a</mj-text>')];
        yield 'content after the root' => [$wrap('<mj-text>a</mj-text>') . ' text <p>more</p>', $wrap('<mj-text>a</mj-text>')];
        yield 'doctype before the root' => ['<!doctype mjml>' . $wrap('<mj-text>a</mj-text>'), $wrap('<mj-text>a</mj-text>')];
        yield 'line breaks in an element without content' => [$wrap('<br><mj-text>a</mj-text>'), $wrap('<br /><mj-text>a</mj-text>')];
        yield 'template tags between elements' => [$wrap('{% if a < b %}<mj-text>a</mj-text><% if (x) %>'), $wrap('{% if a&lt; b %}<mj-text>a</mj-text><![CDATA[<% if (x) %>]]>')];
        yield 'tag that never ends' => [$wrap('<mj-text>a</mj-text>') . '<mj-text color="', $wrap('<mj-text>a</mj-text>')];
    }

    public function testTemplateSyntaxInAttributesIsKept(): void
    {
        $node = $this->parser->parse('<mjml><mj-body><mj-image src="<%= url %>" alt=\'<?= $a->b ?>\' {{#if x}}title="t"{{/if}} /></mj-body></mjml>');

        $attributes = $node->children[0]->children[0]->attributes;
        self::assertSame('<%= url %>', $attributes['src']);
        self::assertSame('<?= $a->b ?>', $attributes['alt']);
    }

    public function testCommentsMayContainDoubleHyphens(): void
    {
        $node = $this->parser->parse('<mjml><mj-body><!-- header -- do not edit --><!--- three ---></mj-body></mjml>');

        self::assertSame(
            ['<!-- header -- do not edit -->', '<!--- three --->'],
            array_map(static fn(Node $child): string => $child->content, $node->children[0]->children),
        );
    }

    public function testLinesAreCountedAcrossContent(): void
    {
        $node = $this->parser->parse("<mjml>\n<mj-body>\n<mj-text\n color=\"red\">\na\n</mj-text>\n<mj-raw /></mj-body></mjml>");

        self::assertSame([3, 7], array_map(static fn(Node $child): int => $child->line, $node->children[0]->children));
    }

    public function testIncludedHeadTakesEffectAtItsPosition(): void
    {
        $directory = sys_get_temp_dir() . '/mjml-head-order-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/theme.mjml', '<mjml><mj-head><mj-title>theme</mj-title></mj-head></mjml>');
        file_put_contents($directory . '/a.css', '.a{}');
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), new MjmlOptions(filePath: $directory, ignoreIncludes: false));

        try {
            $root = $parser->parse('<mjml><mj-head><mj-include path="a.css" type="css" /><mj-title>before</mj-title><mj-include path="theme.mjml" /><mj-title>after</mj-title></mj-head><mj-body /></mjml>');
            $head = $root->findFirstByTag('mj-head');
            self::assertNotNull($head);
            self::assertSame(['before', 'theme', 'after', '.a{}'], array_column($head->children, 'content'));
            self::assertSame($head, $head->children[1]->parent);
        } finally {
            array_map(unlink(...), glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }

    /** @return array<mixed> */
    private static function outline(Node $node): array
    {
        return [$node->tagName, $node->attributes, str_replace('&lt;', '<', $node->content), array_map(self::outline(...), $node->children)];
    }

    public function testBareAmpersandInAttributeIsKept(): void
    {
        $node = $this->parser->parse('<mjml><mj-body><mj-button href="https://example.com/?a=1&b=2">Go</mj-button></mj-body></mjml>');

        $button = $node->children[0]->children[0];
        self::assertSame('mj-button', $button->tagName);
        self::assertSame('https://example.com/?a=1&b=2', $button->attributes['href']);
        self::assertStringContainsString('Go', $button->content);
    }

    public function testBareAmpersandInFontUrlKeepsTheBody(): void
    {
        $node = $this->parser->parse('<mjml><mj-head><mj-font name="Open Sans" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400&display=swap" /></mj-head><mj-body><mj-section><mj-column><mj-text>Hello</mj-text></mj-column></mj-section></mj-body></mjml>');

        $head = $node->findFirstByTag('mj-head');
        $body = $node->findFirstByTag('mj-body');
        self::assertNotNull($head);
        self::assertNotNull($body);

        $font = $head->findFirstByTag('mj-font');
        $text = $body->findFirstByTag('mj-section')?->findFirstByTag('mj-column')?->findFirstByTag('mj-text');

        self::assertNotNull($font);
        self::assertNotNull($text);
        self::assertSame(
            'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400&display=swap',
            $font->attributes['href'],
        );
        self::assertSame('Hello', $text->content);
    }

    public function testAmpersandInsideCommentStaysLiteral(): void
    {
        $node = $this->parser->parse('<mjml><!-- a & b --><mj-body><mj-text>Hello</mj-text></mj-body></mjml>');

        $comment = null;
        foreach ($node->children as $child) {
            if ($child->tagName === 'mj-raw' && str_contains($child->content, '&')) {
                $comment = $child;
                break;
            }
        }

        self::assertNotNull($comment);
        self::assertSame('<!-- a & b -->', $comment->content);
        self::assertSame('Hello', $node->findFirstByTag('mj-body')?->findFirstByTag('mj-text')?->content);
    }

    public function testRenderThrowsWithoutBodyInEveryValidationLevel(): void
    {
        foreach (['', '<mjml></mjml>', '<mjml><mj-head><mj-title>x</mj-title></mj-head></mjml>'] as $mjml) {
            foreach (ValidationLevel::cases() as $level) {
                try {
                    Mjml::render($mjml, new MjmlOptions(validationLevel: $level));
                    self::fail("Expected a ParseException for '{$mjml}' with validation level {$level->value}.");
                } catch (ParseException $exception) {
                    self::assertSame('Malformed MJML: no <mj-body> found inside the root element.', $exception->getMessage());
                }
            }
        }
    }

    public function testDeeplyNestedSectionsDoNotCrash(): void
    {
        // 50 nested wrappers — well below libxml limits but still non-trivial
        $inner = '<mj-text>deep</mj-text>';
        for ($i = 0; $i < 50; $i++) {
            $inner = "<mj-wrapper><mj-section><mj-column>{$inner}</mj-column></mj-section></mj-wrapper>";
        }
        $mjml = "<mjml><mj-body>{$inner}</mj-body></mjml>";

        $node = $this->parser->parse($mjml);
        self::assertSame('mjml', $node->tagName);
        // Walk to leaf
        $current = $node->children[0];
        while ($current->children !== [] && $current->children[0]->tagName !== 'mj-text') {
            $current = $current->children[0];
        }
        self::assertSame('mj-text', $current->children[0]->tagName);
    }

    public function testLongAttributeValuePreserved(): void
    {
        $longValue = str_repeat('a', 10000);
        $mjml = <<<MJML
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text data-x="{$longValue}">x</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $text = $node->children[0]->children[0]->children[0]->children[0];

        self::assertSame($longValue, $text->attributes['data-x']);
    }

    public function testParserUsesEndingTagsRegisteredAfterConstruction(): void
    {
        $registry = ComponentRegistry::withDefaults();
        $parser = new MjmlParser($registry);
        $first = $parser->parse('<mjml><mj-body><mj-parser-ending><span>before</span></mj-parser-ending></mj-body></mjml>');
        self::assertSame('span', $first->children[0]->children[0]->children[0]->tagName);

        $registry->register(ParserEndingComponent::class);
        $content = '<span title="x > y">after & untouched</span>';
        $second = $parser->parse('<mjml><mj-body><mj-parser-ending>' . $content . '</mj-parser-ending></mj-body></mjml>');
        self::assertSame($content, $second->children[0]->children[0]->content);
        self::assertSame([], $second->children[0]->children[0]->children);

        $third = $parser->parse('<mjml><mj-body><mj-parser-ending /></mj-body></mjml>');
        self::assertSame('', $third->children[0]->children[0]->content);
    }

    public function testParserReuseDoesNotLeakIncludedHeadNodes(): void
    {
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), new MjmlOptions(
            filePath: __DIR__ . '/../../Fixtures/render',
            ignoreIncludes: false,
        ));
        $first = $parser->parse('<mjml><mj-head><mj-include path="partials/styles.css" type="css" /></mj-head><mj-body /></mjml>');
        self::assertNotNull($first->findFirstByTag('mj-head')?->findFirstByTag('mj-style'));

        $second = $parser->parse('<mjml><mj-head /><mj-body /></mjml>');
        self::assertSame([], $second->findFirstByTag('mj-head')?->children);
    }

    public function testNestedIncludeEntitiesAndParserReuseAfterFailure(): void
    {
        $temporary = realpath(sys_get_temp_dir());
        self::assertNotFalse($temporary);
        $directory = $temporary . '/mjml-xml-input-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $inner = $directory . '/inner.mjml';
        $outer = $directory . '/outer.mjml';
        file_put_contents($inner, '<mj-column data-entity="a&b&amp;c"><mj-text><a href="/p?a=1&b=2">Raw &amp; &</a></mj-text></mj-column>');
        file_put_contents($outer, '<mjml><mj-head><mj-title>Nested &amp; &</mj-title></mj-head><mj-body><mj-include path="inner.mjml" /></mj-body></mjml>');
        $parser = new MjmlParser(ComponentRegistry::withDefaults(), new MjmlOptions(filePath: $directory, ignoreIncludes: false));
        $source = '<mjml><mj-body><mj-section><mj-include path="outer.mjml" /></mj-section></mj-body></mjml>';

        try {
            $root = $parser->parse($source);
            $column = $root->findFirstByTag('mj-body')?->findFirstByTag('mj-section')?->findFirstByTag('mj-column');
            self::assertNotNull($column);
            self::assertSame('a&b&amp;c', $column->attributes['data-entity']);
            self::assertSame('<a href="/p?a=1&b=2">Raw &amp; &</a>', $column->children[0]->content);
            self::assertSame($inner, $column->file);
            self::assertSame($column, $column->children[0]->parent);
            self::assertSame('Nested &amp; &', $root->findFirstByTag('mj-head')?->findFirstByTag('mj-title')?->content);

            file_put_contents($inner, '<mj-include path="outer.mjml" />');
            try {
                $parser->parse($source);
                self::fail('Expected a circular include to fail.');
            } catch (ParseException $exception) {
                self::assertStringContainsString($outer, $exception->getMessage());
            }

            $fresh = $parser->parse('<mjml><mj-body data-entity="&amp;" /></mjml>');
            self::assertSame('&amp;', $fresh->children[0]->attributes['data-entity']);
            self::assertNull($fresh->findFirstByTag('mj-head'));
        } finally {
            unlink($inner);
            unlink($outer);
            rmdir($directory);
        }
    }

    public function testIncludeResolverDistinguishesDeniedAndMissingFiles(): void
    {
        $directory = realpath(__DIR__ . '/../../Fixtures/render');
        self::assertNotFalse($directory);
        $resolver = new IncludeResolver(new MjmlOptions(filePath: $directory));

        self::assertNull($resolver->resolve('../outside.mjml', null));
        self::assertNull($resolver->resolve('/absolute.mjml', null));
        self::assertSame($directory . '/partials/snippet.html', $resolver->resolve('partials%252Fsnippet.html', null));
        self::assertSame(file_get_contents($directory . '/partials/snippet.html'), $resolver->read($directory . '/partials/snippet.html'));
        self::assertSame($directory . '/partials/missing.html', $resolver->resolve('partials/missing.html', null));
        self::assertNull($resolver->read($directory . '/partials/missing.html'));
    }

    public function testEmptyTagIsParsedCorrectly(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-title></mj-title>
          </mj-head>
        </mjml>
        MJML;

        $node = $this->parser->parse($mjml);
        $head = $node->children[0];

        self::assertSame('mj-head', $head->tagName);
        self::assertCount(1, $head->children);

        $title = $head->children[0];
        self::assertSame('mj-title', $title->tagName);
        self::assertSame('', $title->content);
    }
}

final class ParserEndingComponent extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-parser-ending';
    }

    public static function allowedAttributes(): array
    {
        return [];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public static function isEndingTag(): bool
    {
        return true;
    }

    public function render(): string
    {
        return $this->getContent();
    }
}
