<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Dev dependencies install polyfills that would otherwise hide a missing extension.
 */
final class ComposerRequirementsTest extends TestCase
{
    /** Extensions that cannot be disabled when building PHP 8.2+. */
    private const ALWAYS_AVAILABLE = ['core', 'date', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard'];

    public function testExtensionsBehindUsedFunctionsAreDeclared(): void
    {
        $root = \dirname(__DIR__, 2);
        /** @var array{require: array<string, string>} $composer */
        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        $missing = [];

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            preg_match_all('/(?<![>:\w$])\\\\?([a-z_][a-z0-9_]*)\s*\(/i', (string) file_get_contents($file->getPathname()), $matches);

            foreach (array_unique($matches[1]) as $function) {
                if (!\function_exists($function)) {
                    continue;
                }

                $extension = (new \ReflectionFunction($function))->getExtensionName();
                if ($extension === false || \in_array(strtolower($extension), self::ALWAYS_AVAILABLE, true)) {
                    continue;
                }

                if (!isset($composer['require']['ext-' . strtolower($extension)])) {
                    $missing["{$function}() needs ext-" . strtolower($extension)] = $file->getFilename();
                }
            }
        }

        self::assertSame([], $missing);
    }
}
