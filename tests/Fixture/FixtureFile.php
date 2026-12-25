<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Fixture;

use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;

final readonly class FixtureFile
{
    private const SUPPORTED_OPTIONS = [
        'validationLevel',
        'minify',
        'beautify',
        'keepComments',
        'language',
        'dir',
        'filePath',
        'ignoreIncludes',
        'includePath',
    ];

    /**
     * @param array<string, string> $sections
     */
    private function __construct(
        public string $path,
        public array $sections,
    ) {}

    public static function fromFile(string $path): self
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('Could not read fixture: ' . $path);
        }

        $sections = self::parseSections($content);

        return new self($path, $sections);
    }

    public function mjml(): string
    {
        return $this->requiredSection('MJML');
    }

    public function hasErrors(): bool
    {
        return isset($this->sections['ERRORS']);
    }

    public function hasException(): bool
    {
        return isset($this->sections['EXCEPTION']);
    }

    public function hasAssertions(): bool
    {
        foreach (['HTML', 'HTML-NOT', 'HTML-RAW', 'HTML-NOT-RAW', 'ERRORS', 'EXCEPTION'] as $section) {
            if (isset($this->sections[$section]) && trim($this->sections[$section]) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return class-string<\Throwable>
     */
    public function expectedExceptionClass(): string
    {
        $firstLine = $this->nonEmptyLines('EXCEPTION')[0] ?? '';
        $class = $firstLine !== '' && str_contains($firstLine, '\\') ? $firstLine : '\\' . $firstLine;

        if ($firstLine === '' || !class_exists($class) || !is_a($class, \Throwable::class, true)) {
            throw new \RuntimeException(sprintf(
                'Fixture %s has an invalid EXCEPTION section; expected a Throwable class name, got "%s".',
                $this->path,
                $firstLine,
            ));
        }

        return $class;
    }

    /**
     * @return list<string>
     */
    public function expectedExceptionMessages(): array
    {
        $lines = $this->nonEmptyLines('EXCEPTION');
        if ($lines === []) {
            return [];
        }

        $this->expectedExceptionClass();
        array_shift($lines);

        return $lines;
    }

    /**
     * @return list<string>
     */
    public function expectedHtmlFragments(): array
    {
        return $this->nonEmptyLines('HTML');
    }

    public function expectedRawHtmlFragment(): ?string
    {
        return $this->rawSection('HTML-RAW');
    }

    /**
     * @return list<string>
     */
    public function unexpectedHtmlFragments(): array
    {
        return $this->nonEmptyLines('HTML-NOT');
    }

    public function unexpectedRawHtmlFragment(): ?string
    {
        return $this->rawSection('HTML-NOT-RAW');
    }

    /**
     * @return list<string>
     */
    public function expectedErrors(): array
    {
        return $this->nonEmptyLines('ERRORS');
    }

    public function options(): MjmlOptions
    {
        $options = $this->parseOptions();
        $fixtureDir = dirname($this->path);

        $validationLevel = $options['validationLevel'] ?? ($this->hasErrors() ? 'strict' : 'skip');
        try {
            $validation = ValidationLevel::from($validationLevel);
        } catch (\ValueError) {
            throw new \RuntimeException(sprintf(
                'Fixture %s has an invalid validationLevel "%s".',
                $this->path,
                $validationLevel,
            ));
        }

        $filePath = $options['filePath'] ?? null;
        if ($filePath !== null && !$this->isAbsolutePath($filePath)) {
            $filePath = $fixtureDir . DIRECTORY_SEPARATOR . $filePath;
        }

        $includePath = null;
        if (isset($options['includePath'])) {
            $includePath = [];
            foreach (explode(',', $options['includePath']) as $path) {
                $path = trim($path);
                if ($path === '') {
                    continue;
                }
                $includePath[] = $this->isAbsolutePath($path)
                    ? $path
                    : $fixtureDir . DIRECTORY_SEPARATOR . $path;
            }
        }

        return new MjmlOptions(
            validationLevel: $validation,
            minify: $this->booleanOption($options, 'minify', false),
            beautify: $this->booleanOption($options, 'beautify', false),
            keepComments: $this->booleanOption($options, 'keepComments', true),
            language: $options['language'] ?? 'und',
            dir: $options['dir'] ?? 'auto',
            filePath: $filePath,
            ignoreIncludes: $this->booleanOption($options, 'ignoreIncludes', true),
            includePath: $includePath,
        );
    }

    /**
     * @param array<string, string> $options
     */
    private function booleanOption(array $options, string $key, bool $default): bool
    {
        if (!isset($options[$key])) {
            return $default;
        }

        return match ($options[$key]) {
            'true' => true,
            'false' => false,
            default => throw new \RuntimeException(sprintf(
                'Fixture %s option "%s" must be "true" or "false", got "%s".',
                $this->path,
                $key,
                $options[$key],
            )),
        };
    }

    private function requiredSection(string $name): string
    {
        if (!isset($this->sections[$name])) {
            throw new \RuntimeException(sprintf('Fixture %s is missing --%s-- section.', $this->path, $name));
        }

        return trim($this->sections[$name]);
    }

    /**
     * @return array<string, string>
     */
    private static function parseSections(string $content): array
    {
        $lines = preg_split('/\R/', $content);
        if ($lines === false) {
            return [];
        }

        $sections = [];
        $current = null;
        $buffer = [];

        foreach ($lines as $line) {
            if (preg_match('/^--([A-Z0-9_-]+)--\s*$/', $line, $matches)) {
                if ($current !== null) {
                    $sections[$current] = implode("\n", $buffer);
                }

                $current = $matches[1];
                $buffer = [];
                continue;
            }

            if ($current !== null) {
                $buffer[] = $line;
            }
        }

        if ($current !== null) {
            $sections[$current] = implode("\n", $buffer);
        }

        return $sections;
    }

    /**
     * @return list<string>
     */
    private function nonEmptyLines(string $section): array
    {
        if (!isset($this->sections[$section])) {
            return [];
        }

        $lines = preg_split('/\R/', $this->sections[$section]);
        if ($lines === false) {
            return [];
        }

        $result = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $result[] = $line;
            }
        }

        return $result;
    }

    private function rawSection(string $section): ?string
    {
        if (!isset($this->sections[$section])) {
            return null;
        }

        return rtrim($this->sections[$section], "\r\n");
    }

    /**
     * @return array<string, string>
     */
    private function parseOptions(): array
    {
        if (!isset($this->sections['OPTIONS'])) {
            return [];
        }

        $options = [];
        foreach ($this->nonEmptyLines('OPTIONS') as $line) {
            [$key, $value] = array_pad(explode(':', $line, 2), 2, '');
            $key = trim($key);
            if (!\in_array($key, self::SUPPORTED_OPTIONS, true)) {
                throw new \RuntimeException(sprintf(
                    'Fixture %s has unknown option "%s". Supported options: %s.',
                    $this->path,
                    $key,
                    implode(', ', self::SUPPORTED_OPTIONS),
                ));
            }

            $options[$key] = trim($value);
        }

        return $options;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('/^[a-zA-Z]:/', $path) === 1;
    }
}
