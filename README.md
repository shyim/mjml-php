# MJML-PHP

Native PHP port of [MJML](https://mjml.io/) — the markup language for responsive HTML emails.

MJML-PHP converts MJML markup into responsive HTML that works across all major email clients, including Outlook. No Node.js dependency required.

## Requirements

- PHP 8.2+
- `ext-ctype`
- `ext-dom`
- `ext-libxml`
- `ext-mbstring`

## Installation

```bash
composer require shyim/mjml-php
```

## Usage

### Basic

```php
use MjmlPHP\Mjml;

$result = Mjml::render('<mjml>
  <mj-body>
    <mj-section>
      <mj-column>
        <mj-text>Hello World</mj-text>
      </mj-column>
    </mj-section>
  </mj-body>
</mjml>');

echo $result->html;
```

### With Options

```php
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;

$result = Mjml::render($mjml, new MjmlOptions(
    keepComments: true,
    minify: false,
    beautify: false,
    language: 'en',
    dir: 'ltr',
));

echo $result->html;
```

`language` and `dir` are PHP-specific options: JS MJML 5.4.1 reads those only
from the root `<mjml>` element. Root attributes take precedence over the
options here as well.

### Inlining and Minifying

`juiceOptions` and `minifyOptions` take the options that MJML passes to juice
and htmlnano:

```php
$result = Mjml::render($mjml, new MjmlOptions(
    minify: true,
    minifyOptions: ['removeComments' => true, 'mergeStyles' => true],
    juiceOptions: ['inlinePseudoElements' => true],
));
```

- `juiceOptions` applies when the template has an `<mj-style inline="inline">`. Supported keys: `applyStyleTags`, `removeStyleTags`, `inlinePseudoElements`, `insertPreservedExtraCss`, `preserveMediaQueries`, `preserveFontFaces`, `preserveKeyFrames`, `preservePseudos`, `preserveImportant`, `resolveCSSVariables`, `applyWidthAttributes`, `applyHeightAttributes`, `applyAttributesTableElements`.
- `minifyOptions` supports `collapseWhitespace`, `minifyCss`, `removeEmptyAttributes`, `removeComments`, `removeAttributeQuotes`, `removeRedundantAttributes`, `mergeStyles`, `minifyConditionalComments`, `sortAttributesWithLists`, `normalizeAttributeValues`, `collapseAttributeWhitespace`, `collapseBooleanAttributes`, `deduplicateAttributeValues` and `minifyAttributes`.
- `juicePreserveTags` keeps code of a template language away from the inliner, as `['name' => ['start' => '<#', 'end' => '#>']]`. The values are regular expressions without delimiters. PHP tags, `<% %>`, `{% %}` and the `templateSyntax` delimiters are always kept.

### Warnings

Problems that do not stop the rendering are listed in `$result->warnings`, for
example a link that was replaced because of its URL scheme, or an unsupported
key in `minifyOptions`.

## Extending

### Custom Components

Extend `BodyComponent` to render HTML, or `HeadComponent` to change the
document context from inside `mj-head`:

```php
use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Mjml;

final class Badge extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-badge';
    }

    public static function allowedAttributes(): array
    {
        return ['color' => 'color'];
    }

    public static function defaultAttributes(): array
    {
        return ['color' => '#000000'];
    }

    // The tag contains text/HTML rather than MJML children.
    public static function isEndingTag(): bool
    {
        return true;
    }

    // Allow <mj-badge> inside <mj-column>. Merged into the built-in rules.
    public static function dependencies(): array
    {
        return ['mj-column' => ['mj-badge']];
    }

    protected function getStyles(): array
    {
        return ['span' => ['color' => $this->getAttribute('color')]];
    }

    public function render(): string
    {
        return '<span' . $this->htmlAttributes(['style' => 'span']) . '>' . $this->getContent() . '</span>';
    }
}

$mjml = (new Mjml())->registerComponent(Badge::class);

$result = $mjml->toHtml('<mjml>...</mjml>');
```

Without a nesting rule, strict validation rejects the component inside a
built-in parent. To allow a component you do not own in another place, use
`registerDependencies()`:

```php
$mjml->registerDependencies(['mj-hero' => ['mj-badge']]);
```

Registering a component whose tag name already exists replaces it, including
the built-in ones.

### Validation Rules

Implement `ValidationRuleInterface` to add checks that run after the built-in
ones. A rule is called for every node except the root `<mjml>` element, and
returns a `ValidationError`, a list of them, or `null`:

```php
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\Rule\ValidationRuleInterface;
use MjmlPHP\Validation\ValidationError;

final class ImageNeedsAlt implements ValidationRuleInterface
{
    public function validate(Node $node, ComponentRegistry $registry): ?ValidationError
    {
        if ($node->tagName !== 'mj-image' || $node->hasAttribute('alt')) {
            return null;
        }

        return new ValidationError('Attribute alt is required', $node->tagName, $node->line);
    }
}

$mjml->addValidationRule(new ImageNeedsAlt());
```

### Pipeline Hooks

Extend `AbstractPipelineHooks` and override the stages you need: `beforeParse`,
`afterParse`, `afterHeadProcessed`, `afterBodyRendered`, or `afterPostProcess`.
Hooks run in the order they were added.

```php
use MjmlPHP\Hook\AbstractPipelineHooks;

final class AppendTrackingPixel extends AbstractPipelineHooks
{
    public function afterBodyRendered(string $html): string
    {
        return str_replace('</body>', '<img src="https://example.com/pixel.gif" alt=""></body>', $html);
    }
}

$mjml->addHook(new AppendTrackingPixel());
```

### Other Extension Points

- **Parse cache**: pass a `NodeCacheInterface` as the second `Mjml` constructor argument. `ArrayCache` is bundled; wrap PSR-6 or PSR-16 to share parsed templates between processes.
- **HTML skeleton**: pass a callable as `MjmlOptions::$skeleton` to replace the document around the rendered body.

### Public API

Every class is marked either `@api` or `@internal`:

- `@api` classes follow semantic versioning (before 1.0, breaking changes only happen in minor releases), including the protected members of the component base classes. A member marked `@internal` inside an `@api` class is excluded.
- `@internal` classes can change or disappear in any release. That includes the built-in component classes, the parser, the renderer, and the helpers. Use the built-in tags in your markup instead of relying on the PHP classes behind them.

Construct `MjmlOptions`, `Node`, and `RenderContext` with named arguments,
because new parameters may be added in any position.

## CLI

A small dependency-free CLI is exposed as Composer bin `mjml-php`:

```bash
vendor/bin/mjml-php email.mjml -o email.html
vendor/bin/mjml-php < email.mjml > email.html
```

Useful options:

```bash
vendor/bin/mjml-php email.mjml --validation-level=skip
vendor/bin/mjml-php email.mjml --process-includes --include-path=partials
vendor/bin/mjml-php emails/*.mjml -o build/          # one HTML file per template
vendor/bin/mjml-php emails/*.mjml -o build/ --watch  # render again on changes
vendor/bin/mjml-php emails/*.mjml --validate         # only check, for example in CI
```

Every render option can be set with `--config.<name>`, using JSON for arrays:

```bash
vendor/bin/mjml-php email.mjml --minify --config.minifyOptions '{"removeComments": true}'
```

A `.mjmlconfig` file in the current directory sets defaults. `packages` lists
custom component classes that Composer can load:

```json
{
    "packages": ["App\\Mail\\Badge"],
    "options": {
        "minify": true,
        "allowedUrlSchemes": ["whatsapp"]
    }
}
```

Unlike in the JS CLI, `options` applies without an extra flag, and `packages`
cannot load JavaScript components. Use `--no-mjmlconfig` to ignore the file.

Unlike the JS `mjml` CLI, the PHP CLI does not beautify by default; pass
`--beautify` to format the output.

Run `vendor/bin/mjml-php --help` for all options.

## Supported Components

### Structure
- `mj-body` — Email body container
- `mj-section` — Horizontal section with background image/color support, Outlook VML, and column `gutter`
- `mj-column` — Responsive column with auto-width distribution and section gutter spacing
- `mj-group` — Non-responsive column grouping
- `mj-wrapper` — Section wrapper with gap support

### Content
- `mj-text` — Styled text block
- `mj-image` — Responsive image with srcset/sizes and fluid-on-mobile
- `mj-button` — Call-to-action button
- `mj-divider` — Horizontal rule
- `mj-spacer` — Vertical spacing
- `mj-table` — HTML table passthrough
- `mj-raw` — Raw HTML passthrough

### Interactive
- `mj-accordion` — Expandable/collapsible sections (CSS-only, no JavaScript)
- `mj-carousel` — Image carousel (CSS radio-button technique)
- `mj-navbar` — Navigation bar with responsive hamburger menu
- `mj-hero` — Full-width hero section with VML background for Outlook
- `mj-social` — Social media icons (17 built-in networks)

### Head
- `mj-title` — Email title
- `mj-preview` — Preview text
- `mj-attributes` — Default attribute values and `mj-class` definitions
- `mj-font` — Web font imports
- `mj-style` — Custom CSS (inline or in `<style>` tag)
- `mj-breakpoint` — Mobile responsive breakpoint
- `mj-html-attributes` — Custom HTML attributes via CSS selectors

## Validation

MJML-PHP validates your markup and throws a `ValidationException` on errors:

```php
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;

try {
    $result = Mjml::render($mjml);
} catch (ValidationException $e) {
    echo $e->getMessage();

    foreach ($e->errors as $error) {
        echo $error; // "Line 5: Attribute 'colr' is not allowed on mj-text (mj-text)"
    }
}
```

- **Strict** (default) — Validate and throw `ValidationException` on errors
- **Soft** — Validate but do not throw; errors are exposed via `$result->errors`
- **Skip** — No validation

```php
$result = Mjml::render($mjml, new MjmlOptions(
    validationLevel: ValidationLevel::Soft,
));

foreach ($result->errors as $error) {
    error_log((string) $error);
}
```

## Exception Model

All library exceptions extend `MjmlPHP\MjmlException`, so you can catch them with a single `catch`:

```php
use MjmlPHP\MjmlException;
use MjmlPHP\Parser\ParseException;
use MjmlPHP\Validation\ValidationException;

try {
    $result = Mjml::render($mjml);
} catch (ValidationException $e) {
    // Markup-level validation failures
} catch (ParseException $e) {
    // Missing mj-body, circular includes, etc.
} catch (MjmlException $e) {
    // Any other library failure
}
```

`MjmlException` extends `\RuntimeException`, so existing `catch (\RuntimeException $e)` blocks still work.

## Security

**Input is trusted.** MJML markup is treated as a template authored by you, not as end-user input. Do not concatenate untrusted strings into MJML markup — attribute values flow into the rendered HTML without HTML-escaping, the same as the official JS MJML.

Defensive measures the renderer already applies:

- URL attributes (`href`, `src`, `background`, `action`, `formaction`, `poster`) pass through a scheme allowlist. `javascript:`, `vbscript:`, `file:`, and similar are rewritten to `#`. Only `http`, `https`, `mailto`, `tel`, `sms`, `ftp`, `cid`, anchor fragments, protocol-relative URLs, and relative paths pass through. `data:image/*` is allowed for inline images. To allow more, such as `whatsapp:` or the scheme of an app, pass `allowedUrlSchemes: ['whatsapp', 'myapp']`. Replaced URLs are reported in `$result->warnings`.
- `mj-font` URLs that are not `http`/`https`/protocol-relative are dropped instead of being emitted into `<link>` / `@import`.
- `mj-include` is **disabled by default** (unlike the JS MJML CLI). When enabled (`ignoreIncludes: false`), included paths are jailed under the current file's directory plus any explicit `includePath` roots, with `realpath` resolution, null-byte / URL-encoded-traversal rejection, and circular-include detection.
- MJML is not read with an XML parser, so XXE does not apply. libxml only parses the rendered HTML, to match selectors, and is invoked with `LIBXML_NONET` (no network access).

If you must interpolate user data into MJML, escape it yourself before passing it to the renderer (`htmlspecialchars` for text content; URL-encode parameters you put into `href` query strings).

## MJML Compatibility

This is a native PHP port aligned with MJML 5.4.1. Rendered HTML is tested against the original JavaScript implementation using both structural snapshot tests (DOM structure, attribute order, inline-style declaration order, and text content; cosmetic formatting normalised) and byte-exact minified snapshots. A CI job re-renders the snapshot fixtures with `mjml@5.4.1` and fails on drift, so if the upstream JS package publishes a patch you may see CI failures — open an issue and regenerate the fixtures.

Known differences from JS MJML 5.4.1:

- **Beautification is approximate.** `beautify: true` targets js-beautify's 2-space style, but outer-document indentation/blank lines, embedded CSS formatting, and conditional-comment line breaks can differ from js-beautify. The JS `mjml` CLI also beautifies by default, while the PHP CLI and `MjmlOptions` default to `beautify: false` (the JS API default).
- **`language` and `dir` options.** Supported as PHP-specific `MjmlOptions` (see With Options above); JS MJML 5.4.1 only reads them from root `<mjml>` attributes. Root attributes override these options.
- **Minified output with `collapseWhitespace: false`.** Default minified output matches MJML 5.4.1 byte-for-byte. If whitespace collapsing is explicitly disabled, PHP's compact component markup differs from the JS templates' newlines/indentation. Random identifiers (carousel, hamburger menu) are generated per render in both implementations and therefore differ between runs.
- **`mj-hero` fluid-height without `background-width`.** PHP derives the aspect ratio from the container width; JS MJML 5.4.1 emits `NaN%` in this malformed case.
- **`minifyConditionalComments`.** PHP minifies the code for Outlook without adding or removing tags. MJML's minifier closes tables that a later comment is meant to close, which breaks the layout in Outlook.
- **`mergeStyles`.** PHP leaves style tags with an `@import` alone, because browsers ignore an import after other rules.
- **CSS counters.** `inlinePseudoElements` does not support `counter()`.
- **`mj-include` default.** Disabled by default, unlike the JS CLI (see Security).

## Limitations

- **CSS `@import` inlining**: The CSS inliner does not resolve `@import` directives found in inline style blocks. This matches the behavior of the JS MJML reference implementation for email-safe output.
- **CSS shorthand parsing**: Only `padding`, `margin`, and `border` shorthands are fully supported for width calculation. More exotic shorthand properties (e.g., `border-radius` with `/` syntax) are passed through as-is.

## Development

```bash
# Install dependencies
composer install

# Run tests
composer test

# Run only snapshot tests (compares against JS MJML output)
vendor/bin/phpunit --testsuite Snapshot

# Static analysis and code style
composer analyse
composer cs
```

### Fixture Tests

Small render and validation cases can be added as `.test` files under `tests/Fixtures/`.
Use labeled sections:

```text
--OPTIONS--
validationLevel: skip
ignoreIncludes: false

--MJML--
<mjml>...</mjml>

--HTML--
Expected HTML fragment

--HTML-NOT--
Unexpected HTML fragment

--HTML-RAW--
Expected raw multi-line HTML fragment

--HTML-NOT-RAW--
Unexpected raw multi-line HTML fragment

--ERRORS--
Expected validation error fragment

--EXCEPTION--
MjmlPHP\Parser\ParseException
Expected exception message fragment
```

Options under `--OPTIONS--` use `key: value` lines. Supported keys are
`validationLevel`, `minify`, `beautify`, `keepComments`, `language`, `dir`,
`filePath`, `ignoreIncludes`, and `includePath`. Unknown keys and non-boolean
values fail the test, and every fixture must include at least one assertion
section.

Snapshot tests compare the rendered PHP output against the JS MJML reference in
two ways:

- `.html` references (JS CLI default/beautified) are compared through a
  structural DOM comparison: element structure, attribute order, inline style
  declaration order, and text content (whitespace runs collapsed) are compared
  strictly. Only cosmetic differences from the JS CLI beautifier are normalised:
  whitespace between elements or inside CSS/conditional comments and empty
  attributes that JS emits in a few places where PHP omits them.
- `.min.html` references are compared byte-for-byte against `minify: true`
  output.

### Regenerating Snapshot References

The snapshot test fixtures compare PHP output against reference HTML generated by the JS MJML CLI. To regenerate both beautified and exact minified references:

```bash
tmpdir="$(mktemp -d)"
(cd "$tmpdir" && npm init -y >/dev/null && npm install mjml@5.4.1 cssnano@8.0.10 postcss@8.5.35)

# mj-carousel gets a random id on every render; this makes it all zeros
echo "module.exports = length => '0'.repeat(length)" > "$tmpdir/node_modules/mjml-core/lib/helpers/genRandomHexString.js"
for f in tests/Snapshot/Fixtures/*.mjml; do
    "$tmpdir/node_modules/.bin/mjml" "$f" --no-minify -o "${f%.mjml}.html"
    "$tmpdir/node_modules/.bin/mjml" "$f" --config.minify true --config.beautify false --config.validationLevel skip -o "${f%.mjml}.min.html"
done
```

`cssnano` and `postcss` are optional peer dependencies of htmlnano; without
them the minified references are generated with unminified CSS.

## License

MIT
