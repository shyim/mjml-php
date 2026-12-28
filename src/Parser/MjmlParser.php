<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\MjmlOptions;

/**
 * @internal
 */
final class MjmlParser
{
    /** Elements without content or an end tag. */
    private const VOID_ELEMENTS = [
        'area', 'base', 'basefont', 'br', 'col', 'command', 'embed', 'frame', 'hr', 'img', 'input',
        'isindex', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** @var list<string> Stack for circular include detection */
    private array $includeStack = [];

    private readonly bool $ignoreIncludes;

    private readonly bool $keepComments;

    private readonly IncludeResolver $includeResolver;

    public function __construct(
        private readonly ComponentRegistry $registry,
        ?MjmlOptions $options = null,
    ) {
        $this->ignoreIncludes = ($options !== null) ? $options->ignoreIncludes : true;
        $this->keepComments = ($options !== null) ? $options->keepComments : true;
        $this->includeResolver = new IncludeResolver($options);
    }

    /**
     * Parse an MJML string into a Node tree.
     *
     * Reads broken markup the way MJML does instead of rejecting it: missing
     * end tags are added, and extra ones are ignored.
     *
     * @throws ParseException If includes are circular.
     */
    public function parse(string $mjml, ?string $filePath = null): Node
    {
        $this->includeStack = [];

        return $this->parseMarkup($mjml, $filePath);
    }

    private function parseMarkup(string $mjml, ?string $filePath): Node
    {
        $reader = new MarkupReader($mjml);
        $root = null;

        /** @var list<array{string, Node|null}> $open Open elements; an mj-include has no node */
        $open = [];
        /** @var list<Node> $cssIncludes */
        $cssIncludes = [];

        while (($token = $reader->next()) !== null) {
            $current = self::currentNode($open);

            if ($token['type'] === 'close') {
                $names = array_column($open, 0);
                $index = array_search($token['name'], array_reverse($names, true), true);
                if ($index !== false) {
                    $open = \array_slice($open, 0, $index);
                }
                continue;
            }

            if ($token['type'] === 'text') {
                if ($current !== null && trim($token['text']) !== '') {
                    $current->content = trim($current->content . trim($token['text']));
                }
                continue;
            }

            if ($token['type'] === 'comment') {
                if ($current !== null && $this->keepComments) {
                    self::append($current, new Node(
                        tagName: 'mj-raw',
                        content: '<!--' . $token['text'] . '-->',
                        line: $token['line'],
                        file: $filePath,
                        isComment: true,
                    ));
                }
                continue;
            }

            ['name' => $name, 'attributes' => $attributes, 'line' => $line] = $token;
            $isClosed = $token['selfClosing'] || \in_array($name, self::VOID_ELEMENTS, true);

            if ($name === 'mj-include') {
                if ($root !== null && $current !== null) {
                    $this->handleInclude($attributes, $line, $filePath, $current, $root, $cssIncludes);
                }
                if (!$isClosed) {
                    $open[] = [$name, null];
                }
                continue;
            }

            $node = new Node(tagName: $name, attributes: $attributes, line: $line, file: $filePath);
            if ($current !== null) {
                self::append($current, $node);
            } elseif ($root === null || $root->tagName !== 'mjml') {
                $root = $node;
            } else {
                // Markup after </mjml> has no place in the email.
                continue;
            }

            if ($isClosed) {
                continue;
            }

            if ($this->registry->isEndingTag($name)) {
                $content = $reader->readContent($name, array_column($open, 0));
                $node->content = trim($content) === '' ? '' : $content;
                continue;
            }

            $open[] = [$name, $node];
        }

        $root ??= new Node(tagName: 'mjml', file: $filePath);
        if ($cssIncludes !== []) {
            $head = self::headOf($root);
            foreach ($cssIncludes as $style) {
                self::append($head, $style);
            }
        }

        return $root;
    }

    /**
     * @param list<array{string, Node|null}> $open
     */
    private static function currentNode(array $open): ?Node
    {
        for ($index = \count($open) - 1; $index >= 0; $index--) {
            if ($open[$index][1] !== null) {
                return $open[$index][1];
            }
        }

        return null;
    }

    private static function append(Node $parent, Node $child): void
    {
        $child->parent = $parent;
        $parent->children[] = $child;
    }

    /**
     * The mj-head of the document, which is created if there is none.
     */
    private static function headOf(Node $root): Node
    {
        $head = $root->findFirstByTag('mj-head');
        if ($head === null) {
            $head = new Node(tagName: 'mj-head', file: $root->file);
            self::append($root, $head);
        }

        return $head;
    }

    /**
     * Load the file of an mj-include and add its nodes at the current position.
     *
     * @param array<string, string> $attributes
     * @param list<Node> $cssIncludes Receives styles, which belong at the end of mj-head
     */
    private function handleInclude(array $attributes, int $line, ?string $currentFile, Node $current, Node $root, array &$cssIncludes): void
    {
        $path = $attributes['path'] ?? '';
        if ($this->ignoreIncludes || $path === '') {
            return;
        }

        $type = $attributes['type'] ?? '';
        if ($type === 'css' || $type === 'html') {
            $node = $this->includeCssOrHtml($path, $type, ($attributes['css-inline'] ?? '') === 'inline', $currentFile, $line);
            if ($node->tagName === 'mj-style') {
                $cssIncludes[] = $node;
            } else {
                self::append($current, $node);
            }

            return;
        }

        $this->includeMjml($path, $currentFile, $line, $current, $root);
    }

    /**
     * Handle CSS or HTML file includes.
     */
    private function includeCssOrHtml(string $path, string $type, bool $cssInline, ?string $currentFile, int $line): Node
    {
        $absolutePath = $this->includeResolver->resolve($path, $currentFile);

        if ($absolutePath === null) {
            return self::deniedInclude($currentFile, $line);
        }

        $fileContent = $this->includeResolver->read($absolutePath);

        if ($fileContent === null) {
            return self::unreadableInclude($path, $absolutePath, $currentFile, $line);
        }

        if ($type === 'html') {
            return new Node(tagName: 'mj-raw', content: $fileContent, file: $absolutePath);
        }

        return new Node(
            tagName: 'mj-style',
            attributes: $cssInline ? ['inline' => 'inline'] : [],
            content: $fileContent,
            file: $absolutePath,
        );
    }

    /**
     * Handle MJML file includes: the body goes to the current position, and
     * the head to the end of what mj-head holds so far.
     *
     * @throws ParseException If the file includes itself.
     */
    private function includeMjml(string $path, ?string $currentFile, int $line, Node $current, Node $root): void
    {
        $absolutePath = $this->includeResolver->resolve($path, $currentFile);

        if ($absolutePath === null) {
            self::append($current, self::deniedInclude($currentFile, $line));
            return;
        }

        if (\in_array($absolutePath, $this->includeStack, true)) {
            throw new ParseException("Circular inclusion detected on file : {$absolutePath}");
        }

        $fileContent = $this->includeResolver->read($absolutePath);

        if ($fileContent === null) {
            self::append($current, self::unreadableInclude($path, $absolutePath, $currentFile, $line));
            return;
        }

        // If content doesn't have <mjml> wrapper, add one
        if (preg_match('/<mjml[\s>]/i', $fileContent) !== 1) {
            $fileContent = "<mjml><mj-body>{$fileContent}</mj-body></mjml>";
        }

        $this->includeStack[] = $absolutePath;
        $included = $this->parseMarkup($fileContent, $absolutePath);
        array_pop($this->includeStack);

        if ($included->tagName !== 'mjml') {
            return;
        }

        foreach ($included->findFirstByTag('mj-body')->children ?? [] as $child) {
            self::append($current, $child);
        }

        $includedHead = $included->findFirstByTag('mj-head');
        if ($includedHead !== null) {
            $head = self::headOf($root);
            foreach ($includedHead->children as $child) {
                self::append($head, $child);
            }
        }
    }

    private static function deniedInclude(?string $file, int $line): Node
    {
        return new Node(tagName: 'mj-raw', content: '<!-- mj-include denied -->', file: $file, line: $line);
    }

    private static function unreadableInclude(string $path, string $absolutePath, ?string $file, int $line): Node
    {
        return new Node(
            tagName: 'mj-raw',
            content: "<!-- mj-include fails to read file : {$path} at {$absolutePath} -->",
            file: $file,
            line: $line,
            errors: [
                ['type' => 'include', 'params' => ['file' => $path, 'partialPath' => $absolutePath]],
            ],
        );
    }
}
