# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [0.3.0] - 2026-12-28

This release targets MJML 5.4.1.

### Upgrading from 0.2

- Strict validation now follows the MJML 5.4.1 rules, so some templates that 0.2 accepted are rejected:
  - `mj-hero` is no longer allowed inside `mj-column`.
  - These attributes are no longer accepted:
    - `width` and `container-background-color` on `mj-hero`
    - `full-width` on `mj-image`
    - `border` on `mj-accordion-title` and `mj-accordion-text`
    - the `icon-*` attributes on `mj-accordion-title` (set them on `mj-accordion` or `mj-accordion-element`)
    - `thumbnails` and `tb-width` on `mj-carousel-image` (set them on `mj-carousel`)
    - internal attributes that components pass to their children, such as `accordion-font-family`
- An `mj-include` that cannot be read is now a validation error, so it throws in Strict mode instead of leaving only an HTML comment.
- Malformed markup no longer throws a `ParseException`. It is read as leniently as in MJML, and strict validation does not report mistakes such as an unclosed tag. Circular includes still throw.
- An empty string, or a template without `mj-body`, now throws a `ParseException` at every validation level instead of rendering an empty email.
- `!important` rules in `<mj-style inline="inline">` now override a component's own styles. Emails that already use them can look different.
- Rendered HTML can change in these cases:
  - Fractional `px` widths and gutters are cut off instead of rounded (`300.5px` becomes `300px`).
  - The CSS class of an `mj-group` with a fractional width is `mj-column-per-33`, not `mj-column-per-33-33`.
  - Empty attributes mostly count as missing.
  - A web font is loaded only when a `font-family` names it, not when its name appears in the text.
  - Carousel thumbnails are 110px wide unless `tb-width` is set, also in multi-column sections.
  - `mj-raw position="file-start"` moves before the doctype only when it is directly inside `<mjml>`.
  - Head content from an `mj-include` applies where the include is, so later tags can override it.
- `mj-html-attributes` is applied after a custom `skeleton` has run, so it also affects the skeleton's HTML.
- The command line tool reads a `.mjmlconfig` in the current directory if there is one. Pass `--no-mjmlconfig` to ignore it.
- Custom components must read values that a parent passes through `renderChildren()` with `getAttribute()`. They are no longer in `$this->node->attributes`.
- Custom components that override `processNode()` must add its new optional `?RenderContext $renderContext = null` parameter.
- `tijsverkoyen/css-to-inline-styles` is no longer installed. Require it yourself if your project uses it directly.

### Added
- `AbstractComponent::dependencies()` and `Mjml::registerDependencies()` to allow custom components inside other tags, so they pass strict validation
- `Mjml::addValidationRule()` for custom validation rules
- `AbstractPipelineHooks`, a no-op base class for hooks that only need some stages
- `@api` / `@internal` markers on every class; `Node` is now public API because hooks, components, rules, and caches receive it
- `MjmlOptions` parity: `printerSupport`, `minifyOptions`, `juiceOptions`, custom `skeleton` callable, `actualPath`, `sanitizeStyles`, `templateSyntax`, and `allowMixedSyntax`
- `printerSupport` option emitting an `@media only print` style block; media queries with identical rule bodies are grouped by selector
- Exact minification matching MJML 5.4.1's htmlnano + cssnano-preset-lite pipeline for default options (attribute normalization/sorting/deduplication, boolean collapsing, conservative whitespace collapsing, empty attribute removal, CSS and inline-style minification, safe comment stripping, conditional-comment handling); `collapseWhitespace: false` still exposes PHP/JS template whitespace differences
- HTML beautification approximating MJML's js-beautify formatting (2-space indentation; outer-document indentation/blank lines, embedded CSS formatting, and conditional-comment line breaks can differ from js-beautify)
- `allowedUrlSchemes` option to allow links such as `whatsapp:` or app links ([#63](https://github.com/shyim/mjml-php/issues/63))
- `MjmlResult::$warnings`, which lists replaced links and unsupported option keys
- The remaining `juiceOptions` and `minifyOptions` keys, and the `juicePreserveTags` option ([#61](https://github.com/shyim/mjml-php/issues/61))
- Command line tool: several inputs with an output directory, `--watch`, `--validate`, `--config.<name>`, and `.mjmlconfig` ([#62](https://github.com/shyim/mjml-php/issues/62))
- Snapshot test for `mj-carousel` ([#49](https://github.com/shyim/mjml-php/issues/49))
- Security policy with a private way to report vulnerabilities
- `mj-raw` inside `mj-head`
- `mj-raw` inside `mj-accordion`, `mj-accordion-element`, `mj-group`, and `mj-social`, and `mj-hero` inside `mj-wrapper`, now pass strict validation
- Full CSS selector support in `mj-html-attributes` (combinators, selector lists, pseudo-classes, and attribute selectors)
- `lang`, `dir`, and `owa="desktop"` attributes on the root `<mjml>` element
- Exact minified snapshot references (`.min.html`) and CI drift checks against `mjml@5.4.1`

### Changed
- `Mjml::registerComponent()` now throws an `InvalidArgumentException` for classes that extend neither `BodyComponent` nor `HeadComponent`; these could never render
- Validation rules, tag nesting, and allowed attributes are aligned with MJML 5.4.1
- MJML is read by a built-in tolerant parser instead of libxml
- CSS inlining and `mj-html-attributes` edit the rendered HTML in place, so everything else stays as written. The inliner is built in and based on `symfony/css-selector` instead of `tijsverkoyen/css-to-inline-styles`
- 3-digit hex colors are expanded to 6 digits (`#abc` becomes `#aabbcc`), as MJML does for Outlook
- Composer downloads no longer contain the tests and development files
- Snapshot tests and the CI drift check target MJML 5.4.1

### Fixed
- Template variables and non-ASCII characters in `href`, `src`, and `action` are no longer percent-encoded when inline styles or `mj-html-attributes` are used (`{{ url }}` became `%7B%7B%20url%20%7D%7D`)
- `<`, `>`, and `&` inside template expressions in text are no longer escaped when inline styles or `mj-html-attributes` are used (`{{ $user->name }}` became `{{ $user-&gt;name }}`)
- `ext-mbstring` and `ext-ctype` are now declared in `composer.json`; both were already required at runtime
- Rendering time with inline styles no longer grows quadratically with email size
- Parse cache keys now include all parse-affecting options, include settings, working directory, and component registry classification
- Cached ASTs are cloned before hooks run, preventing hook mutations from leaking between renders
- `ArrayCache` updates now refresh LRU recency and validate `maxItems`
- CLI now accepts `-` as an explicit stdin input
- Column auto-width class names and media queries now use JavaScript-equivalent number formatting (`33-333333333333336` for 3 columns)
- Column `mobileWidth` uses integer fallback for auto widths and precise px-to-percent conversion
- `mj-hero` fluid-height without `background-width` now derives the aspect ratio from the container width instead of emitting a nonsensical ratio (JS MJML 5.4.1 emits `NaN%` here)
- `mj-accordion-title`/`mj-accordion-text` only honour an explicit `font-family` attribute, matching MJML context inheritance
- Multiple `mj-accordion` or `mj-navbar` instances now emit a single component head `<style>` block
- Attribute ordering in `mj-column` cells, `mj-section`/`mj-wrapper` divs, and wrapper Outlook cells matches MJML output
- CSS inlining now matches juice: style-tag rules precede inline extra CSS, `!important` and declaration ordering follow juice's specificity sort, non-inlinable rules are preserved when `removeStyleTags` is enabled, and width/height/table attribute shortcuts are applied to matched elements
- Entity references in attributes are preserved literally (e.g. `&amp;` stays `&amp;`) matching the JS parser, while bare `&` stays `&`
- Outlook conditional comment handling now matches MJML core: body conditionals are whitespace-minified before the skeleton is built, while skeleton/head conditionals keep their formatting
- Component head CSS (`mj-accordion`, `mj-navbar`, `mj-image`), carousel selector lists, and media-query source formatting now match MJML's generated CSS when CSS minification is disabled
- HTML entities in `mj-preview` are no longer double-escaped
- `mj-attributes` and `mj-class` now apply to the `mj-body` background, and nested `mj-class` defaults reach child components
- `mj-attributes` and `mj-class` defaults on social, accordion, and carousel child elements are no longer overridden by the parent's values ([#40](https://github.com/shyim/mjml-php/issues/40))
- `!important` in an inline `mj-style` takes effect against a component's own styles ([#41](https://github.com/shyim/mjml-php/issues/41))
- `fluid-on-mobile="false"` and an empty value on `mj-image` no longer turn fluid mode on ([#42](https://github.com/shyim/mjml-php/issues/42))
- A template without `mj-body` fails instead of rendering an empty email ([#43](https://github.com/shyim/mjml-php/issues/43))
- `&amp;` in an `mj-html-attributes` value is no longer escaped twice ([#52](https://github.com/shyim/mjml-php/issues/52))
- Markup that MJML accepts no longer fails: comments containing `--`, template tags containing `<`, duplicate or unquoted attributes, and unclosed tags ([#44](https://github.com/shyim/mjml-php/issues/44), [#45](https://github.com/shyim/mjml-php/issues/45), [#46](https://github.com/shyim/mjml-php/issues/46))
- Head content from an `mj-include` is applied in the right order ([#57](https://github.com/shyim/mjml-php/issues/57))
- `&&` in template expressions in attributes, PHP tags, entities, and whitespace stay as written when styles are inlined ([#47](https://github.com/shyim/mjml-php/issues/47), [#48](https://github.com/shyim/mjml-php/issues/48), [#55](https://github.com/shyim/mjml-php/issues/55))
- Inline `mj-style` keeps rules with semicolons in URLs or after an `@import` ([#54](https://github.com/shyim/mjml-php/issues/54))
- `mj-html-attributes` can target `<body>` and supports more selectors ([#53](https://github.com/shyim/mjml-php/issues/53))
- Empty attributes, fractional sizes, font name case, carousel thumbnails, and `file-start` placement match MJML ([#50](https://github.com/shyim/mjml-php/issues/50), [#51](https://github.com/shyim/mjml-php/issues/51), [#56](https://github.com/shyim/mjml-php/issues/56), [#58](https://github.com/shyim/mjml-php/issues/58), [#59](https://github.com/shyim/mjml-php/issues/59))
- Strict validation accepts the `mj-table` values that MJML accepts, such as `cellpadding="10px"` ([#60](https://github.com/shyim/mjml-php/issues/60))
- Reaching a PCRE limit on very large templates throws instead of dropping content, and long attribute values such as inline images no longer reach it when PCRE's JIT is off
- Errors while inlining CSS are a `RenderException`, so catching `MjmlException` covers them
- Malformed templates no longer leave memory behind in long-running processes
- Rendering no longer resets the caller's `libxml_use_internal_errors()` setting
- The `mj-carousel` fallback and `mj-navbar` conditional comments render correctly in Outlook

## [0.2.3] - 2026-12-12

### Fixed
- A raw `&` in an attribute, such as an `mj-font` URL, no longer drops the email body ([#5](https://github.com/shyim/mjml-php/pull/5))

## [0.2.2] - 2026-11-17

### Fixed
- Attribute values are escaped in the rendered HTML ([#3](https://github.com/shyim/mjml-php/pull/3))
- Malformed MJML throws a `ParseException` instead of rendering an empty email ([#4](https://github.com/shyim/mjml-php/pull/4))

## [0.2.1] - 2026-09-08

### Fixed
- Outlook conditional comments stay intact when CSS is inlined ([#2](https://github.com/shyim/mjml-php/pull/2))

## [0.2.0] - 2026-08-24

This release targets MJML 5.4.0 ([#1](https://github.com/shyim/mjml-php/pull/1)).

### Added
- `border` attribute on `mj-social` / `mj-social-element` (MJML 5.4.0; default `0` on the icon image)
- `gutter` attribute on `mj-section` (MJML 5.4.0; space between columns, including RTL, `%`/`px`, groups, and Outlook)

### Changed
- Outlook column pixel widths are rounded to match MJML 5.4.0 (`33.33%` of 600px is `200px`, not `199.98px`)

## [0.1.1] - 2026-06-09

No changes. This tag points to the same commit as 0.1.0.

## [0.1.0] - 2026-06-09

### Changed
- **Breaking:** the PHP namespace is now `MjmlPHP` instead of `Mjml`
- `mj-include` paths are normalized before they are resolved

## [0.0.1] - 2026-06-08

### Added
- Native PHP port of MJML 5.2.1
- All standard MJML components (Body, Head, interactive)
- Validation (Strict, Soft, Skip)
- Snapshot tests against JS MJML output
- CLI tool (`mjml-php`)
- URL sanitization for security
- `mj-include` support with path jail
- Outlook conditional comment merging
- CSS inlining
- HTML attribute application via selectors
- Optional parse cache via `NodeCacheInterface` with bundled `ArrayCache` (PSR-6/PSR-16 adapters can wrap it)
- Extensibility hooks in `RenderingPipeline`
- `--minify`, `--beautify`, `--no-comments` CLI flags
- PHP-specific `language` and `dir` options

[Unreleased]: https://github.com/shyim/mjml-php/compare/0.3.0...main
[0.3.0]: https://github.com/shyim/mjml-php/compare/0.2.3...0.3.0
[0.2.3]: https://github.com/shyim/mjml-php/compare/0.2.2...0.2.3
[0.2.2]: https://github.com/shyim/mjml-php/compare/0.2.1...0.2.2
[0.2.1]: https://github.com/shyim/mjml-php/compare/0.2.0...0.2.1
[0.2.0]: https://github.com/shyim/mjml-php/compare/0.1.1...0.2.0
[0.1.1]: https://github.com/shyim/mjml-php/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/shyim/mjml-php/compare/0.0.1...0.1.0
[0.0.1]: https://github.com/shyim/mjml-php/releases/tag/0.0.1
