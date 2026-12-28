<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

use MjmlPHP\MjmlOptions;

/**
 * @internal
 */
final class IncludeResolver
{
    /** @var list<string> */
    private readonly array $includePath;

    private readonly string $cwd;

    public function __construct(?MjmlOptions $options = null)
    {
        $this->includePath = $options->includePath ?? [];
        // Determine working directory for path resolution
        $filePath = $options?->filePath;
        if ($filePath !== null && $filePath !== '') {
            if (is_dir($filePath)) {
                $this->cwd = realpath($filePath) ?: $filePath;
            } elseif (is_file($filePath)) {
                $this->cwd = dirname(realpath($filePath) ?: $filePath);
            } else {
                $this->cwd = $this->directoryForUnresolvedPath($filePath);
            }
        } else {
            $this->cwd = getcwd() ?: '.';
        }
    }

    public function resolve(string $path, ?string $currentFile): ?string
    {
        $decoded = $this->fullyDecode($path);
        if (!$this->isPathSafe($decoded)) {
            return null;
        }

        $absolutePath = $this->resolvePath($decoded, $currentFile);

        return $this->isPathAllowed($absolutePath) ? $absolutePath : null;
    }

    /**
     * Fully decode URL-encoded strings (handles double/triple encodings).
     */
    private function fullyDecode(string $input): string
    {
        $result = $input;
        for ($i = 0; $i < 10; $i++) {
            $decoded = rawurldecode($result);
            if ($decoded === $result) {
                break;
            }
            $result = $decoded;
        }

        return $result;
    }

    /**
     * Check if a path is safe (no null bytes, no absolute paths, no UNC paths, no drive letters).
     */
    private function isPathSafe(string $path): bool
    {
        // Null bytes
        if (str_contains($path, "\0")) {
            return false;
        }

        // Absolute Unix paths
        if (str_starts_with($path, '/')) {
            return false;
        }

        // Windows drive letters
        if (preg_match('/^[a-zA-Z]:/', $path)) {
            return false;
        }

        // UNC paths
        if (str_starts_with($path, '\\\\') || str_starts_with($path, '//')) {
            return false;
        }

        return true;
    }

    /**
     * Resolve a relative path against the current working directory.
     */
    private function resolvePath(string $path, ?string $currentFile): string
    {
        $base = $this->cwd;

        // If we have a current file, resolve against its directory.
        // When filePath is a directory (JS-compatible usage), resolve against that directory directly.
        if ($currentFile !== null) {
            $resolved = realpath($currentFile);
            if ($resolved !== false) {
                $base = is_dir($resolved) ? $resolved : dirname($resolved);
            } else {
                $base = $this->directoryForUnresolvedPath($currentFile);
            }
        }

        return $this->normalizePath(rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path));
    }

    // Virtual include roots cannot be resolved with realpath().
    private function normalizePath(string $path): string
    {
        $path = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);
        $isAbsolute = str_starts_with($path, DIRECTORY_SEPARATOR);
        $segments = [];

        foreach (explode(DIRECTORY_SEPARATOR, $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments !== [] && end($segments) !== '..') {
                    array_pop($segments);
                    continue;
                }

                if (!$isAbsolute) {
                    $segments[] = $segment;
                }

                continue;
            }

            $segments[] = $segment;
        }

        $normalized = implode(DIRECTORY_SEPARATOR, $segments);

        if ($isAbsolute) {
            return DIRECTORY_SEPARATOR . $normalized;
        }

        return $normalized === '' ? '.' : $normalized;
    }

    // Extensionless paths are directory-like roots, even before they exist.
    private function directoryForUnresolvedPath(string $path): string
    {
        $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);

        if (str_ends_with($normalized, DIRECTORY_SEPARATOR) || pathinfo($normalized, PATHINFO_EXTENSION) === '') {
            return rtrim($normalized, DIRECTORY_SEPARATOR);
        }

        $directory = dirname($normalized);

        return $directory === '' ? '.' : $directory;
    }

    /**
     * Check if an absolute path is within the allowed roots (cwd + includePath).
     */
    private function isPathAllowed(string $absolutePath): bool
    {
        $realTarget = realpath($absolutePath);

        if ($realTarget === false) {
            // File doesn't exist yet — still check path doesn't escape roots
            $realTarget = $absolutePath;
        }

        $roots = [realpath($this->cwd) ?: $this->cwd];

        foreach ($this->includePath as $extraPath) {
            $realExtra = realpath($extraPath);
            if ($realExtra !== false) {
                $roots[] = $realExtra;
            }
        }

        foreach ($roots as $root) {
            if ($this->isSubPath($root, $realTarget)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if target is within the root directory (no path traversal).
     */
    private function isSubPath(string $root, string $target): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $target = rtrim($target, DIRECTORY_SEPARATOR);

        // Target must start with root path
        if (!str_starts_with($target, $root . DIRECTORY_SEPARATOR) && $target !== $root) {
            return false;
        }

        // Ensure no path traversal after the root prefix
        if (str_starts_with($target, $root . DIRECTORY_SEPARATOR)) {
            $relative = substr($target, strlen($root) + 1);
            if (str_contains($relative, '..')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Read file contents with error handling.
     */
    public function read(string $path): ?string
    {
        $real = realpath($path);

        if ($real === false || !is_file($real) || !is_readable($real)) {
            return null;
        }

        $content = file_get_contents($real);

        return $content !== false ? $content : null;
    }
}
