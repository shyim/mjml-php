# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Added
- `AbstractComponent::dependencies()` and `Mjml::registerDependencies()` to allow custom components inside other tags, so they pass strict validation
- `Mjml::addValidationRule()` for custom validation rules
- `AbstractPipelineHooks`, a no-op base class for hooks that only need some stages
- `@api` / `@internal` markers on every class; `Node` is now public API because hooks, components, rules, and caches receive it
- Optional parse cache via `NodeCacheInterface` with bundled `ArrayCache` (PSR-6/PSR-16 adapters can wrap it)
- Extensibility hooks in `RenderingPipeline`
- `--minify`, `--beautify`, `--no-comments` CLI flags
- `.editorconfig` for consistent contributor formatting
- `border` attribute on `mj-social` / `mj-social-element` (MJML 5.4.0; default `0` on the icon image)
- `gutter` attribute on `mj-section` (MJML 5.4.0; space between columns, including RTL, `%`/`px`, groups, and Outlook)
- `printerSupport` option emitting an `@media only print` style block; media queries with identical rule bodies are grouped by selector
- Exact minification matching MJML 5.4.1's htmlnano + cssnano-preset-lite pipeline for default options (attribute normalization/sorting/deduplication, boolean collapsing, conservative whitespace collapsing, empty attribute removal, CSS and inline-style minification, safe comment stripping, conditional-comment handling); `collapseWhitespace: false` still exposes PHP/JS template whitespace differences
- HTML beautification approximating MJML's js-beautify formatting (2-space indentation; outer-document indentation/blank lines, embedded CSS formatting, and conditional-comment line breaks can differ from js-beautify)
- PHP-specific `language`/`dir` options (JS MJML 5.4.1 only reads root `<mjml>` attributes; root attributes take precedence)
- `MjmlOptions` parity: `printerSupport`, `minifyOptions`, `juiceOptions`, custom `skeleton` callable, `actualPath`, `sanitizeStyles`, `templateSyntax`, and `allowMixedSyntax`
- Exact minified snapshot references (`.min.html`) and CI drift checks against `mjml@5.4.1`

### Changed
- `Mjml::registerComponent()` now throws an `InvalidArgumentException` for classes that extend neither `BodyComponent` nor `HeadComponent`; these could never render
- Renamed `MjmlResult::$json` to `$ast` for clarity
- Renamed `AttributeFormatter` to `AttributeMerger` (reflects actual purpose)
- `GlobalContext` now uses private properties with setters
- `ValidationLevel::Soft` now listed in CLI help text
- Snapshot tests, compatibility target, and CI drift pin are now MJML 5.4.1
- Outlook column pixel widths are rounded to match MJML 5.4.0 (`33.33%` of 600px is `200px`, not `199.98px`)

### Fixed
- Template variables and non-ASCII characters in `href`, `src`, and `action` are no longer percent-encoded when inline styles or `mj-html-attributes` are used (`{{ url }}` became `%7B%7B%20url%20%7D%7D`)
- `<`, `>`, and `&` inside template expressions in text are no longer escaped when inline styles or `mj-html-attributes` are used (`{{ $user->name }}` became `{{ $user-&gt;name }}`)
- `ext-mbstring` and `ext-ctype` are now declared in `composer.json`; both were already required at runtime
- Rendering time with inline styles no longer grows quadratically with email size
- libxml errors are now properly inspected and logged
- `ValidChildrenRule` uses cached reverse-lookup for performance
- `composer.lock` removed from git tracking (library convention)
- `BackgroundParser::calculateVmlPositions` float precision preserved
- Parse cache keys now include all parse-affecting options, include settings, working directory, and component registry classification
- Cached ASTs are cloned before hooks run, preventing hook mutations from leaking between renders
- `ArrayCache` updates now refresh LRU recency and validate `maxItems`
- CLI now accepts `-` as an explicit stdin input
- Fixture runner rejects unknown options, invalid boolean/validation values, invalid exception classes, and fixtures without assertions; raw sections preserve leading whitespace
- Snapshot tests now compare DOM structure while preserving attribute and inline style order, and verify minified snapshots byte-for-byte
- Duplicated narrow integration tests were consolidated into the upstream fixture suite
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

## [1.0] - Initial Release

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
