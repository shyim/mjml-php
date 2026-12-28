<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    private string $bin;

    /** @var list<string> */
    private array $tempDirs = [];

    protected function setUp(): void
    {
        $this->bin = dirname(__DIR__, 3) . '/bin/mjml-php';
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDirectory($dir);
        }

        $this->tempDirs = [];
    }

    public function testRendersInputFileToStdout(): void
    {
        $input = $this->createTempDir() . '/input.mjml';
        file_put_contents($input, $this->mjml('Hello CLI'));

        $result = $this->runCli([$input]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('Hello CLI', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    public function testRendersInputFileToOutputFile(): void
    {
        $tmpDir = $this->createTempDir();
        $input = $tmpDir . '/input.mjml';
        $output = $tmpDir . '/output.html';
        file_put_contents($input, $this->mjml('Hello Output'));

        $result = $this->runCli([$input, '-o', $output]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertFileExists($output);
        self::assertStringContainsString('Hello Output', (string) file_get_contents($output));
        self::assertSame('', $result['stdout']);
    }

    public function testReadsFromStdin(): void
    {
        $result = $this->runCli([], $this->mjml('Hello STDIN'));

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('Hello STDIN', $result['stdout']);
    }

    public function testDashReadsFromStdin(): void
    {
        $result = $this->runCli(['-'], $this->mjml('Hello Dash'));

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('Hello Dash', $result['stdout']);
    }

    public function testHelp(): void
    {
        $result = $this->runCli(['--help']);

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('Usage:', $result['stdout']);
        self::assertStringContainsString('--process-includes', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    public function testVersion(): void
    {
        $result = $this->runCli(['--version']);

        self::assertSame(0, $result['exit']);
        self::assertMatchesRegularExpression('/^mjml-php \S+\n$/', $result['stdout']);
    }

    public function testUnknownOptionFails(): void
    {
        $result = $this->runCli(['--does-not-exist']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Unknown option: --does-not-exist', $result['stderr']);
    }

    public function testMissingOptionValueFails(): void
    {
        $result = $this->runCli(['--output']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Option --output requires a value.', $result['stderr']);
    }

    public function testInvalidValidationLevelFails(): void
    {
        $result = $this->runCli(['--validation-level=bogus'], $this->mjml('Hi'));

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Invalid validation level: bogus', $result['stderr']);
    }

    public function testValidationFailureExitsNonZeroAndSkipBypassesIt(): void
    {
        $invalid = '<mjml><mj-body><mj-text>Invalid placement</mj-text></mj-body></mjml>';

        $strict = $this->runCli([], $invalid);
        self::assertSame(1, $strict['exit']);
        self::assertStringContainsString('mj-text cannot be used inside mj-body', $strict['stderr']);

        $soft = $this->runCli(['--validation-level=soft'], $invalid);
        self::assertSame(0, $soft['exit'], $soft['stderr']);
        self::assertStringContainsString('Invalid placement', $soft['stdout']);

        $skipped = $this->runCli(['--skip-validation'], $invalid);
        self::assertSame(0, $skipped['exit'], $skipped['stderr']);
        self::assertStringContainsString('Invalid placement', $skipped['stdout']);
    }

    public function testMinifyBeautifyAndNoCommentsFlags(): void
    {
        $raw = '<mjml><mj-body><mj-section><mj-column><mj-raw><div><p>X</p></div></mj-raw></mj-column></mj-section></mj-body></mjml>';

        $default = $this->runCli(['--skip-validation'], $raw);
        $minified = $this->runCli(['--skip-validation', '--minify'], $raw);
        $beautified = $this->runCli(['--skip-validation', '--beautify'], $raw);

        self::assertSame(0, $default['exit'], $default['stderr']);
        self::assertSame(0, $minified['exit'], $minified['stderr']);
        self::assertSame(0, $beautified['exit'], $beautified['stderr']);
        self::assertStringContainsString('<div><p>X</p></div>', $default['stdout']);
        self::assertStringNotContainsString("<head>\n", $minified['stdout']);
        self::assertLessThan(strlen($default['stdout']), strlen($minified['stdout']));
        self::assertMatchesRegularExpression('/<div>\s*\n\s*<p>X<\/p>/', $beautified['stdout']);

        $withComment = '<mjml><mj-body><!-- note --><mj-section><mj-column><mj-text>Hi</mj-text></mj-column></mj-section></mj-body></mjml>';
        $keep = $this->runCli([], $withComment);
        $strip = $this->runCli(['--no-comments'], $withComment);

        self::assertStringContainsString('<!-- note -->', $keep['stdout']);
        self::assertStringNotContainsString('<!-- note -->', $strip['stdout']);
    }

    public function testProcessIncludesAndIncludePath(): void
    {
        $tmpDir = $this->createTempDir();
        $rootDir = $tmpDir . '/root';
        $sharedDir = $tmpDir . '/shared';
        mkdir($rootDir);
        mkdir($sharedDir);
        file_put_contents($sharedDir . '/snippet.html', '<div>Shared include</div>');
        $input = $rootDir . '/main.mjml';
        file_put_contents($input, '<mjml><mj-body><mj-section><mj-column><mj-include path="../shared/snippet.html" type="html" /></mj-column></mj-section></mj-body></mjml>');

        $ignored = $this->runCli([$input]);
        self::assertSame(0, $ignored['exit'], $ignored['stderr']);
        self::assertStringNotContainsString('Shared include', $ignored['stdout']);

        $denied = $this->runCli([$input, '--process-includes']);
        self::assertSame(0, $denied['exit'], $denied['stderr']);
        self::assertStringContainsString('mj-include denied', $denied['stdout']);
        self::assertStringNotContainsString('Shared include', $denied['stdout']);

        $allowed = $this->runCli([$input, '--process-includes', '--include-path=' . $sharedDir]);
        self::assertSame(0, $allowed['exit'], $allowed['stderr']);
        self::assertStringContainsString('Shared include', $allowed['stdout']);
    }

    public function testCreatesOutputDirectoryAndWritesFile(): void
    {
        $tmpDir = $this->createTempDir();
        $input = $tmpDir . '/input.mjml';
        $output = $tmpDir . '/nested/dir/output.html';
        file_put_contents($input, $this->mjml('Nested output'));

        $result = $this->runCli([$input, '--output=' . $output]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertFileExists($output);
        self::assertStringContainsString('Nested output', (string) file_get_contents($output));
    }

    public function testMissingInputFileFails(): void
    {
        $result = $this->runCli([$this->createTempDir() . '/missing.mjml']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Failed to read input file:', $result['stderr']);
    }

    public function testRendersSeveralInputsIntoADirectory(): void
    {
        $tmpDir = $this->createTempDir();
        file_put_contents($tmpDir . '/a.mjml', $this->mjml('First'));
        file_put_contents($tmpDir . '/b.mjml', $this->mjml('Second'));

        $result = $this->runCli([$tmpDir . '/a.mjml', $tmpDir . '/b.mjml', '-o', $tmpDir . '/build']);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('First', (string) file_get_contents($tmpDir . '/build/a.html'));
        self::assertStringContainsString('Second', (string) file_get_contents($tmpDir . '/build/b.html'));
    }

    public function testKeepsRenderingWhenOneOfSeveralInputsFails(): void
    {
        $tmpDir = $this->createTempDir();
        file_put_contents($tmpDir . '/a.mjml', '<mjml></mjml>');
        file_put_contents($tmpDir . '/b.mjml', $this->mjml('Second'));

        $result = $this->runCli([$tmpDir . '/a.mjml', $tmpDir . '/b.mjml']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString($tmpDir . '/a.mjml: MJML render failed:', $result['stderr']);
        self::assertStringContainsString("<!-- FILE: {$tmpDir}/b.mjml -->", $result['stdout']);
        self::assertStringContainsString('Second', $result['stdout']);
    }

    public function testSeveralInputsNeedDistinctFilesInADirectory(): void
    {
        $tmpDir = $this->createTempDir();
        mkdir($tmpDir . '/sub');
        foreach (['a.mjml', 'sub/a.mjml'] as $file) {
            file_put_contents($tmpDir . '/' . $file, $this->mjml('Hi'));
        }
        file_put_contents($tmpDir . '/out.html', '');
        $inputs = [$tmpDir . '/a.mjml', $tmpDir . '/sub/a.mjml'];

        $file = $this->runCli([...$inputs, '-o', $tmpDir . '/out.html']);
        self::assertSame(1, $file['exit']);
        self::assertStringContainsString('The output must be a directory', $file['stderr']);

        $collision = $this->runCli([...$inputs, '-o', $tmpDir . '/build']);
        self::assertSame(1, $collision['exit']);
        self::assertStringContainsString('would both be written to', $collision['stderr']);
    }

    public function testValidateChecksWithoutRendering(): void
    {
        $tmpDir = $this->createTempDir();
        file_put_contents($tmpDir . '/good.mjml', $this->mjml('Hi'));
        file_put_contents($tmpDir . '/bad.mjml', '<mjml><mj-body><mj-text>x</mj-text></mj-body></mjml>');

        $good = $this->runCli(['--validate', $tmpDir . '/good.mjml']);
        self::assertSame(['stdout' => '', 'stderr' => '', 'exit' => 0], $good);

        $both = $this->runCli(['--validate', $tmpDir . '/good.mjml', $tmpDir . '/bad.mjml']);
        self::assertSame(1, $both['exit']);
        self::assertSame('', $both['stdout']);
        self::assertStringContainsString('bad.mjml: Line 1: mj-text cannot be used inside mj-body', $both['stderr']);
    }

    public function testSetsRenderOptions(): void
    {
        $mjml = '<mjml><mj-head><mj-style inline="inline">.x { color: red !important }</mj-style></mj-head><mj-body><mj-section><mj-column>'
            . '<mj-text css-class="x" font-family="Acme">Hi</mj-text><mj-button href="myapp://open">Go</mj-button>'
            . '</mj-column></mj-section></mj-body></mjml>';

        $result = $this->runCli([
            '--config.printerSupport', 'true',
            '--config.fonts', '{"Acme": "https://example.com/acme.css"}',
            '--config.juiceOptions={"preserveImportant": true}',
            '--config.allowedUrlSchemes', 'myapp',
        ], $mjml);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('@media only print', $result['stdout']);
        self::assertStringContainsString('https://example.com/acme.css', $result['stdout']);
        self::assertStringContainsString('color: red !important', $result['stdout']);
        self::assertStringContainsString('href="myapp://open"', $result['stdout']);

        foreach ([['--config.minify', 'maybe'], ['--config.fonts', '{'], ['--config.nope', '1']] as $arguments) {
            self::assertSame(1, $this->runCli($arguments, $mjml)['exit']);
        }
    }

    public function testPrintsWarnings(): void
    {
        $result = $this->runCli(['--config.minifyOptions', '{"minifySvg": true}'], '<mjml><mj-body><mj-section><mj-column>'
            . '<mj-button href="myapp://open">Go</mj-button></mj-column></mj-section></mj-body></mjml>');

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('Warning: Ignored the unsupported key "minifySvg" in minifyOptions.', $result['stderr']);
        self::assertStringContainsString('Warning: Replaced the href "myapp://open" of <mj-button>', $result['stderr']);
    }

    public function testReadsConfigFile(): void
    {
        $tmpDir = $this->createTempDir();
        file_put_contents($tmpDir . '/.mjmlconfig', json_encode([
            'packages' => ['./components/MjThing.js'],
            'options' => ['minify' => true, 'language' => 'de', 'minifyOptions' => ['removeEmptyAttributes' => true]],
        ]));

        $result = $this->runCli(['--lang', 'fr'], $this->mjml('Hi'), $tmpDir);
        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringStartsWith('<!doctype html><html lang="fr"', $result['stdout']);
        self::assertStringContainsString('Ignored the package "./components/MjThing.js"', $result['stderr']);

        $without = $this->runCli(['--no-mjmlconfig'], $this->mjml('Hi'), $tmpDir);
        self::assertStringContainsString('lang="und"', $without['stdout']);

        $missing = $this->runCli(['--mjmlconfig', $tmpDir . '/missing'], $this->mjml('Hi'));
        self::assertSame(1, $missing['exit']);
        self::assertStringContainsString('Failed to read config file', $missing['stderr']);
    }

    public function testWatchRendersAgainWhenAnIncludeChanges(): void
    {
        $tmpDir = $this->createTempDir();
        $output = $tmpDir . '/out.html';
        file_put_contents($tmpDir . '/part.html', 'before');
        file_put_contents($tmpDir . '/in.mjml', '<mjml><mj-body><mj-raw>x</mj-raw><mj-include path="part.html" type="html" /></mj-body></mjml>');

        $process = proc_open(
            [PHP_BINARY, $this->bin, $tmpDir . '/in.mjml', '--watch', '--process-includes', '-o', $output],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        try {
            self::assertTrue($this->waitForContents($output, 'before'));
            file_put_contents($tmpDir . '/part.html', 'after');
            self::assertTrue($this->waitForContents($output, 'after'));
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }

    private function waitForContents(string $file, string $expected): bool
    {
        for ($i = 0; $i < 100; $i++) {
            if (is_file($file) && str_contains((string) file_get_contents($file), $expected)) {
                return true;
            }
            usleep(100_000);
        }

        return false;
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private function runCli(array $args, ?string $stdin = null, ?string $directory = null): array
    {
        $command = array_merge([PHP_BINARY, $this->bin], $args);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, $directory);
        self::assertIsResource($process, 'Could not start CLI process.');

        if ($stdin !== null) {
            fwrite($pipes[0], $stdin);
        }
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return [
            'stdout' => $stdout === false ? '' : $stdout,
            'stderr' => $stderr === false ? '' : $stderr,
            'exit' => $exitCode,
        ];
    }

    private function mjml(string $text): string
    {
        return <<<MJML
<mjml>
  <mj-body>
    <mj-section>
      <mj-column>
        <mj-text>{$text}</mj-text>
      </mj-column>
    </mj-section>
  </mj-body>
</mjml>
MJML;
    }

    private function createTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/mjml-php-cli-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
