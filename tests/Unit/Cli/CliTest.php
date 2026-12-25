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

    public function testUnexpectedExtraArgumentFails(): void
    {
        $input = $this->createTempDir() . '/input.mjml';
        file_put_contents($input, $this->mjml('Hi'));

        $result = $this->runCli([$input, $input]);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Unexpected extra argument:', $result['stderr']);
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private function runCli(array $args, ?string $stdin = null): array
    {
        $command = array_merge([PHP_BINARY, $this->bin], $args);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes);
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
