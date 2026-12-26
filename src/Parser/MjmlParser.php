<?php

declare(strict_types=1);

namespace MjmlPHP\Parser;

use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\MjmlOptions;

final class MjmlParser
{
    /** Placeholder used to keep entity references literal across DOMDocument::loadXML. */
    private const ENTITY_SENTINEL = "\u{E000}";

    /** @var list<string> Stack for circular include detection */
    private array $includeStack = [];

    /** @var list<Node> Accumulated CSS includes to be added to mj-head */
    private array $cssIncludes = [];

    private LibXmlErrorCollector $libxmlErrors;

    private readonly bool $ignoreIncludes;

    private readonly bool $keepComments;

    private readonly IncludeResolver $includeResolver;

    public function __construct(
        private readonly ComponentRegistry $registry,
        ?MjmlOptions $options = null,
    ) {
        $this->ignoreIncludes = ($options !== null) ? $options->ignoreIncludes : true;
        $this->keepComments = ($options !== null) ? $options->keepComments : true;
        $this->libxmlErrors = new LibXmlErrorCollector();
        $this->includeResolver = new IncludeResolver($options);
    }

    /**
     * Parse an MJML string into a Node tree.
     */
    public function parse(string $mjml, ?string $filePath = null): Node
    {
        $this->includeStack = [];
        $this->cssIncludes = [];
        $this->libxmlErrors = new LibXmlErrorCollector();

        // Empty / whitespace-only input: return an empty <mjml/> tree rather
        // than triggering DOMDocument::loadXML's ValueError on empty source.
        if (trim($mjml) === '') {
            return new Node(tagName: 'mjml', file: $filePath);
        }

        // Pre-process: extract ending tag content before XML parsing.
        // MJML authors write raw "&" in URLs. Escape those after extraction so
        // loadXML() keeps the rest of the document instead of rejecting it.
        $mjml = EndingTagExtractor::extract($mjml, $this->registry);
        $mjml = $this->protectEntities($mjml);
        $mjml = $this->escapeBareAmpersands($mjml);

        // Suppress XML errors and handle them ourselves.
        //
        // Safety notes for libxml usage in this method and parseIncludeContent():
        // - LIBXML_NONET disables network access for external DTDs / entities.
        // - PHP 8 (with libxml >= 2.9) does not resolve external entities by
        //   default, so XXE is not exploitable through this parser. We do not
        //   call libxml_disable_entity_loader() (deprecated since PHP 8).
        $collector = $this->libxmlErrors;
        $collector->start();

        $doc = new \DOMDocument();
        $doc->loadXML($mjml, \LIBXML_NONET | \LIBXML_NOWARNING);

        $collector->collect(restorePrevious: true);
        $this->assertReadable($filePath);

        $this->restoreEntities($doc);

        $root = $doc->documentElement;

        if ($root === null) {
            return new Node(tagName: 'mjml', file: $filePath);
        }

        $node = $this->domToNode($root, $filePath);

        // Merge accumulated CSS includes into mj-head
        if ($this->cssIncludes !== []) {
            $this->mergeCssIncludes($node);
        }

        return $node;
    }

    /**
     * Convert a DOMElement to our Node tree.
     *
     * Note: mutates $this->cssIncludes when nested mj-include tags
     * contribute CSS/MJML head children.
     *
     * @phpstan-impure
     */
    private function domToNode(\DOMElement $element, ?string $filePath): Node
    {
        $attributes = [];
        foreach ($element->attributes ?? [] as $attr) {
            /** @var \DOMAttr $attr */
            $attributes[$attr->name] = $attr->value;
        }

        // Check for ending tag content stored as special attribute
        $content = '';
        if (isset($attributes['__mjml_content__'])) {
            $content = base64_decode($attributes['__mjml_content__']);
            unset($attributes['__mjml_content__']);
        }

        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                // Handle mj-include
                if ($child->tagName === 'mj-include') {
                    $includedChildren = $this->handleInclude($child, $filePath);
                    if ($includedChildren !== null) {
                        foreach ($includedChildren as $includedChild) {
                            $children[] = $includedChild;
                        }
                    }
                    continue;
                }

                $children[] = $this->domToNode($child, $filePath);
            } elseif ($child instanceof \DOMText && trim($child->textContent) !== '') {
                // Text content outside of ending tags
                if ($content === '') {
                    $content = $child->textContent;
                }
            } elseif ($child instanceof \DOMComment && $this->keepComments) {
                $children[] = new Node(
                    tagName: 'mj-raw',
                    content: '<!--' . $child->textContent . '-->',
                    line: $child->getLineNo(),
                    file: $filePath,
                    isComment: true,
                );
            }
        }

        $node = new Node(
            tagName: $element->tagName,
            attributes: $attributes,
            children: $children,
            content: $content,
            line: $element->getLineNo(),
            file: $filePath,
        );

        // Set parent references
        foreach ($children as $child) {
            $child->parent = $node;
        }

        return $node;
    }

    /**
     * Handle mj-include elements by loading and parsing the referenced file.
     *
     * Returns an array of child Nodes to be inserted in place of the include,
     * or null if the include should be ignored.
     *
     * @return list<Node>|null
     */
    private function handleInclude(\DOMElement $element, ?string $currentFile): ?array
    {
        // If includes are ignored, skip entirely (no denial comment either)
        if ($this->ignoreIncludes) {
            return null;
        }

        $path = $element->getAttribute('path');

        if ($path === '') {
            return null;
        }

        $type = $element->getAttribute('type');
        $line = $element->getLineNo();

        // CSS and HTML includes are handled differently
        if ($type === 'css' || $type === 'html') {
            return $this->handleCssHtmlInclude(
                $path,
                $type,
                $element->getAttribute('css-inline') === 'inline',
                $currentFile,
                $line,
            );
        }

        // MJML include (default type)
        return $this->handleMjmlInclude($path, $currentFile, $line);
    }

    /**
     * Handle CSS or HTML file includes.
     *
     * @return list<Node>
     */
    private function handleCssHtmlInclude(string $path, string $type, bool $cssInline, ?string $currentFile, int $line = 0): array
    {
        $absolutePath = $this->includeResolver->resolve($path, $currentFile);

        if ($absolutePath === null) {
            return [new Node(tagName: 'mj-raw', content: '<!-- mj-include denied -->', file: $currentFile, line: $line)];
        }

        $fileContent = $this->includeResolver->read($absolutePath);

        if ($fileContent === null) {
            return [new Node(
                tagName: 'mj-raw',
                content: "<!-- mj-include fails to read file : {$path} at {$absolutePath} -->",
                file: $currentFile,
                line: $line,
                errors: [
                    ['type' => 'include', 'params' => ['file' => $path, 'partialPath' => $absolutePath]],
                ],
            )];
        }

        if ($type === 'html') {
            return [new Node(tagName: 'mj-raw', content: $fileContent, file: $absolutePath)];
        }

        // CSS includes are added to mj-head as mj-style
        $attributes = $cssInline ? ['inline' => 'inline'] : [];
        $this->cssIncludes[] = new Node(
            tagName: 'mj-style',
            attributes: $attributes,
            content: $fileContent,
            file: $absolutePath,
        );

        // CSS includes don't produce inline children
        return [];
    }

    /**
     * Handle MJML file includes.
     *
     * Reads the included file, parses it, and merges body children
     * into the current tree (matching JS behavior).
     *
     * @return list<Node>|null
     */
    private function handleMjmlInclude(string $path, ?string $currentFile, int $line = 0): ?array
    {
        $absolutePath = $this->includeResolver->resolve($path, $currentFile);

        if ($absolutePath === null) {
            return [new Node(tagName: 'mj-raw', content: '<!-- mj-include denied -->', file: $currentFile, line: $line)];
        }

        // Circular include detection
        if (\in_array($absolutePath, $this->includeStack, true)) {
            throw new ParseException("Circular inclusion detected on file : {$absolutePath}");
        }

        $this->includeStack[] = $absolutePath;

        $fileContent = $this->includeResolver->read($absolutePath);

        if ($fileContent === null) {
            array_pop($this->includeStack);
            return [new Node(
                tagName: 'mj-raw',
                content: "<!-- mj-include fails to read file : {$path} at {$absolutePath} -->",
                file: $currentFile,
                line: $line,
                errors: [
                    ['type' => 'include', 'params' => ['file' => $path, 'partialPath' => $absolutePath]],
                ],
            )];
        }

        // If content doesn't have <mjml> wrapper, add one
        if (stripos($fileContent, '<mjml>') === false) {
            $fileContent = "<mjml><mj-body>{$fileContent}</mj-body></mjml>";
        }

        // Parse the included MJML (recursive — handles nested includes)
        $includedRoot = $this->parseIncludeContent($fileContent, $absolutePath);

        array_pop($this->includeStack);

        if ($includedRoot->tagName !== 'mjml') {
            return null;
        }

        // Merge body children into current position
        $body = $includedRoot->findFirstByTag('mj-body');
        $resultChildren = [];

        if ($body !== null) {
            foreach ($body->children as $child) {
                $resultChildren[] = $child;
            }
        }

        // Merge head children into root mj-head (will be added later via cssIncludes)
        $head = $includedRoot->findFirstByTag('mj-head');
        if ($head !== null) {
            foreach ($head->children as $child) {
                $this->cssIncludes[] = $child;
            }
        }

        return $resultChildren !== [] ? $resultChildren : null;
    }

    /**
     * Parse included MJML content (handles recursive includes via domToNode).
     */
    private function parseIncludeContent(string $mjml, string $filePath): Node
    {
        $mjml = EndingTagExtractor::extract($mjml, $this->registry);
        $mjml = $this->protectEntities($mjml);
        $mjml = $this->escapeBareAmpersands($mjml);

        $collector = $this->libxmlErrors;
        $collector->start();

        $doc = new \DOMDocument();
        $doc->loadXML($mjml, \LIBXML_NONET | \LIBXML_NOWARNING);

        $collector->collect();
        $this->assertReadable($filePath);

        $this->restoreEntities($doc);

        $root = $doc->documentElement;

        if ($root === null) {
            return new Node(tagName: 'mjml', file: $filePath);
        }

        return $this->domToNode($root, $filePath);
    }

    /**
     * Keep entity references in attributes/text literal (matching the JS
     * parser), so "&amp;" stays "&amp;" while a bare "&" stays "&".
     */
    private function protectEntities(string $mjml): string
    {
        $parts = preg_split(
            '/(<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>)/',
            $mjml,
            -1,
            \PREG_SPLIT_DELIM_CAPTURE,
        );

        if ($parts === false) {
            return $mjml;
        }

        $out = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $part = preg_replace(
                    '/&(?=(?:[A-Za-z][A-Za-z0-9]+|#[0-9]+|#x[0-9A-Fa-f]+);)/',
                    self::ENTITY_SENTINEL,
                    $part,
                ) ?? $part;
            }
            $out .= $part;
        }

        return $out;
    }

    private function restoreEntities(\DOMDocument $doc): void
    {
        $walk = static function (\DOMNode $node) use (&$walk): void {
            if ($node instanceof \DOMElement) {
                foreach ($node->attributes ?? [] as $attr) {
                    /** @var \DOMAttr $attr */
                    if (str_contains($attr->value, self::ENTITY_SENTINEL)) {
                        $node->setAttribute($attr->name, str_replace(self::ENTITY_SENTINEL, '&', $attr->value));
                    }
                }
            } elseif ($node instanceof \DOMText) {
                if (str_contains($node->nodeValue ?? '', self::ENTITY_SENTINEL)) {
                    $node->nodeValue = str_replace(self::ENTITY_SENTINEL, '&', $node->nodeValue ?? '');
                }
            }

            foreach ($node->childNodes as $child) {
                $walk($child);
            }
        };

        $walk($doc);
    }

    /**
     * MJML is not strict XML: query strings use a raw "&". libxml treats that as
     * an entity reference and, on failure, drops the whole document. Named,
     * decimal and hexadecimal entities are left untouched. Comments and CDATA
     * may contain a literal "&", so they are skipped.
     */
    private function escapeBareAmpersands(string $mjml): string
    {
        $parts = preg_split(
            '/(<!--[\s\S]*?-->|<!\[CDATA\[[\s\S]*?\]\]>)/',
            $mjml,
            -1,
            \PREG_SPLIT_DELIM_CAPTURE,
        );

        if ($parts === false) {
            return $this->replaceBareAmpersands($mjml);
        }

        $escaped = '';
        foreach ($parts as $index => $part) {
            $escaped .= $index % 2 === 0 ? $this->replaceBareAmpersands($part) : $part;
        }

        return $escaped;
    }

    private function replaceBareAmpersands(string $value): string
    {
        return preg_replace(
            '/&(?!(?:[A-Za-z][A-Za-z0-9]+|#[0-9]+|#x[0-9A-Fa-f]+);)/',
            '&amp;',
            $value,
        ) ?? $value;
    }

    /**
     * A fatal libxml error leaves no usable tree, so rendering on would produce an empty email.
     *
     * @throws ParseException
     */
    private function assertReadable(?string $filePath): void
    {
        if (!$this->libxmlErrors->hasFatalErrors()) {
            return;
        }

        $source = $filePath !== null ? " in {$filePath}" : '';

        throw new ParseException(
            "Malformed MJML{$source}: " . implode('; ', $this->libxmlErrors->getErrorMessages()),
        );
    }

    /**
     * Merge accumulated CSS includes into the mj-head node.
     *
     * If no mj-head exists, create one.
     */
    private function mergeCssIncludes(Node $root): void
    {
        if ($this->cssIncludes === []) {
            return;
        }

        $head = $root->findFirstByTag('mj-head');

        if ($head === null) {
            // Create mj-head and add it as a child of mjml
            $head = new Node(tagName: 'mj-head', file: $root->file);
            $head->parent = $root;
            $root->children[] = $head;
        }

        foreach ($this->cssIncludes as $cssNode) {
            $cssNode->parent = $head;
            $head->children[] = $cssNode;
        }
    }

    public function getLibxmlErrors(): LibXmlErrorCollector
    {
        return $this->libxmlErrors;
    }
}
