<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

/**
 * A parsed MJML element.
 *
 * Passed to components, pipeline hooks, validation rules and caches, and
 * returned as MjmlResult::$ast. Use named arguments when constructing one.
 *
 * @api
 */
final class Node
{
    /**
     * @param array<string, string> $attributes
     * @param list<Node> $children
     * @param list<array{type: string, params: array<string, string>}> $errors Parser-level errors (e.g. failed mj-include)
     * @param array<string, string> $inheritedAttributes @internal Values passed down by the parent component; they rank below mj-attributes and mj-class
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
        public readonly array $inheritedAttributes = [],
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
            inheritedAttributes: $this->inheritedAttributes,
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
