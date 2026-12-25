<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

/**
 * Internal AST node used by the parser and renderer.
 *
 * @internal Exposed through MjmlResult::$ast for debugging only; the shape
 *           is not part of the public API and may change without notice.
 */
final class Node
{
    /**
     * @param array<string, string> $attributes
     * @param list<Node> $children
     * @param list<array{type: string, params: array<string, string>}> $errors Parser-level errors (e.g. failed mj-include)
     */
    public function __construct(
        public readonly string $tagName,
        public array $attributes = [],
        public array $children = [],
        public string $content = '',
        public readonly int $line = 0,
        public readonly ?string $file = null,
        public ?Node $parent = null,
        public array $errors = [],
        public readonly bool $isComment = false,
    ) {}

    /**
     * Create a deep copy of this node tree. Parent pointers are rebound to the
     * cloned nodes so the copy is fully independent of the original.
     */
    public function cloneTree(): self
    {
        $copy = new self(
            tagName: $this->tagName,
            attributes: $this->attributes,
            content: $this->content,
            line: $this->line,
            file: $this->file,
            errors: $this->errors,
            isComment: $this->isComment,
        );

        foreach ($this->children as $child) {
            $childCopy = $child->cloneTree();
            $childCopy->parent = $copy;
            $copy->children[] = $childCopy;
        }

        return $copy;
    }

    public function hasAttribute(string $name): bool
    {
        return isset($this->attributes[$name]);
    }

    public function getAttribute(string $name, ?string $default = null): ?string
    {
        return $this->attributes[$name] ?? $default;
    }

    /**
     * Find the first child node with the given tag name.
     */
    public function findFirstByTag(string $tagName): ?self
    {
        foreach ($this->children as $child) {
            if ($child->tagName === $tagName) {
                return $child;
            }
        }

        return null;
    }

    /**
     * Find all children with the given tag name (non-recursive).
     *
     * @return list<Node>
     */
    public function findByTag(string $tagName): array
    {
        $results = [];

        foreach ($this->children as $child) {
            if ($child->tagName === $tagName) {
                $results[] = $child;
            }
        }

        return $results;
    }
}
