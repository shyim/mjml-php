<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\RenderException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostProcessingOptionsTest extends TestCase
{
    private const SIMPLE_MJML = <<<'MJML'
    <mjml>
      <mj-body>
        <mj-section>
          <mj-column>
            <mj-text>Hello options</mj-text>
          </mj-column>
        </mj-section>
      </mj-body>
    </mjml>
    MJML;

    public function testPrinterSupportAddsPrintMediaQueryBlock(): void
    {
        $default = Mjml::render(self::SIMPLE_MJML, new MjmlOptions())->html;
        $withPrinterSupport = Mjml::render(self::SIMPLE_MJML, new MjmlOptions(printerSupport: true))->html;

        self::assertStringNotContainsString('@media only print', $default);
        self::assertStringContainsString('@media only print', $withPrinterSupport);

        $printPosition = strpos($withPrinterSupport, '@media only print');
        self::assertNotFalse($printPosition);
        self::assertStringContainsString(
            '.mj-column-per-100',
            substr($withPrinterSupport, $printPosition),
        );
    }

    public function testMinifyOptionsControlMarkupAndCssTransformations(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><div class="" style="color: red;">Hello   world</div></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $minified = Mjml::render($mjml, new MjmlOptions(minify: true))->html;
        self::assertStringContainsString('<div style="color:red">Hello world</div>', $minified);

        $raw = Mjml::render($mjml, new MjmlOptions(
            minify: true,
            minifyOptions: [
                'minifyCss' => false,
                'removeEmptyAttributes' => false,
                'collapseWhitespace' => false,
            ],
        ))->html;
        self::assertStringContainsString(
            '<div class style="color: red;">Hello   world</div>',
            $raw,
        );
    }

    public function testMinifyCommentRemovalHonorsKeepComments(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><div><!-- note -->Hello</div></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $kept = Mjml::render($mjml, new MjmlOptions(minify: true, keepComments: true))->html;
        self::assertStringContainsString('<!-- note -->', $kept);

        $stripped = Mjml::render($mjml, new MjmlOptions(minify: true, keepComments: false))->html;
        self::assertStringNotContainsString('<!-- note -->', $stripped);
    }

    public function testBeautifyProducesIndentedDocument(): void
    {
        $html = Mjml::render(self::SIMPLE_MJML, new MjmlOptions(beautify: true))->html;

        self::assertStringStartsWith("<!doctype html>\n<html lang=\"und\" dir=\"auto\"", $html);
        self::assertStringContainsString("\n  <head>\n    <title></title>\n", $html);
        self::assertStringContainsString("\n  <body", $html);
    }

    public function testCustomSkeletonCallableReceivesBodyAndContext(): void
    {
        $received = [];

        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-title>Custom title</mj-title>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Hello skeleton</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $options = new MjmlOptions(
            printerSupport: true,
            skeleton: static function (
                string $body,
                GlobalContext $context,
                MjmlOptions $options,
            ) use (&$received): string {
                $received['body'] = $body;
                $received['title'] = $context->getTitle();
                $received['printerSupport'] = $options->printerSupport;

                return '<!doctype html><html><body data-custom="skeleton">' . $body . '</body></html>';
            },
        );

        $html = Mjml::render($mjml, $options)->html;

        self::assertStringContainsString('data-custom="skeleton"', $html);
        self::assertStringContainsString('Hello skeleton', $html);
        self::assertStringContainsString('Hello skeleton', (string) ($received['body'] ?? ''));
        self::assertSame('Custom title', $received['title'] ?? null);
        self::assertTrue($received['printerSupport'] ?? false);
    }

    public function testActualPathOverridesFilePathForRelativeIncludes(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-include path="partials/snippet.html" type="html" />
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $fixturesDir = __DIR__ . '/../Fixtures';

        $html = Mjml::render($mjml, new MjmlOptions(
            ignoreIncludes: false,
            filePath: $fixturesDir,
            actualPath: $fixturesDir . '/render/include-html.test',
        ))->html;

        self::assertStringContainsString('Fixture HTML include', $html);
    }

    public function testJuiceOptionsApplyStyleTagsAndRemoveStyleTags(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-style inline="inline">.red { color: red; }</mj-style>
            <mj-style>.tag-only { font-weight: bold; }</mj-style>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text css-class="red">Hello</mj-text>
                <mj-text css-class="tag-only">World</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $default = Mjml::render($mjml, new MjmlOptions())->html;
        self::assertStringContainsString('.tag-only { font-weight: bold; }', $default);
        self::assertStringNotContainsString('font-weight: bold; font-size', $default);

        $applyStyleTags = Mjml::render($mjml, new MjmlOptions(
            juiceOptions: ['applyStyleTags' => true],
        ))->html;
        self::assertStringContainsString('.tag-only { font-weight: bold; }', $applyStyleTags);
        self::assertStringContainsString('font-weight: bold; font-size', $applyStyleTags);

        $removeStyleTags = Mjml::render($mjml, new MjmlOptions(
            juiceOptions: ['applyStyleTags' => true, 'removeStyleTags' => true],
        ))->html;
        self::assertStringNotContainsString('.tag-only { font-weight: bold; }', $removeStyleTags);
        self::assertStringContainsString('font-weight: bold; font-size', $removeStyleTags);
        self::assertStringContainsString('.mj-outlook-group-fix', $removeStyleTags);

        $removeOnly = Mjml::render($mjml, new MjmlOptions(
            juiceOptions: ['removeStyleTags' => true],
        ))->html;
        self::assertStringNotContainsString('.tag-only { font-weight: bold; }', $removeOnly);
        self::assertStringNotContainsString('font-weight: bold; font-size', $removeOnly);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function cssRuleOutputModes(): iterable
    {
        yield 'default' => [false, false];
        yield 'minified' => [true, false];
        yield 'beautified' => [false, true];
    }

    #[DataProvider('cssRuleOutputModes')]
    public function testComplexCssRulesPreserveInliningAndStyleOrderInEveryOutputMode(bool $minify, bool $beautify): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-style inline="inline">.target { color:red !important; }</mj-style>
            <mj-style>
              .target/* selector */, [data-key="a,b"] { width:300px; }
              .target:hover, .target { font-weight:bold; }
              @media (max-width:420px) { .target { content:"}"; } }
            </mj-style>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><table class="target" data-key="a,b" style="font-size:13px;"><tr><td>Hello rules</td></tr></table></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;
        $html = Mjml::render($mjml, new MjmlOptions(
            minify: $minify,
            beautify: $beautify,
            juiceOptions: ['applyStyleTags' => true, 'removeStyleTags' => true, 'preserveImportant' => true],
        ))->html;

        self::assertMatchesRegularExpression('/<table[^>]*width="300"/', $html);
        self::assertMatchesRegularExpression('/style="[^"\n]*width:\s*300px;[^"\n]*font-size:\s*13px;[^"\n]*color:\s*red\s*!important/', $html);
        self::assertStringContainsString('.target:hover', $html);
        self::assertMatchesRegularExpression('/@media\s*\(max-width:\s*420px\)/', $html);
        self::assertStringNotContainsString('.target/* selector */', $html);
    }

    #[DataProvider('cssRuleOutputModes')]
    public function testIndexedCascadeAndComplexSelectorsKeepInlinePrecedenceInEveryMode(bool $minify, bool $beautify): void
    {
        $mjml = '<mjml><mj-head><mj-style inline="inline">.block td{width:100px;background-color:green;color:red!important} #cell{height:20px}</mj-style></mj-head>'
            . '<mj-body><mj-section><mj-column><mj-raw><table class="block"><tr><td id="cell" style="color:blue">Hi</td></tr></table></mj-raw></mj-column></mj-section></mj-body></mjml>';
        $html = Mjml::render($mjml, new MjmlOptions(minify: $minify, beautify: $beautify))->html;

        self::assertMatchesRegularExpression('/<td id="cell"[^>]*style="[^"\n]*color:\s*blue[^"\n]*"[^>]*width="100"[^>]*height="20"[^>]*bgcolor="green"/', $html);
        self::assertStringNotContainsString('color:red', $html);
        self::assertStringNotContainsString('color: red', $html);
    }

    public function testSanitizeStylesThrowsOnUnbalancedTokensWhenMinifying(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><div style="color: {{ primaryColor;">Hi</div></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('Unbalanced template delimiters found in CSS: {{…}} (1 open, 0 close).');

        Mjml::render($mjml, new MjmlOptions(
            minify: true,
            sanitizeStyles: true,
        ));
    }

    public function testSanitizeStylesIsSkippedWhenCssMinificationIsDisabled(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><div style="color: {{ primaryColor;">Hi</div></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $html = Mjml::render($mjml, new MjmlOptions(
            minify: true,
            sanitizeStyles: true,
            minifyOptions: ['minifyCss' => false],
        ))->html;

        self::assertStringContainsString('color: {{ primaryColor;', $html);
    }

    public function testSanitizeStylesBlocksMixedSyntaxUnlessAllowed(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-style>{{ block }}</mj-style>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-raw><div style="color: {{ value }};">Hi</div></mj-raw>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        try {
            Mjml::render($mjml, new MjmlOptions(
                minify: true,
                sanitizeStyles: true,
            ));
            self::fail('Expected RenderException for mixed template syntax.');
        } catch (RenderException $exception) {
            self::assertStringContainsString(
                'Mixed variable syntax detected.',
                $exception->getMessage(),
            );
        }

        $html = Mjml::render($mjml, new MjmlOptions(
            minify: true,
            sanitizeStyles: true,
            allowMixedSyntax: true,
        ))->html;

        self::assertStringContainsString('{{ block }}', $html);
        self::assertStringContainsString('{{ value }}', $html);
    }

    public function testCustomTemplateSyntaxIsPreservedDuringMinification(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-style>.x { color: << primaryColor >>; margin: 0px; }</mj-style>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Hi</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $html = Mjml::render($mjml, new MjmlOptions(
            minify: true,
            sanitizeStyles: true,
            templateSyntax: [['prefix' => '<<', 'suffix' => '>>']],
        ))->html;

        self::assertStringContainsString('.x{color:<< primaryColor >>;margin:0px}', $html);
    }

    public function testBlockTemplateTokensArePreservedDuringMinifyAndBeautify(): void
    {
        $mjml = <<<'MJML'
        <mjml>
          <mj-head>
            <mj-style>{{ block }}</mj-style>
          </mj-head>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Hi</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>
        MJML;

        $minified = Mjml::render($mjml, new MjmlOptions(
            minify: true,
            sanitizeStyles: true,
        ))->html;
        self::assertStringContainsString('{{ block }}', $minified);

        $beautified = Mjml::render($mjml, new MjmlOptions(
            beautify: true,
            sanitizeStyles: true,
        ))->html;
        self::assertStringContainsString('{{ block }}', $beautified);
    }
}
