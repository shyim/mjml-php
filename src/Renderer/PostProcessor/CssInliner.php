<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * Moves CSS rules into style attributes the way juice does, which MJML uses.
 *
 * @internal
 */
final class CssInliner
{
    /** The options this class supports. */
    public const OPTIONS = [
        'applyStyleTags',
        'removeStyleTags',
        'inlinePseudoElements',
        'insertPreservedExtraCss',
        'preserveMediaQueries',
        'preserveFontFaces',
        'preserveKeyFrames',
        'preservePseudos',
        'preserveImportant',
        'resolveCSSVariables',
        'applyWidthAttributes',
        'applyHeightAttributes',
        'applyAttributesTableElements',
    ];

    private const STYLE_TAG = '~<!--[\s\S]*?-->(*SKIP)(*FAIL)|(<style\b[^>]*>)([\s\S]*?)(</style\s*>)~i';

    private const NON_VISUAL_ELEMENTS = ['head', 'title', 'base', 'link', 'style', 'meta', 'script', 'noscript'];

    private const TABLE_ELEMENTS = ['table', 'th', 'tr', 'td', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot'];

    private const DIMENSION_ELEMENTS = ['table', 'td', 'th', 'img'];

    private const TABLE_ATTRIBUTES = [
        'background-color' => 'bgcolor',
        'background-image' => 'background',
        'text-align' => 'align',
        'vertical-align' => 'valign',
    ];

    /** @var array<int, \DOMElement> */
    private array $elements = [];

    /** @var array<int, array<string, list<array{name: string, value: string, important: bool, inline: bool, rank: list<int>, rule: int}>>> Object ID => property => declarations, the winning one last */
    private array $styles = [];

    /** @var array<int, array<string, array<string, string>>> Object ID => before/after => property => value */
    private array $pseudoElements = [];

    /** @var array<int, \DOMElement> */
    private array $pseudoTargets = [];

    /**
     * @param array<string, mixed> $options
     */
    private function __construct(private readonly HtmlSource $source, private readonly array $options) {}

    /**
     * Inline CSS styles into HTML elements.
     *
     * Only inlines the explicitly passed CSS rules (like the JS "juice" library
     * with applyStyleTags: false). Does NOT inline styles from <style> tags
     * unless `applyStyleTags` is enabled.
     *
     * @param list<string> $inlineStyles Extra CSS rules to inline
     * @param array<string, mixed> $options See OPTIONS
     * @param list<array{prefix: string, suffix: string}> $syntaxes Template delimiters, besides the common ones
     * @param list<string> $preserved Regular expressions of code that is not HTML
     */
    public static function inline(string $html, array $inlineStyles, array $options = [], array $syntaxes = [], array $preserved = []): string
    {
        $applyStyleTags = (bool) ($options['applyStyleTags'] ?? false);
        $removeStyleTags = (bool) ($options['removeStyleTags'] ?? false);
        $extraCss = str_replace(['<![CDATA[', ']]>'], '', implode('', $inlineStyles));
        $css = ($applyStyleTags ? self::styleTagCss($html) : '') . $extraCss;

        if (trim($css) !== '') {
            $inliner = new self(new HtmlSource($html, $syntaxes, $preserved), $options);
            $html = $inliner->apply($css, $extraCss);
        }

        return $removeStyleTags ? self::removeStyleTags($html, $options) : $html;
    }

    private static function styleTagCss(string $html): string
    {
        $css = '';
        preg_match_all(self::STYLE_TAG, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $open, $content]) {
            if (!str_contains($open, 'data-embed')) {
                $css .= $content . "\n";
            }
        }

        return $css;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function removeStyleTags(string $html, array $options): string
    {
        return preg_replace_callback(self::STYLE_TAG, static function (array $match) use ($options): string {
            if (str_contains($match[1], 'data-embed')) {
                return $match[0];
            }

            $preserved = StyleTagPreserver::preserve($match[2], $options);

            return trim($preserved) === '' ? '' : $match[1] . $preserved . $match[3];
        }, $html) ?? $html;
    }

    private function apply(string $css, string $extraCss): string
    {
        $matcher = new CssRuleMatcher($this->source->document());

        foreach (InlineCssRules::compile($css) as $number => $rule) {
            $this->applyRule($matcher, $rule, $number);
        }

        // Variables come from the parents, so resolve them before anything is written.
        if ($this->isEnabled('resolveCSSVariables')) {
            $this->resolveVariables();
        }

        foreach ($this->elements as $id => $element) {
            $this->writeStyle($element, $this->styles[$id]);
            $this->writeAttributes($element, $this->styles[$id]);
        }

        foreach ($this->pseudoElements as $id => $pseudoElements) {
            $this->writePseudoElements($this->pseudoTargets[$id], $pseudoElements);
        }

        if ($this->isEnabled('insertPreservedExtraCss', false)) {
            $this->insertPreservedCss($matcher, $extraCss);
        }

        return $this->source->toHtml();
    }

    /**
     * @param array{selector: string, declarations: list<array{string, string, bool}>, specificity: array{int, int, int}, order: int} $rule
     */
    private function applyRule(CssRuleMatcher $matcher, array $rule, int $number): void
    {
        $selector = $rule['selector'];
        if (preg_match('/:(?:hover|active|focus|visited|link)(?![\w-])/i', $selector) === 1) {
            return;
        }

        $pseudoElement = null;
        if (preg_match('/^(.*?)::?(before|after)$/is', $selector, $match) === 1) {
            if (!$this->isEnabled('inlinePseudoElements', false)) {
                return;
            }
            $selector = $match[1] === '' ? '*' : $match[1];
            $pseudoElement = strtolower($match[2]);
        }

        foreach ($matcher->match($selector) as $element) {
            if (\in_array(strtolower($element->tagName), self::NON_VISUAL_ELEMENTS, true)) {
                continue;
            }

            if ($pseudoElement !== null) {
                $id = spl_object_id($element);
                $this->pseudoTargets[$id] = $element;
                foreach ($rule['declarations'] as [$name, $value, $important]) {
                    $this->pseudoElements[$id][$pseudoElement][$name] = $this->finalValue($value, $important);
                }
                continue;
            }

            $this->readInlineStyle($element);
            foreach ($rule['declarations'] as $position => $declaration) {
                $this->addDeclaration($element, $declaration, false, [...$rule['specificity'], $rule['order'], $position], $number);
            }
        }
    }

    private function readInlineStyle(\DOMElement $element): void
    {
        $id = spl_object_id($element);
        if (isset($this->styles[$id])) {
            return;
        }

        $this->elements[$id] = $element;
        $this->styles[$id] = [];
        $style = $this->source->attribute($element, 'style') ?? '';
        // An encoded quote would end the declaration at its semicolon.
        $style = str_ireplace(['&quot;', '&#34;', '&#x22;', '&apos;', '&#39;', '&#x27;'], "'", $style);

        foreach (InlineCssRules::parseDeclarations($style) as $position => $declaration) {
            $this->addDeclaration($element, $declaration, true, [0, 0, 0, 0, $position], -1);
        }
    }

    /**
     * @param array{string, string, bool} $declaration
     * @param list<int> $rank Specificity and position
     */
    private function addDeclaration(\DOMElement $element, array $declaration, bool $inline, array $rank, int $rule): void
    {
        [$name, $value, $important] = $declaration;
        $id = spl_object_id($element);
        $new = [
            'name' => $name,
            'value' => $this->finalValue($value, $important),
            'important' => $important,
            'inline' => $inline,
            'rank' => $rank,
            'rule' => $rule,
        ];

        $existing = $this->styles[$id][$name] ?? [];
        $winner = $existing === [] ? null : $existing[\count($existing) - 1];
        if ($winner !== null && self::compare($winner, $new) > 0) {
            return;
        }

        if ($winner !== null && $winner['rule'] === $rule) {
            // juice keeps values that one rule declares more than once, as fallbacks.
            $this->styles[$id][$name][] = $new;
            return;
        }

        // Moves the property to the end, which decides the order of the attributes.
        unset($this->styles[$id][$name]);
        $this->styles[$id][$name] = [$new];
    }

    /**
     * @param array{name: string, value: string, important: bool, inline: bool, rank: list<int>, rule: int} $a
     * @param array{name: string, value: string, important: bool, inline: bool, rank: list<int>, rule: int} $b
     */
    private static function compare(array $a, array $b): int
    {
        return [$a['important'], $a['inline'], ...$a['rank']] <=> [$b['important'], $b['inline'], ...$b['rank']];
    }

    private function finalValue(string $value, bool $important): string
    {
        if (!$important || $this->isEnabled('preserveImportant', false)) {
            return $value;
        }

        return self::withoutImportant($value);
    }

    private static function withoutImportant(string $value): string
    {
        return preg_replace('/\s*!\s*important$/i', '', $value) ?? $value;
    }

    private function resolveVariables(): void
    {
        foreach ($this->styles as $id => $properties) {
            foreach ($properties as $name => $declarations) {
                $this->styles[$id][$name] = array_map(
                    fn(array $declaration): array => ['value' => $this->resolveValue($this->elements[$id], $declaration['value'])] + $declaration,
                    $declarations,
                );
            }
        }
    }

    private function resolveValue(\DOMElement $element, string $value, int $depth = 0): string
    {
        if ($depth > 10 || stripos($value, 'var(') === false) {
            return $value;
        }

        return preg_replace_callback(
            '/\bvar\(\s*(--[\w-]+)\s*(?:,((?:[^()]|(\((?:[^()]|(?3))*\)))*))?\)/i',
            function (array $match) use ($element, $depth): string {
                $resolved = $this->findVariable($element, $match[1]) ?? (isset($match[2]) ? trim($match[2]) : null);

                return $resolved === null ? $match[0] : $this->resolveValue($element, $resolved, $depth + 1);
            },
            $value,
        ) ?? $value;
    }

    private function findVariable(\DOMElement $element, string $name): ?string
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $declarations = $this->styles[spl_object_id($node)][$name] ?? [];
            if ($declarations !== []) {
                return self::withoutImportant($declarations[\count($declarations) - 1]['value']);
            }
        }

        return null;
    }

    /**
     * @param array<string, list<array{name: string, value: string, important: bool, inline: bool, rank: list<int>, rule: int}>> $properties
     */
    private function writeStyle(\DOMElement $element, array $properties): void
    {
        $declarations = array_merge(...array_values($properties));
        usort($declarations, self::compare(...));

        $parts = [];
        foreach ($declarations as ['name' => $name, 'value' => $value]) {
            if ($name === 'content' || (str_starts_with($name, '--') && $this->isEnabled('resolveCSSVariables'))) {
                continue;
            }
            $parts[] = $name . ': ' . str_replace('"', "'", $value) . ';';
        }

        if ($parts !== []) {
            $this->source->setAttribute($element, 'style', implode(' ', $parts));
        }
    }

    /**
     * Repeat dimensions, colors, and alignment as attributes for clients that need them.
     *
     * @param array<string, list<array{name: string, value: string, important: bool, inline: bool, rank: list<int>, rule: int}>> $properties
     */
    private function writeAttributes(\DOMElement $element, array $properties): void
    {
        $tag = strtolower($element->tagName);
        $isTableElement = \in_array($tag, self::TABLE_ELEMENTS, true);
        $values = array_map(static fn(array $declarations): string => self::withoutImportant($declarations[\count($declarations) - 1]['value']), $properties);

        foreach (['width' => 'applyWidthAttributes', 'height' => 'applyHeightAttributes'] as $dimension => $option) {
            $value = $values[$dimension] ?? null;
            if ($value === null || !$this->isEnabled($option) || !\in_array($tag, self::DIMENSION_ELEMENTS, true)) {
                continue;
            }

            if (str_contains($value, 'px') || str_contains($value, 'auto')) {
                $this->source->setAttribute($element, $dimension, preg_replace('/px/', '', $value, 1) ?? $value);
            } elseif ($isTableElement && str_contains($value, '%')) {
                $this->source->setAttribute($element, $dimension, $value);
            }
        }

        if (!$isTableElement || !$this->isEnabled('applyAttributesTableElements')) {
            return;
        }

        foreach ($values as $property => $value) {
            $attribute = self::TABLE_ATTRIBUTES[$property] ?? null;
            if ($attribute === null || preg_match('/(linear|radial)-gradient\(/i', $value) === 1) {
                continue;
            }

            if ($attribute === 'background' && preg_match('/^url\(\s*(["\']?)(.+?)\1\s*\)$/i', $value, $match) === 1) {
                $value = $match[2];
            }
            $this->source->setAttribute($element, $attribute, $value);
        }
    }

    /**
     * @param array<string, array<string, string>> $pseudoElements
     */
    private function writePseudoElements(\DOMElement $element, array $pseudoElements): void
    {
        foreach ($pseudoElements as $position => $properties) {
            if (!isset($properties['content'])) {
                continue;
            }

            $content = self::withoutImportant($properties['content']);
            unset($properties['content']);

            $style = '';
            foreach ($properties as $name => $value) {
                $style .= ($style === '' ? '' : ' ') . $name . ': ' . $this->resolveValue($element, $value) . ';';
            }
            $attributes = $style === '' ? '' : ' style="' . str_replace('"', "'", $style) . '"';

            if (preg_match('/^url\(\s*(["\']?)(.*?)\1\s*\)$/i', $content, $match) === 1) {
                $html = '<img' . $attributes . ' src="' . str_replace('"', '&quot;', $match[2]) . '">';
            } else {
                $html = '<span' . $attributes . '>' . htmlspecialchars($this->contentText($element, $content), \ENT_NOQUOTES) . '</span>';
            }

            if ($position === 'before') {
                $this->source->prepend($element, $html);
            } else {
                $this->source->append($element, $html);
            }
        }
    }

    /**
     * The text of a CSS `content` value made of strings and attr().
     */
    private function contentText(\DOMElement $element, string $content): string
    {
        if (\in_array($content, ['none', 'normal'], true)) {
            return '';
        }

        $text = '';
        preg_match_all('/"((?:\\\\.|[^"\\\\])*)"|\'((?:\\\\.|[^\'\\\\])*)\'|attr\(\s*([\w-]+)\s*\)/s', $content, $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            if (isset($match[3])) {
                $text .= html_entity_decode($this->source->attribute($element, $match[3]) ?? '', \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
                continue;
            }
            $string = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
            $string = preg_replace_callback('/\\\\([0-9a-f]{1,6})\s?/i', static fn(array $code): string => mb_chr((int) hexdec($code[1]), 'UTF-8') ?: '', $string) ?? $string;
            $text .= str_replace('\\', '', $string);
        }

        return $text;
    }

    /**
     * Keep the rules that cannot be inlined, such as media queries, in a style tag.
     */
    private function insertPreservedCss(CssRuleMatcher $matcher, string $extraCss): void
    {
        $preserved = StyleTagPreserver::preserve($extraCss, ['preservePseudos' => false] + $this->options);
        if ($preserved === '') {
            return;
        }

        $target = $this->options['insertPreservedExtraCss'];
        $element = \is_string($target)
            ? ($matcher->match($target)[0] ?? null)
            : ($matcher->match('head')[0] ?? $matcher->match('body')[0] ?? null);

        if ($element !== null) {
            $this->source->append($element, "<style>\n" . $preserved . "\n</style>");
        }
    }

    private function isEnabled(string $option, bool $default = true): bool
    {
        return (bool) ($this->options[$option] ?? $default);
    }
}
