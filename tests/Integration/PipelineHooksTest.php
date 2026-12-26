<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Cache\ArrayCache;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Hook\PipelineHooks;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\ValidationLevel;
use PHPUnit\Framework\TestCase;

final class PipelineHooksTest extends TestCase
{
    private const MJML = '<mjml><mj-body><mj-section><mj-column><mj-text>Hello</mj-text></mj-column></mj-section></mj-body></mjml>';

    public function testHookLifecycleOrderAndMutations(): void
    {
        $hook = new RecordingHook();
        $mjml = (new Mjml(new MjmlOptions()))
            ->addHook($hook);

        $result = $mjml->toHtml(self::MJML);

        self::assertSame(
            ['beforeParse', 'afterParse', 'afterHeadProcessed', 'afterBodyRendered', 'afterPostProcess'],
            $hook->events,
        );
        self::assertStringContainsString('Hooked', $result->html);
        self::assertStringContainsString('<!-- post-processed -->', $result->html);
    }

    public function testHooksCanModifySourceAndRenderedHtml(): void
    {
        $hook = new class implements PipelineHooks {
            public function beforeParse(string $mjml): string
            {
                return str_replace('Hello', 'From beforeParse', $mjml);
            }

            public function afterParse(Node $root): Node
            {
                return $root;
            }

            public function afterHeadProcessed(GlobalContext $globalContext): void {}

            public function afterBodyRendered(string $html): string
            {
                return str_replace('From beforeParse', 'From afterBodyRendered', $html);
            }

            public function afterPostProcess(string $html): string
            {
                return $html . "\n<!-- done -->";
            }
        };

        $html = (new Mjml(new MjmlOptions()))->addHook($hook)->toHtml(self::MJML)->html;

        self::assertStringContainsString('From afterBodyRendered', $html);
        self::assertStringNotContainsString('From beforeParse', $html);
        self::assertStringEndsWith("\n<!-- done -->", $html);
    }

    public function testAfterParseMutationsDoNotLeakIntoCache(): void
    {
        $cache = new ArrayCache();
        $hook = new class implements PipelineHooks {
            public function beforeParse(string $mjml): string
            {
                return $mjml;
            }

            public function afterParse(Node $root): Node
            {
                $root->attributes['lang'] = ($root->attributes['lang'] ?? '') . 'x';

                return $root;
            }

            public function afterHeadProcessed(GlobalContext $globalContext): void {}

            public function afterBodyRendered(string $html): string
            {
                return $html;
            }

            public function afterPostProcess(string $html): string
            {
                return $html;
            }
        };

        $mjml = (new Mjml(new MjmlOptions(validationLevel: ValidationLevel::Skip), $cache))
            ->addHook($hook);

        $first = $mjml->toHtml(self::MJML)->html;
        $second = $mjml->toHtml(self::MJML)->html;

        self::assertStringContainsString('<html lang="x" dir="auto"', $first);
        self::assertStringContainsString('<html lang="x" dir="auto"', $second);
        self::assertStringNotContainsString('lang="xx"', $second);
        self::assertSame($first, $second);
        self::assertSame(1, $cache->getHits());
    }

    public function testHooksObserveSkeletonBeforeInliningAndFinalHtmlAfterMinification(): void
    {
        $hook = new class implements PipelineHooks {
            public string $bodyHtml = '';
            public string $finalHtml = '';

            public function beforeParse(string $mjml): string
            {
                return $mjml;
            }

            public function afterParse(Node $root): Node
            {
                return $root;
            }

            public function afterHeadProcessed(GlobalContext $globalContext): void {}

            public function afterBodyRendered(string $html): string
            {
                $this->bodyHtml = $html;

                return str_replace('</body>', '<div class="hook-target">from hook</div><!-- removed --></body>', $html);
            }

            public function afterPostProcess(string $html): string
            {
                $this->finalHtml = $html;

                return $html . '<!-- appended after minify -->';
            }
        };
        $mjml = str_replace('<mjml>', '<mjml><mj-head><mj-style inline="inline">.hook-target { color: red; }</mj-style></mj-head>', self::MJML);
        $result = (new Mjml(new MjmlOptions(
            minify: true,
            minifyOptions: ['removeComments' => 'all'],
            skeleton: static fn(string $body, GlobalContext $context, MjmlOptions $options): string => '<html><head></head><body>' . $body . '</body></html>',
        )))->addHook($hook)->toHtml($mjml);

        self::assertStringStartsWith('<html><head></head><body>', $hook->bodyHtml);
        self::assertStringNotContainsString('from hook', $hook->bodyHtml);
        self::assertStringContainsString('<div class="hook-target" style="color:red">from hook</div>', $hook->finalHtml);
        self::assertStringNotContainsString('<!-- removed -->', $hook->finalHtml);
        self::assertSame($hook->finalHtml . '<!-- appended after minify -->', $result->html);
    }

    public function testCacheKeySeparatesParsingOptions(): void
    {
        $cache = new ArrayCache();
        $template = '<mjml><mj-body><mj-section><mj-column><!-- note --><mj-text>Hi</mj-text></mj-column></mj-section></mj-body></mjml>';

        $withoutComments = new Mjml(new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            keepComments: false,
        ), $cache);
        $withComments = new Mjml(new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            keepComments: true,
        ), $cache);

        self::assertStringNotContainsString('<!-- note -->', $withoutComments->toHtml($template)->html);
        self::assertStringContainsString('<!-- note -->', $withComments->toHtml($template)->html);
        self::assertSame(0, $cache->getHits());
        self::assertSame(2, $cache->getMisses());
    }
}

final class RecordingHook implements PipelineHooks
{
    /** @var list<string> */
    public array $events = [];

    public function beforeParse(string $mjml): string
    {
        $this->events[] = 'beforeParse';

        return $mjml;
    }

    public function afterParse(Node $root): Node
    {
        $this->events[] = 'afterParse';

        return $root;
    }

    public function afterHeadProcessed(GlobalContext $globalContext): void
    {
        $this->events[] = 'afterHeadProcessed';
    }

    public function afterBodyRendered(string $html): string
    {
        $this->events[] = 'afterBodyRendered';

        return str_replace('Hello', 'Hooked', $html);
    }

    public function afterPostProcess(string $html): string
    {
        $this->events[] = 'afterPostProcess';

        return $html . "\n<!-- post-processed -->";
    }
}
