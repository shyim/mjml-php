<?php

declare(strict_types=1);

namespace MjmlPHP\Cli;

use Composer\InstalledVersions;
use MjmlPHP\Component\ComponentInterface;
use MjmlPHP\Mjml;
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;

/**
 * The mjml-php command.
 *
 * @internal
 */
final class Application
{
    private const USAGE = <<<'USAGE'
        Usage:
          mjml-php [input.mjml ...|-] [options]

        Options:
          -o, --output <path>           Write HTML to a file instead of stdout. With a directory,
                                        each input is written to <name>.html in it
          -w, --watch                   Render again whenever an input or a file it includes changes
              --validate                Only check the inputs, without rendering them
              --validation-level <lvl>  strict|soft|skip (default: strict)
              --skip-validation         Shortcut for --validation-level=skip
              --file-path <path>        Base file/directory for relative includes
              --process-includes        Process mj-include tags (default: ignored)
              --include-path <path>     Extra allowed include root; repeatable or comma-separated
              --minify                  Minify HTML output
              --beautify                Beautify HTML output
              --no-comments             Strip HTML comments from output
              --lang <lang>             HTML language (default: und)
              --dir <dir>               Text direction (default: auto)
              --config.<name> <value>   Set any render option, see below
              --mjmlconfig <file>       Config file (default: .mjmlconfig in the current directory)
              --no-mjmlconfig           Do not read a config file
          -h, --help                    Show this help
              --version                 Show package version

        Input defaults to stdin when omitted or set to "-".

        Render options for --config.<name>, and for "options" in .mjmlconfig:
          true or false:  minify, beautify, keepComments, allowIncludes, printerSupport,
                          sanitizeStyles, allowMixedSyntax
          text:           validationLevel, language, dir, filePath
          JSON:           fonts, minifyOptions, juiceOptions, juicePreserveTags, templateSyntax
          list:           includePath, allowedUrlSchemes (comma-separated or JSON)

        Examples:
          mjml-php email.mjml -o email.html
          mjml-php < email.mjml > email.html
          mjml-php emails/*.mjml -o build/
          mjml-php emails/*.mjml --validate
          mjml-php email.mjml --process-includes --include-path partials
          mjml-php email.mjml --minify --config.minifyOptions '{"removeComments": true}'


        USAGE;

    private const WATCH_INTERVAL_MICROSECONDS = 300_000;

    /** @var list<string> */
    private array $inputs = [];

    private ?string $output = null;

    private bool $watch = false;

    private bool $validateOnly = false;

    private ?string $configFile = null;

    private bool $readConfig = true;

    private RenderSettings $settings;

    /** @var list<class-string<ComponentInterface>> */
    private array $components = [];

    /**
     * @param resource $stdin
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(private readonly mixed $stdin, private readonly mixed $stdout, private readonly mixed $stderr)
    {
        $this->settings = new RenderSettings();
    }

    /**
     * @param list<string> $arguments Without the name of the command
     * @return int Exit code
     */
    public function run(array $arguments): int
    {
        try {
            $information = $this->readArguments($arguments);
            if ($information !== null) {
                fwrite($this->stdout, $information);

                return 0;
            }

            $this->readConfigFile();
            $this->checkOutput();

            if ($this->watch) {
                $this->watch();
            }

            return $this->processAll($this->inputs) ? 0 : 1;
        } catch (CliException $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     * @return string|null Text to print instead of rendering
     */
    private function readArguments(array $arguments): ?string
    {
        while ($arguments !== []) {
            $argument = array_shift($arguments);
            if ($argument === '-' || !str_starts_with($argument, '-')) {
                $this->inputs[] = $argument;
                continue;
            }

            $name = $argument;
            $value = null;
            if (str_starts_with($argument, '--') && str_contains($argument, '=')) {
                [$name, $value] = explode('=', $argument, 2);
            }

            switch ($name) {
                case '-h':
                case '--help':
                    return self::USAGE;
                case '--version':
                    return 'mjml-php ' . self::version() . "\n";
                case '-w':
                case '--watch':
                    $this->watch = true;
                    continue 2;
                case '--validate':
                    $this->validateOnly = true;
                    continue 2;
                case '--no-mjmlconfig':
                    $this->readConfig = false;
                    continue 2;
                case '--skip-validation':
                    $this->settings->set('validationLevel', 'skip');
                    continue 2;
                case '--process-includes':
                    $this->settings->set('ignoreIncludes', false);
                    continue 2;
                case '--ignore-includes':
                    $this->settings->set('ignoreIncludes', true);
                    continue 2;
                case '--minify':
                    $this->settings->set('minify', true);
                    continue 2;
                case '--beautify':
                    $this->settings->set('beautify', true);
                    continue 2;
                case '--no-comments':
                    $this->settings->set('keepComments', false);
                    continue 2;
            }

            $option = match ($name) {
                '-o', '--output', '--mjmlconfig' => $name,
                '--validation-level', '--validation' => 'validationLevel',
                '--file-path' => 'filePath',
                '--include-path' => 'includePath',
                '--lang' => 'language',
                '--dir' => 'dir',
                default => str_starts_with($name, '--config.')
                    ? substr($name, \strlen('--config.'))
                    : throw new CliException("Unknown option: {$argument}\nRun mjml-php --help for usage."),
            };

            if ($value === null) {
                if ($arguments === [] || (str_starts_with($arguments[0], '-') && $arguments[0] !== '-')) {
                    throw new CliException("Option {$name} requires a value.");
                }
                $value = array_shift($arguments);
            }

            match ($option) {
                '-o', '--output' => $this->output = $value,
                '--mjmlconfig' => $this->configFile = $value,
                'includePath' => $this->settings->add($option, $value),
                default => $this->settings->set($option, $value),
            };
        }

        if ($this->inputs === []) {
            $this->inputs = ['-'];
        }

        return null;
    }

    private function readConfigFile(): void
    {
        $file = $this->configFile ?? '.mjmlconfig';
        if (!$this->readConfig || ($this->configFile === null && !is_file($file))) {
            return;
        }

        $contents = is_file($file) ? file_get_contents($file) : false;
        if ($contents === false) {
            throw new CliException("Failed to read config file: {$file}");
        }

        $config = json_decode($contents, true);
        if (!\is_array($config)) {
            throw new CliException("Config file is not valid JSON: {$file}");
        }

        $settings = new RenderSettings();
        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $name => $value) {
            $settings->set((string) $name, $value);
        }
        $settings->override($this->settings);
        $this->settings = $settings;

        foreach (\is_array($config['packages'] ?? null) ? $config['packages'] : [] as $package) {
            if (\is_string($package) && is_subclass_of($package, ComponentInterface::class)) {
                $this->components[] = $package;
                continue;
            }

            $name = \is_string($package) ? $package : get_debug_type($package);
            $this->error("Warning: Ignored the package \"{$name}\" of {$file}, because it is not the name of a PHP component class.");
        }
    }

    private function checkOutput(): void
    {
        if (($this->watch || \count($this->inputs) > 1) && \in_array('-', $this->inputs, true)) {
            throw new CliException($this->watch ? 'Standard input cannot be watched.' : 'Standard input cannot be combined with other inputs.');
        }

        if (\count($this->inputs) < 2 || $this->validateOnly) {
            return;
        }

        if ($this->output !== null && is_file($this->output)) {
            throw new CliException("The output must be a directory when there are several inputs: {$this->output}");
        }
        if ($this->output === null && $this->watch) {
            throw new CliException('Watching several inputs requires a directory as the output.');
        }

        $targets = [];
        foreach ($this->output === null ? [] : $this->inputs as $input) {
            $target = $this->target($input);
            if (isset($targets[$target])) {
                throw new CliException("{$targets[$target]} and {$input} would both be written to {$target}.");
            }
            $targets[$target] = $input;
        }
    }

    /** @param list<string> $inputs */
    private function processAll(array $inputs): bool
    {
        $succeeded = true;
        foreach ($inputs as $input) {
            $succeeded = $this->process($input) && $succeeded;
        }

        return $succeeded;
    }

    private function process(string $input): bool
    {
        // Name the file only when it is not obvious
        $prefix = \count($this->inputs) > 1 ? "{$input}: " : '';

        try {
            $isStdin = $input === '-';
            $mjml = $isStdin ? stream_get_contents($this->stdin) : (is_file($input) ? file_get_contents($input) : false);
            if ($mjml === false) {
                throw new CliException($isStdin ? 'Failed to read MJML from stdin.' : "Failed to read input file: {$input}");
            }

            $options = $this->settings->toOptions($isStdin ? null : $input, $this->validateOnly ? ValidationLevel::Soft : null);
            $result = Mjml::render($mjml, $options, $this->components);
            foreach ($result->errors as $error) {
                $this->error($prefix . $error);
            }
            if ($this->validateOnly) {
                return $result->errors === [];
            }
            foreach ($result->warnings as $warning) {
                $this->error("{$prefix}Warning: {$warning}");
            }

            $this->write($input, $result->html);

            return true;
        } catch (CliException|ValidationException $e) {
            $this->error($prefix . $e->getMessage());
        } catch (\Throwable $e) {
            $this->error("{$prefix}MJML render failed: {$e->getMessage()}");
        }

        return false;
    }

    private function write(string $input, string $html): void
    {
        if ($this->output === null) {
            fwrite($this->stdout, (\count($this->inputs) > 1 ? "<!-- FILE: {$input} -->\n" : '') . $html . (\count($this->inputs) > 1 ? "\n" : ''));

            return;
        }

        $target = $this->target($input);
        $directory = \dirname($target);
        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new CliException("Failed to create output directory: {$directory}");
        }
        if (@file_put_contents($target, $html) === false) {
            throw new CliException("Failed to write output file: {$target}");
        }
    }

    private function target(string $input): string
    {
        $output = $this->output ?? '';
        $isDirectory = \count($this->inputs) > 1 || is_dir($output) || str_ends_with($output, '/') || str_ends_with($output, \DIRECTORY_SEPARATOR);
        if (!$isDirectory) {
            return $output;
        }

        $name = $input === '-' ? 'index' : basename($input, '.mjml');

        return ($output === '' ? '.' : rtrim($output, '/' . \DIRECTORY_SEPARATOR)) . "/{$name}.html";
    }

    private function watch(): never
    {
        $states = [];

        while (true) {
            clearstatcache();
            foreach ($this->inputs as $input) {
                $state = $this->state($input);
                if (($states[$input] ?? null) === $state) {
                    continue;
                }

                $states[$input] = $state;
                if ($this->process($input)) {
                    $this->error(date('H:i:s') . ' ' . ($this->validateOnly ? 'Valid' : 'Rendered') . ": {$input}");
                }
            }

            usleep(self::WATCH_INTERVAL_MICROSECONDS);
        }
    }

    /**
     * Describes the contents of a template and everything it includes, to notice changes.
     *
     * @param array<string, string> $seen
     */
    private function state(string $file, array &$seen = []): string
    {
        $contents = is_file($file) ? (string) @file_get_contents($file) : '';
        $seen[$file] = hash('xxh128', $contents);

        if (!$this->settings->ignoresIncludes()) {
            preg_match_all('/<mj-include\b[^>]*?\bpath\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $contents, $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                $path = \dirname($file) . '/' . ($match[2] ?? $match[1] ?? '');
                $path = is_file($path) || pathinfo($path, \PATHINFO_EXTENSION) !== '' ? $path : "{$path}.mjml";
                if (!isset($seen[$path])) {
                    $this->state($path, $seen);
                }
            }
        }

        return serialize($seen);
    }

    private function error(string $message): void
    {
        fwrite($this->stderr, $message . \PHP_EOL);
    }

    private static function version(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('shyim/mjml-php')) {
            return InstalledVersions::getPrettyVersion('shyim/mjml-php') ?? 'unknown';
        }

        return 'unknown';
    }
}
