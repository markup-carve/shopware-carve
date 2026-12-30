# Changelog

All notable changes to `markup-carve/shopware-carve` are documented here.
This project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.2.3] - 2026-12-30

### Fixes

- A paragraph that holds only `:product[SKU]{.card}` keeps its storefront card with carve-php 0.2.4, which refuses the fallback the card used before. Without this version the card turns into plain text there (#137).
- Tabs show only the selected panel. The styles did not match the markup, so every panel was visible at once. Groups of more than eight tabs show all panels (#136).
- SKUs, coupon codes and video IDs are used as typed. `BLACK--FRIDAY` was looked up with an en dash (#136).
- `carve:convert` no longer replaces a stored source that is the word `null` without `--overwrite` (#136).
- Symbol values with multibyte characters no longer crash the preview (#136).
- Whitespace-only Carve no longer hides the product description, and the source `0` is rendered (#136).
- `carve:render` keeps text such as `<info>`, expands includes for `--md`, `--plain` and `--term`, and fails for a missing file. `carve:lint --include-root` rejects files outside the root, as `carve:render` does (#136).
- A changed or cleared `includeRoot` takes effect in a running process, and `carve:includes:invalidate` reaches pages with a missing include that is written as `./part.crv` or sits inside an included file (#136).
- Links to encoded headings such as `#Caf%C3%A9` and to text fragments work inside a CMS slot (#136).
- Localized quotes leave apostrophes and typed quotation marks alone, and the external link settings also apply to `<https://...>` links (#136).

### Improvements

- Require carve-php 0.2.4. Its lint reports the separator row of a Markdown table (`|---|---|`), so `lintOnSave` rejects such a table until the header cells use `|=` and the row is deleted, or `lintRules` has `markdown-table-separator-row = off` (#139).
- The include options of `CarveSetup` accept `count`, the number of includes one expansion may read (#139).
- The documentation lists every setting, names the methods a custom element can call and shows the current output (#136, #138).

**Full Changelog**: https://github.com/markup-carve/shopware-carve/compare/0.2.2...0.2.3

## [0.2.2] - 2026-12-19

### Improvements

- New `lintRules` setting turns lint rules on or off for the editor preview, lint on save and `carve:lint`, one `rule-id = on|off` per line. carve-php 0.2.3 makes eight style rules opt-in, so content that used to fail `lintOnSave` on a style finding now saves unless that rule is turned on (#134).
- Require carve-php 0.2.3 (#134).

**Full Changelog**: https://github.com/markup-carve/shopware-carve/compare/0.2.1...0.2.2

## [0.2.1] - 2026-12-12

### Fixes

- Update the integration for the typed carve-php 0.2.1 API, including immutable trees and typed options (#131, #132).

### Improvements

- Require carve-php 0.2.1 for rendering, conversion, formatting, and diagnostics.
- Refresh the README for Carve 0.2, put the online documentation first, and remove the duplicate license section (#127, #128, #130).
- Cancel superseded pull request CI runs so each check reflects the current head.

**Full Changelog**: https://github.com/markup-carve/shopware-carve/compare/0.2.0...0.2.1

## [0.2.0] - 2026-12-04
The plugin renders with Carve 0.2 through carve-php 0.2.

### Breaking

- Requires carve-php 0.2 (#112): Carve source follows the 0.2 syntax (run the 0.2 `upgrade` tool on stored content) and HTML follows 0.2 (for example admonitions are `<aside>`, no final line feed).
- Render hooks take a `CarveSetup` (`on('inline'|'div'|'fence', $name, $hook)`) instead of a `CarveConverter`; `CarveCommerce::prepare()` takes the 0.2 tree.
- Include diagnostics use the 0.2 codes (`include-not-found`, `include-outside-root`, `include-unreadable`); lint rules follow the 0.2 catalog.
- Bare URLs are no longer linked (write `<https://...>`); the table of contents extension and custom PHP profiles are gone.

### Improvements

- Details, spoiler, code group, list table, diagram fences, external link attributes and locale quotes are rebuilt on carve-php 0.2 extensions; tabs use the engine's standard tabs family (#112).
- `|carve_text`, `|carve_md` and `carve:render --plain/--md/--term` write through carve-php 0.2's plain, Markdown and terminal writers (#114).
- Markdown, GitHub Flavored Markdown and Djot import through the engine: the editor's Markdown conversion, `carve:convert` on a `.md` file, `--from=markdown` and `--from=gfm` read GitHub Flavored Markdown, so tables, task lists and strikethrough convert (#116, #117).
- `composer.json` requires `league/commonmark` and `php-collective/djot`, which the Markdown and Djot import need (#121).

## [0.1.10] - 2026-11-12

Storefront, preview, and command output follow the published carve-php 0.1.17 engine.

### Breaking

- With `lintOnSave` on, content using a `---` thematic break or an old alignment prefix such as `|=>` cannot be saved until it is rewritten, because the new `thematic-break-spelling` and `deprecated-cell-alignment` rules report it (#107).
- HTML import in `carve:convert` and the editor's import preview no longer reads `data-djot-*` attributes (markup-carve/carve#5735).
- The lint rule alias `a11y/heading-jump` is gone; use `heading-level-skip`.
- `carve:render` HTML output without `--include-root` no longer ends with a final line feed.

### Improvements

- Requires carve-php 0.1.17 (#107).
- `carve:fmt` writes `|=` header cells, `***` thematic breaks, and braced table alignment (`|={>}`); the old `|=>` spelling is still read (#106, #107).
- CSV and TSV table includes can select rows and columns with `@rows:` and `@cols:` (#107).

**Full Changelog**: https://github.com/markup-carve/shopware-carve/compare/0.1.9...0.1.10

## [0.1.9] - 2026-10-24

Authors can check and convert stored Carve, while storefront content gains commerce details, interactive sections, and theme-aware presentation.

### Improvements

- Console commands check stored content, format files, and migrate HTML; optional save validation catches problems before publication (#69).
- The editor preview reports all Carve diagnostics, and includes can select named regions or code files through carve-php 0.1.14 (#69).
- Storefront, preview, and command rendering follow carve-php 0.1.15 for table spans, wrapped attributes, and lone `+` markers.
- Content can show native badges, bounded inline values, calls to action, and layout elements (#72, #74, #76).
- FAQ and accordion sections, coupons, countdowns, product sale views, and image views render in the storefront (#78, #80, #82).
- Trust badges, gallery rows, sparklines, and CSV tables have storefront presentation (#84, #86).
- Product pages can show contextual prices, shipping notes, selected options, review ratings, and standalone product cards (#88, #96, #98, #100).
- YouTube videos load after visitor action, and named app blocks can render through storefront events (#91, #95).
- Public configuration and bundled assets are available to content, and theme icons render in Carve (#93, #102).

**Full Changelog**: https://github.com/markup-carve/shopware-carve/compare/0.1.8...0.1.9

## [0.1.8] - 2026-10-14

### Breaking

- Markdown import reads `*[TERM]: expansion` as an abbreviation, and HTML
  import reads a bare `<div class="line-block">` as an admonition. Review these
  forms in the editor's import preview before saving (#68).
- Image alt text and quoted include paths decode punctuation escapes. Double
  a backslash in stored content when it must remain literal (#68).

### Changed

- Require carve-php 0.1.12. Its table and footnote fixes reach the storefront;
  task lists carry the `task-list` class (#68).

## [0.1.7] - 2026-10-08

### Added

- The editor's preview reports structural problems and broken references
  alongside the Markdown-habit warnings it already showed: an undefined
  reference, a link that points at a fragment the rendered page has no anchor
  for, and a retired spelling (#59).

### Changed

- Require carve-php 0.1.11 (#59).

## [0.1.6] - 2026-10-04

### Fixed

- Install and update no longer abort on `config.xml`, and the service container
  compiles: the symbols field type and the SEO URL handler id now match what
  Shopware defines (#42).
- The editor's preview, import, and shared-file endpoints are registered, and
  the preview works with debug mode on (#42).
- `:legal[...]` links the layout configured under basic information (#42).
- A single `product-card` block keeps a card-sized width (#42).
- Category copy sits inside the page container instead of running edge to
  edge, and cards and grids keep space before the next block (#45).
- The editor's media picker shows file names instead of blank rows (#45).
- Specification lists render as a two-column list (#45).

## [0.1.5] - 2026-10-03

### Added

- Shared Carve editor for CMS and product, category, and manufacturer fields,
  with server previews, diagnostics, product/media selection, and reviewed
  HTML/Markdown imports.
- Sales-channel prices, stock labels, cards, grids, specification lists,
  datasheets, media images, snippets, and internal links.
- Include library selection, publication write checks, dependency cache tags,
  and `carve:includes:invalidate` for deployment jobs.
- CMS field mapping, configurable copy placement and external-link behavior,
  automatic typography locale, literal-data escaping for mail, and headless
  CMS component examples.

### Fixed

- Product references respect channel visibility and use SEO URL generation.
  SKU lookups are batched and repeated references are memoized.
- Renderer settings agree across ordinary and context-aware output. Preview
  requests reject stale responses and show failures in a sandboxed iframe.
- Fragment IDs and tab radio groups remain independent across rendered blocks.
- Review HTML uses a block container. Images and tables adapt to narrow screens.
- Diagram versions are pinned, Kroki is configurable, and charts retain data
  alternatives.

## [0.1.4] - 2026-09-20

### Added

- Gated file includes. An administrator sets an absolute `includeRoot`, empty by
  default, which keeps every include directive literal everywhere. With a root
  configured, `carve:render` and the Carve CMS element expand includes; on the
  CMS surface the editor needs the `carve.include_expand` privilege on top of
  CMS editing rights. Product, category and manufacturer fields stay literal
  whoever wrote them. The administration preview now renders through
  `/api/_action/carve/preview` under the editor's own privileges. README, "File
  includes", and `docs/security.md` carry the trust boundary (#35).

### Changed

- Require carve-php `^0.1.9`, the first tag carrying the include pass (#35).
- Lock the admin live preview's engine to carve-js 0.1.7, the newest release the
  declared `^0.1.5` range admits.

### Fixed

- The German plugin label reads `Carve für Shopware` again rather than an ASCII
  transliteration, and `CHANGELOG_de-DE.md` carries real umlauts throughout (#36).

## [0.1.3] - 2026-08-27

### Changed

- Pin the admin live preview's engine into the plugin ZIP:
  `src/Resources/app/administration/package-lock.json` now travels with the
  extension, so the `npm install` behind `shopware-cli extension zip` builds the
  preview against the stated `markup-carve/carve` npm version rather than
  whatever the registry resolves at build time (#21).
- Lock the release artifact to carve-php 0.1.6 and carve-js 0.1.5, the latest
  published engines allowed by the declared ranges at preparation time. The
  administration package now declares `^0.1.5` instead of the historical
  `^0.1.0` floor, so a lockfile refresh cannot silently fall back to an engine
  predating the security release.
- Mermaid, Chart and PlantUML hydration placeholders now carry `role="img"`
  and an accessible name from the current engines; the plugin's integration
  tests assert those attributes rather than the older inaccessible markup.

## [0.1.2] - 2026-08-18

**Superseded - never shipped.** The 0.1.2 release was published without an
installable ZIP and nothing reached the Shopware Community Store, so no merchant
received any of the below. It is left published as the record of what happened;
everything in this section ships in the next release instead. See the 0.1.2
release note and RELEASING.md, "The asset audit".

### Security

- Require carve-php `^0.1.5`, which probes **every** candidate in a list-valued
  URL attribute instead of trusting the value's leading scheme.
  `srcset="safe.png 1x, javascript:alert(1) 2x"` passed the probe on its second
  entry. Upgrade if you render untrusted Carve or import untrusted HTML.

### Changed

- Storefront markup changes with carve-php 0.1.5: a list-table header cell now
  renders as `<th scope="col">` rather than a bare `<th>`, which is what a screen
  reader needs to associate the column. Theme overrides or tests matching on the
  bare tag need updating.

### Added

- Add configurable `:name:` symbol shortcodes with trusted raw-HTML replacement values.

## [0.1.1] - 2026-08-10

### Added
- Opt-in `enablePlantuml` setting: render ` ```plantuml ` / ` ```puml ` fenced blocks as diagrams.
  carve-php emits `<pre class="plantuml">`; since PlantUML has no in-browser renderer, the
  storefront JS POSTs each block to the external Kroki service (`https://kroki.io/plantuml/svg`)
  and inlines the returned SVG as an `<img>` data URI - only when a diagram is present. Off by
  default. Requires `https://kroki.io` in the CSP `connect-src` and `data:` in `img-src`.

### Changed

- Require carve-php `^0.1.4`, including the current security hardening and
  parser/writer convergence fixes.
- Replace the floating code-sniffer dependency with the tagged `^0.6.0` line
  and use stable Composer resolution.
- Replace the deprecated Symfony `services.xml` with `services.yaml`.
- Move CI, drift, and release workflows to the current checkout action runtime.

## [0.1.0] - 2026-07-14

### Added
- Initial public release: render the Carve markup language to safe HTML in Shopware 6.6 and 6.7.
- Eight surfaces: `|carve` / `|carve_text` / `|carve_md` Twig filters; Carve CMS element and block;
  product custom field `carve_body`; category custom field `carve_category_body`; admin live preview
  (carve-js, byte-identical to storefront); transactional mail (`|carve` + `|carve_text`); inline
  `:product[SKU]` references via `|carve_ctx(context)`; and the `carve:render` CLI (HTML / Markdown /
  plain / ANSI).
- Always-on extensions: admonitions, details, list tables, footnotes, autolink, external links
  (`rel="nofollow noopener"` + `target="_blank"`), table of contents, and spoilers (native
  `<details>` block + CSS-blur inline, no JavaScript).
- Plugin settings (Admin -> Extensions -> Carve -> Configure): `allowRawHtml` (default off),
  `livePreview`, `smartQuotes` + `smartQuotesLocale` (20 locales), and opt-in `enableMermaid` /
  `enableCharts` (lazy-load Mermaid.js / Chart.js from a CDN only when a diagram is on the page).
- Storefront `.carve-content` stylesheet covering all rendered constructs.

### Security
- URL-scheme denylist (`javascript:`, `vbscript:`, `data:`, `file:`) and attribute hardening
  (`on*`, `srcdoc`, `formaction`, script-bearing CSS) are always-on baselines from carve-php,
  independent of any setting. `allowRawHtml` governs only raw HTML passthrough and is off by default.
