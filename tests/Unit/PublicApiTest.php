<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Keeps the @api / @internal markers complete and consistent.
 */
final class PublicApiTest extends TestCase
{
    public function testEveryClassIsMarkedEitherApiOrInternal(): void
    {
        $unmarked = [];

        foreach (self::classes() as $class) {
            if (self::isApi($class) === self::isInternal($class)) {
                $unmarked[] = $class->getName();
            }
        }

        self::assertSame([], $unmarked, 'Mark each class with exactly one of @api or @internal.');
    }

    public function testApiSignaturesDoNotExposeInternalClasses(): void
    {
        $leaks = [];

        foreach (self::classes() as $class) {
            if (!self::isApi($class)) {
                continue;
            }

            foreach (self::exposedTypes($class) as $member => $types) {
                foreach ($types as $type) {
                    if (str_starts_with($type, 'MjmlPHP\\') && class_exists($type) && self::isInternal(new \ReflectionClass($type))) {
                        $leaks[] = "{$class->getName()}::{$member} exposes {$type}";
                    }
                }
            }
        }

        self::assertSame([], $leaks);
    }

    /** @return list<\ReflectionClass<object>> */
    private static function classes(): array
    {
        $src = \dirname(__DIR__, 2) . '/src/';
        $classes = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            /** @var class-string $name */
            $name = 'MjmlPHP\\' . str_replace('/', '\\', substr($file->getPathname(), \strlen($src), -4));
            $classes[] = new \ReflectionClass($name);
        }

        self::assertNotEmpty($classes);

        return $classes;
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return array<string, list<string>> Member name => type names in its signature
     */
    private static function exposedTypes(\ReflectionClass $class): array
    {
        $exposed = [];

        foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_PROTECTED) as $method) {
            if (self::isInternal($method)) {
                continue;
            }

            $types = self::typeNames($method->getReturnType());
            foreach ($method->getParameters() as $parameter) {
                array_push($types, ...self::typeNames($parameter->getType()));
            }
            $exposed[$method->getName() . '()'] = $types;
        }

        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC | \ReflectionProperty::IS_PROTECTED) as $property) {
            $exposed['$' . $property->getName()] = self::typeNames($property->getType());
        }

        return $exposed;
    }

    /** @return list<string> */
    private static function typeNames(?\ReflectionType $type): array
    {
        if ($type instanceof \ReflectionNamedType) {
            return [$type->getName()];
        }

        if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
            return array_merge(...array_map(self::typeNames(...), $type->getTypes()));
        }

        return [];
    }

    /** @param \ReflectionClass<object> $class */
    private static function isApi(\ReflectionClass $class): bool
    {
        return preg_match('/^\s*\* @api\b/m', (string) $class->getDocComment()) === 1;
    }

    /** @param \ReflectionClass<object>|\ReflectionMethod $reflection */
    private static function isInternal(\ReflectionClass|\ReflectionMethod $reflection): bool
    {
        return preg_match('/^\s*\* @internal\b/m', (string) $reflection->getDocComment()) === 1;
    }
}
