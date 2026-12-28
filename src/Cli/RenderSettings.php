<?php

declare(strict_types=1);

namespace MjmlPHP\Cli;

use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;

/**
 * Collects render options by name, from the command line and from a .mjmlconfig file.
 *
 * @internal
 */
final class RenderSettings
{
    private const BOOLEANS = ['minify', 'beautify', 'keepComments', 'ignoreIncludes', 'printerSupport', 'sanitizeStyles', 'allowMixedSyntax'];

    private const STRINGS = ['language', 'dir', 'filePath'];

    private const OBJECTS = ['fonts', 'minifyOptions', 'juiceOptions', 'juicePreserveTags', 'templateSyntax'];

    private const LISTS = ['includePath', 'allowedUrlSchemes'];

    /** @var array<string, mixed> */
    private array $values = [];

    /** @return list<string> */
    public static function names(): array
    {
        return ['validationLevel', 'allowIncludes', ...self::BOOLEANS, ...self::STRINGS, ...self::OBJECTS, ...self::LISTS];
    }

    /**
     * @param mixed $value A string from the command line, or a value from the JSON of a config file
     *
     * @throws CliException
     */
    public function set(string $name, mixed $value): void
    {
        if ($name === 'allowIncludes') {
            $this->values['ignoreIncludes'] = !self::boolean($name, $value);

            return;
        }

        $this->values[$name] = match (true) {
            $name === 'validationLevel' => self::validationLevel($value),
            \in_array($name, self::BOOLEANS, true) => self::boolean($name, $value),
            \in_array($name, self::STRINGS, true) => self::string($name, $value),
            \in_array($name, self::OBJECTS, true) => self::object($name, $value),
            \in_array($name, self::LISTS, true) => self::list($name, $value),
            default => throw new CliException("Unknown option: {$name}. Known options: " . implode(', ', self::names()) . '.'),
        };
    }

    /**
     * Add entries to a list option.
     *
     * @throws CliException
     */
    public function add(string $name, mixed $value): void
    {
        $current = $this->values[$name] ?? [];
        $this->values[$name] = [...(\is_array($current) ? array_values($current) : []), ...self::list($name, $value)];
    }

    /** Use the options of another instance over the ones set here. */
    public function override(self $settings): void
    {
        $minifyOptions = $this->values['minifyOptions'] ?? [];
        $this->values = array_merge($this->values, $settings->values);

        // MJML merges these key by key
        if (\is_array($minifyOptions) && isset($settings->values['minifyOptions']) && \is_array($settings->values['minifyOptions'])) {
            $this->values['minifyOptions'] = array_merge($minifyOptions, $settings->values['minifyOptions']);
        }
    }

    public function ignoresIncludes(): bool
    {
        return ($this->values['ignoreIncludes'] ?? true) === true;
    }

    /** @param string|null $file The template to render, or null for standard input */
    public function toOptions(?string $file, ?ValidationLevel $validationLevel = null): MjmlOptions
    {
        $values = $this->values;
        $values['filePath'] ??= $file;
        if ($validationLevel !== null) {
            $values['validationLevel'] = $validationLevel;
        }

        return new MjmlOptions(...$values);
    }

    private static function validationLevel(mixed $value): ValidationLevel
    {
        $level = \is_string($value) ? ValidationLevel::tryFrom($value) : null;

        return $level ?? throw new CliException('Invalid validation level: ' . (\is_string($value) ? $value : get_debug_type($value)) . '. Expected strict, soft, or skip.');
    }

    private static function boolean(string $name, mixed $value): bool
    {
        return match ($value) {
            true, 'true', '1' => true,
            false, 'false', '0' => false,
            default => throw new CliException("Option {$name} must be true or false."),
        };
    }

    private static function string(string $name, mixed $value): string
    {
        return \is_string($value) ? $value : throw new CliException("Option {$name} must be a string.");
    }

    /** @return array<mixed> */
    private static function object(string $name, mixed $value): array
    {
        if (\is_string($value)) {
            $value = json_decode($value, true);
        }

        return \is_array($value) ? $value : throw new CliException("Failed to decode the JSON of option {$name}.");
    }

    /** @return list<string> */
    private static function list(string $name, mixed $value): array
    {
        if (\is_string($value)) {
            $value = str_starts_with(ltrim($value), '[') ? json_decode($value, true) : explode(',', $value);
        }
        if (!\is_array($value)) {
            throw new CliException("Option {$name} must be a list, separated by commas or as JSON.");
        }

        $list = [];
        foreach ($value as $item) {
            $item = self::string($name, $item);
            if ($item !== '') {
                $list[] = $item;
            }
        }

        return $list;
    }
}
