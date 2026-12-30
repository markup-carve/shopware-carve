# shopware-carve reference

This page documents the plugin surfaces and configuration. Start with the [package README](../README.md) for installation and basic use.

The package uses the `MarkupCarve\Shopware\` namespace. It is pre-1.0, so pin
versions and review the carve-php changelog before upgrading.

## Enabled extensions

The plugin renders with carve-php 0.2. Admonitions, footnotes (including inline `^[...]` notes) and
autolinks in angle brackets (`<https://example.com>`) are core Carve 0.2 syntax. The plugin also
registers these elements on every HTML render (`CarveHostExtensions`). They are pure PHP and need no
extra JavaScript.

| Element | What it does |
|---|---|
| Tabs | The engine's standard `carve.tabs` family: `:::: tabs` with `::: tab "Title"` children renders one radio input, label and panel per tab. No JavaScript. |
| `::: details "Title"` | A native `<details class="details"><summary>Title</summary>...</details>` disclosure. |
| `::: spoiler "Title"`, `:spoiler[text]` | The block becomes `<details class="spoiler">` (collapsed, no JavaScript); the inline form becomes `<span class="spoiler">text</span>`. |
| `::: list-table` | A nested bullet list becomes a `<table>`; `{header-rows=N}` on the block makes the first N rows `<th scope="col">` cells. |
| `::: code-group` | Labeled fences (` ```bash [npm] `) become a CSS radio-tab group with `code-group-radio`, `code-group-label` and `code-group-panel` classes. |
| External links | Absolute `http`/`https` links and `<https://...>` autolinks get `rel` and `target` from the `externalLinksNofollow` and `externalLinksNewTab` settings (default `rel="nofollow noopener" target="_blank"`). A `rel` or `target` the author set wins. |

Bare URLs are text in Carve 0.2 (write `<https://example.com>`). The plugin does not turn on
carve-php's other optional extensions, such as the table of contents.

Config-driven elements (added only when enabled in the plugin settings): locale quotes
(`ShopwareCarve.config.smartQuotes`), Mermaid diagrams (`ShopwareCarve.config.enableMermaid`),
charts (`ShopwareCarve.config.enableCharts`) and PlantUML diagrams
(`ShopwareCarve.config.enablePlantuml`). Mermaid/chart lazy-load their library from a CDN, and
PlantUML renders via the external Kroki service - both only when a diagram is present. See the
Configuration section.

---

## Surfaces

### 1 - Twig filters `|carve`, `|carve_text`, `|carve_md`

**Benefit:** Render Carve to safe HTML, plain text, or Markdown from any theme template. The
universal primitive everything else builds on - safe output with no bolt-on sanitizer; plain and
Markdown variants enable channel reuse (mail, export).

```twig
{# HTML output (safe, is_safe => html) #}
{{ product.translated.description | carve }}

{# Plain text (e.g. for meta descriptions) #}
{{ product.translated.description | carve_text }}

{# Markdown (e.g. for export) #}
{{ product.translated.description | carve_md }}
```

`|carve_text` and `|carve_md` go through carve-php's writer registry (the `plain` and `markdown`
writers). A writer the registry lacks throws `CarveWriterUnavailable`.

For content that contains `:product[SKU]` inline references, use `|carve_ctx(context)` to pass the
sales channel context so product links resolve correctly (see Surface 8).

---

### 2 - Carve CMS element (shopping experiences)

**Benefit:** Drag and drop a safe rich-text block into any CMS page or product layout via the admin.
Non-developers author headings, bold text, tables, and admonitions with zero XSS surface and no
code execution.

Add the element type `carve` from the element panel in the Shopping Experiences editor. The element
renders its `content` field through `CarveRenderer::toHtml()` server-side. The admin config panel
shows a server preview (Surface 6).

---

### 3 - Product custom field `carve_body`

**Benefit:** Structured, diffable, translator-friendly product copy rendered under the product
description on the storefront. Source is plain text (versionable in git); identical in admin
preview and storefront.

After running migrations (see Install), a `carve_body` text area appears on the product detail
admin page. The plugin's storefront override renders it below the core description:

```twig
{# storefront/page/product-detail/description.html.twig - rendered automatically #}
{{ product.customFields.carve_body | carve }}
```

---

### 4 - Category custom field `carve_category_body`

**Benefit:** Safe rich text for category landing copy - same safety and determinism as product
fields but on category pages.

The plugin adds a `carve_category_body` field to category entities (via migration) and renders it in the
category CMS listing template automatically.

---

### 5 - Manufacturer/brand custom field `carve_manufacturer_body`

**Benefit:** Authored brand copy on the manufacturer entity - same Carve safety and admin UX as
the product and category fields.

The migration adds a `carve_manufacturer_body` text area to `product_manufacturer` entities in the
`carve` custom field set. It appears in the manufacturer admin form after running migrations.

Shopware core has no dedicated storefront manufacturer page and no stable override block that
renders manufacturer copy as rich text. The field is therefore **filter-only**: theme developers
render it at whatever point the brand is shown in their layout:

```twig
{# In any storefront template that has the manufacturer in scope #}
{% if product.manufacturer.translated.customFields.carve_manufacturer_body %}
    <div class="carve-content carve-manufacturer-description">
        {{ product.manufacturer.translated.customFields.carve_manufacturer_body|carve }}
    </div>
{% endif %}
```

For product references inside the manufacturer copy, use `|carve_ctx(context)` instead of `|carve`.

---

### 6 - Administration editor and preview

CMS slots and plugin custom fields use the shared `carve-editor` component.
Preview HTML comes from the PHP renderer, with diagnostics and include dependency
metadata. The diagnostics are carve-php's lint rules that are on (the defaults
plus the `lintRules` setting, see Surface 13), with the enabled extensions
passed in, plus a fragment-link check against the
rendered preview. When included files resolve, reference findings are dropped,
since the included content can define those targets. Select a sales channel for product resolution and guest pricing.
Requests are debounced and older responses cannot replace newer results.
The HTML is displayed in a sandboxed iframe with basic preview styles.

See [Authoring](authoring.md) for field mapping, product and media selection,
conversion, translations, and preview limits.

---

### 7 - Transactional mail rendering

**Benefit:** One Carve source feeds both the HTML part and the plain-text part of a multipart mail.
Use `carve_escape` for literal values interpolated into mail source.

See [`docs/mail.md`](mail.md) for the full setup. Short example:

```twig
{# HTML part of a mail template #}
{% set body %}
== Order {{ order.orderNumber }}

Dear {{ order.orderCustomer.firstName|carve_escape }},

your order is on its way.
{% endset %}
{{ body | carve }}

{# Plain-text part of the same mail template #}
{{ body | carve_text }}
```

---

### 8 - Commerce inline type `:product[SKU]`

**Benefit:** Authors embed a live product reference (link with translated name) inline in any Carve
content, resolved against the current sales channel at render time. Markdown has no safe,
first-class way to embed live commerce entities in authored copy.

Use the `|carve_ctx(context)` filter (available in storefront templates as `context`) rather than
the plain `|carve` filter when the content may contain product references:

```twig
{{ product.customFields.carve_body | carve_ctx(context) }}
```

Unknown or out-of-stock SKUs degrade gracefully to inert text - no exceptions thrown.

---

### 9 - Product reviews (UGC)

**Benefit:** Shopware lets customers write review text as plain text; with this surface,
review bodies are rendered as rich Carve HTML using a hardened profile so customers can
use basic formatting (bold, italic, links, lists) without introducing XSS or structural
noise (no headings, no images, no raw HTML).

Enable via `ShopwareCarve.config.renderReviews` (default `false`). When enabled, the
plugin's storefront override of `component/review/review-item.html.twig` passes
`review.content` through the `|carve_ugc` filter instead of escaping it as plain text.
When disabled, the template falls back to `{{ review.content|e }}` - the same safe
output as unmodified Shopware.

```twig
{# Rendered automatically when renderReviews is on - no manual change needed #}
{{ review.content|carve_ugc }}
```

The `|carve_ugc` filter always uses:
- **Safe mode on** - raw HTML is never passed through, regardless of the global
  `allowRawHtml` setting.
- **Comment profile** - headings, images, tables, footnotes, raw HTML blocks, divs,
  thematic breaks, and math are all denied and degrade to plain text. Only basic inline
  formatting and block-level paragraphs, lists, blockquotes, and code blocks are allowed.
  The `rel` of external links includes `nofollow ugc`. This is enforced unconditionally - the global
  `profile` config has no effect on `|carve_ugc`.

Note: Shopware has a built-in product review system but no native Q&A. For Q&A rendering
you would need a dedicated Q&A plugin that exposes review-like entities; wire those to
`|carve_ugc` in the same way.

---

### 10 - Multi-target CLI `carve:render`

**Benefit:** Render a `.crv` file or piped source to HTML, Markdown, plain text, or ANSI from the
console. Write once, show anywhere: storefront, email, terminal, and export from a single source.

```bash
# Render to HTML
bin/console carve:render path/to/content.crv --html

# Render to plain text
bin/console carve:render path/to/content.crv --plain

# Render to Markdown
bin/console carve:render path/to/content.crv --md

# Render with ANSI color (terminal output)
# (--term, not --ansi: the latter is reserved by Symfony's console to force color globally)
bin/console carve:render path/to/content.crv --term
```

`--plain`, `--md` and `--term` use carve-php 0.2's text, Markdown and ANSI writers.

### 11 - Lint, format and migrate from the console

`carve:lint` reports the diagnostics the editor preview shows. Without
arguments it reads the Carve source of every product, category and manufacturer
field and every static Carve CMS element (live version, all languages). Pass
`--entity` to narrow it, or file paths to lint files instead. It exits non-zero
when it finds a problem, so it can gate a deployment.

```bash
bin/console carve:lint
bin/console carve:lint --entity product --entity cms
bin/console carve:lint content/page.crv
bin/console carve:lint --include-root content content/page.crv
```

With `--include-root`, the given files are linted together with what their
include directives pull in from below that root, and findings in an included
file name that file.

Locations read `entity:id:languageId:field:line:column`.

`carve:fmt` prints files in canonical form. `--write` rewrites them in place,
`--check` fails without changing them, and `--align-tables` pads pipe-table
cells so the columns line up. Pass `-` to read stdin. The canonical form writes
every thematic break as `***`, table headers as `|=` cells, and cell alignment
inside the cell's braces (`|={>} Price |`). It does not migrate the 0.1 prefixes
`|=<`, `|=~` and `|=>`: since 0.2.0 the sign after `|=` is cell text. Rewrite
`|=> Price |` as `|={>} Price |` by hand.

```bash
bin/console carve:fmt --check --align-tables content/*.crv
```

`carve:convert` migrates the HTML `description` of products, categories and
manufacturers into their Carve field. It is a dry run unless you pass
`--write`, and prints the import report for each description. A conversion
whose report has a warning (content that cannot be carried over, such as a
`<video>` element) is skipped unless you pass `--accept-losses`; info-level
notes show with `-v`. Fields that already hold Carve source are kept unless you
pass `--overwrite`. Writes go through the DAL, so indexing and cache
invalidation run as for an admin save. The HTML description stays in place; set
the product placement to *Replace the description* once the copy is reviewed.

```bash
bin/console carve:convert                       # dry run, all three entities
bin/console carve:convert --entity product --write
bin/console carve:convert page.html             # convert one file to stdout
bin/console carve:convert notes.md              # GitHub Flavored Markdown to stdout
```

A `.md` file, `--from=markdown` and `--from=gfm` read GitHub Flavored Markdown,
as the 0.1 command did, so tables, task lists and strikethrough convert.

### 12 - Lint on save

With `lintOnSave` on, an admin or API write is rejected while the Carve source
it stores has lint findings. It covers the three custom fields and static Carve
CMS elements, and reports each finding as a validation error on the field.
Fragment links are not checked, because their target can live elsewhere on the
storefront page. System writes, such as migrations and `carve:convert`, pass.
The setting is off by default: turning it on means existing content with
findings cannot be saved until it is fixed, so run `carve:lint` first.
Migration notices, such as a `---` thematic break (`thematic-break-spelling`)
or a deprecated alignment prefix such as `|=>` (`deprecated-cell-alignment`),
count only for content whose frontmatter declares `carve: 0.1`. They block the
save until the source is rewritten as `***` or `|={>}`.
Since carve-php 0.2.4 a table with a Markdown separator row such as `|---|---|`
is a finding too (`markdown-table-separator-row`) and blocks the save. Carve
reads that row as table content: mark the header cells with `|=` and delete it.
Layout overrides stored on products and categories (`slotConfig`) are not
checked.

### 13 - Lint rules

Since carve-php 0.2.3 the style rules are opt-in: `block-opener-overindented`,
`fence-closer-indented`, `figure-group-single-panel`, `heading-marker-mixed`,
`list-item-block-overindented`, `plus-attach`, `slash-emphasis-across-lines`
and `table-column-arity` no longer report unless you turn them on. The
`lintRules` setting turns a rule on or off for the editor preview, lint on save
and `carve:lint`, one `rule-id = on` or `rule-id = off` per line. Lines that
start with `#` are comments. The setting is read from the global plugin
configuration (All Sales Channels), so the preview, the save check and the
console report the same findings.

`markdown-table-separator-row` is on by default since carve-php 0.2.4. Set
`markdown-table-separator-row = off` to save such tables unchanged.

```text
# style checks this shop wants
heading-marker-mixed = on
table-column-arity = on
# links to reference definitions kept for later
unused-link-reference-definition = off
```

With that setting, a source that mixes `= One` and `# Two` headings reports
`heading-marker-mixed` in the preview, and `lintOnSave` rejects it. A line with
an unknown rule id, a state other than `on` or `off`, or a `platform-*` rule
turned on (those also need a platform option the plugin does not set) is
skipped; `carve:lint`
prints a `Skipped lintRules line` notice for it. Set it from the console with:

```bash
bin/console system:config:set ShopwareCarve.config.lintRules "heading-marker-mixed = on"
```

---

## Using `|carve` in your own templates

The `|carve`, `|carve_text`, `|carve_md`, `|carve_ctx`, and `|carve_ugc` filters are registered
globally in the Twig environment. They work in any Shopware template surface - storefront themes,
transactional mail templates, Flow Builder mail bodies, document (invoice/delivery note) templates,
and on any custom entity's text field. No extra configuration is needed beyond installing the plugin.

**Custom storefront template** - render any text field from any entity:

```twig
{# Any storefront .html.twig with a Carve source in scope #}
{{ myEntity.translated.someCarveField|carve }}

{# With :product[SKU] inline references resolved against the current sales channel #}
{{ myEntity.translated.someCarveField|carve_ctx(context) }}
```

**Flow Builder / mail template** - one source, two mail parts:

```twig
{# HTML part of an email template #}
{% set body = order.customFields.carve_message_body ?? '' %}
{{ body|carve }}

{# Plain-text part of the same email template #}
{{ body|carve_text }}
```

**Document (invoice / delivery note) template** - same filter, works in Twig-based document
overrides. Because documents are rendered once and stored as PDF, cache the output when the source
is long:

```twig
{# In a custom document Twig override #}
{% set manufacturerCopy = order.lineItems.first.product.manufacturer.translated.customFields.carve_manufacturer_body ?? '' %}
{% if manufacturerCopy %}
    {{ manufacturerCopy|carve }}
{% endif %}
```

The manufacturer field added by the `carve_manufacturer_body` migration (Surface 5 above) follows
the same pattern - set the source in the admin, render it wherever your theme shows the brand.

### Building your own elements

Use the [built-in commerce elements](authoring.md) for prices, stock, cards,
media, snippets, and internal links. The [custom-element guide](custom-elements.md)
shows render hooks and the current integration points for shop-specific behavior.

---

## Install

### Prerequisites

Both libraries are published, so Composer and npm resolve them normally - no path
repository and no local clone.

#### PHP dependency: carve-php

Pulled in by the plugin's own `composer.json` as the published
`markup-carve/carve-php` 0.2 series:

```bash
composer require markup-carve/shopware-carve
```

Verify the library loaded correctly:

```php
<?php
var_dump(class_exists('MarkupCarve\\Carve\\Carve')); // bool(true)
```

#### Administration build

```bash
cd custom/plugins/ShopwareCarve/src/Resources/app/administration
npm ci
```

The editor calls the authenticated PHP preview endpoint. Preview and storefront
use the same parser and converter settings, so there is no separate JavaScript
Carve engine to install or keep in sync.

---

### Plugin installation

```bash
# Activate the plugin
bin/console plugin:install --activate ShopwareCarve

# Run migrations (adds carve_body to products, carve_category_body to categories)
bin/console database:migrate --all ShopwareCarve

# Build the admin (required for CMS element and live preview)
bin/console bundle:dump
bin/build-administration.sh
bin/console assets:install

# Compile storefront theme (picks up carve-content styles)
bin/console theme:compile

# Clear cache
bin/console cache:clear
```

---

## Configuration

Access the plugin settings via Admin - Extensions - My extensions - Carve - Configure.

| Key | Default | Description |
|-----|---------|-------------|
| `ShopwareCarve.config.allowRawHtml` | `false` | Allow raw HTML passthrough (see Security note below). |
| `ShopwareCarve.config.livePreview` | `true` | Show instant preview while editing a Carve CMS element in the admin. |
| `ShopwareCarve.config.symbols` | empty | Map `:name:` shortcodes to configured replacements, one `name=value` per line. See Symbol shortcodes below. |
| `ShopwareCarve.config.smartQuotes` | `false` | Smart quotes (typographic): Converts straight quotes to locale-correct typographic quotes. |
| `ShopwareCarve.config.smartQuotesLocale` | `en` | Smart-quote language: Sets the locale for typographic quotes. Only applies when `smartQuotes` is enabled. Supported locales: en, de, de-CH, fr, es, it, pt, nl, pl, ru, uk, cs, hu, sv, da, fi, nb, nn, ja, zh. |
| `ShopwareCarve.config.profile` | `none` | Content profile: restricts which Carve elements appear in HTML output. Options: `none`, `article`, `comment`, `minimal`. See Content profile section below. |
| `ShopwareCarve.config.enableMermaid` | `false` | Lazy-load Mermaid.js from CDN and render ` ```mermaid ` blocks as diagrams. CDN must be in CSP. |
| `ShopwareCarve.config.enableCharts` | `false` | Lazy-load Chart.js from CDN and render ` ```chart ` blocks as charts. CDN must be in CSP. |
| `ShopwareCarve.config.enablePlantuml` | `false` | Render ` ```plantuml ` (and ` ```puml `) blocks as diagrams via the external Kroki service (`https://kroki.io`). Kroki must be in CSP `connect-src`; `img` must allow `data:`. |
| `ShopwareCarve.config.renderReviews` | `false` | Render product review text as Carve HTML (comment profile, always hardened). See Surface 9. |
| `ShopwareCarve.config.enableReviewAggregates` | `false` | Resolve published review counts and ratings for up to 12 products per document. Used by `:rating[SKU]` and `:reviews-summary[SKU]`. |
| `ShopwareCarve.config.includeRoot` | empty | Absolute containment root for file includes. Empty keeps every directive literal. See File includes below. |
| `ShopwareCarve.config.lintOnSave` | `false` | Reject admin and API saves whose Carve source has lint findings. See Surface 12. |
| `ShopwareCarve.config.lintRules` | empty | Turn lint rules on or off, one `rule-id = on` or `rule-id = off` per line. See Surface 13. |
| `ShopwareCarve.config.externalLinksNofollow` | `true` | Add `nofollow` to external links. See Enabled extensions above. |
| `ShopwareCarve.config.externalLinksNewTab` | `true` | Open external links in a new tab. |
| `ShopwareCarve.config.productPlacement` | `append` | Place product copy after (`append`) or `before` the description, or `replace` the description. |
| `ShopwareCarve.config.categoryPlacement` | `before` | Place category copy `before` or `after` the CMS layout. |
| `ShopwareCarve.config.krokiUrl` | `https://kroki.io/plantuml/svg` | Kroki PlantUML endpoint, for example a self-hosted one. |

### File includes

Set a global absolute `includeRoot` to enable contained file transclusion in
static Carve CMS slots. Saving include-bearing CMS source or layout overrides
requires `carve.include_expand`. Entity fields, mapped CMS values, and reviews
keep directives literal. The CLI roots file input at the document's directory.

The editor lists shared `.crv` files, accepts section selection and heading shift,
and reports dependencies and warnings. Pages receive include cache tags. Run
`bin/console carve:includes:invalidate` after deploying changes to the library.
See [Shared content with includes](includes.md) for translated libraries,
permissions, examples, and targeted invalidation.

### allowRawHtml

Controls whether authored raw HTML (fenced ` ```=html ` blocks and inline `` `...`{=html} `` spans)
is passed through to the output or escaped. Default: `false` (raw HTML is escaped).

Note that the following protections are **always on** regardless of this setting - they are a
baseline provided by carve-php and are not governed by `allowRawHtml`:

- `javascript:`, `data:`, `vbscript:`, and `file:` URL schemes are neutralized.
- `on*` event attributes, `srcdoc`, and `formaction` are stripped.

**Enable `allowRawHtml` only if every content author is fully trusted.** Enabling it while the
`|carve` filter is registered as `is_safe => html` creates a stored XSS vector - any author can
inject arbitrary HTML (including `<script>` tags) into the storefront.

### livePreview

When `true` (default), the administration editor shows server-rendered preview
HTML and diagnostics. Set it to `false` to disable preview requests.

### Symbol shortcodes

`ShopwareCarve.config.symbols` maps shortcodes such as `:rocket:` to replacements. Enter one
`name=value` mapping per line, for example:

```text
rocket=🚀
warning=<span class="warning-icon">!</span>
```

Whitespace around the name and value is trimmed. Blank lines and lines without `=` are ignored.
Names use carve-php's shortcode grammar: they must start with an ASCII letter or `_`, followed by
ASCII letters, digits, `_`, or `-`. Invalid names are ignored, and unmapped shortcodes remain
literal.

**Security warning:** symbol values are trusted raw HTML. carve-php inserts them verbatim and
unescaped, in editorial content; safe mode does not sanitize these configured
values. Reviews exclude the symbol map and leave shortcodes literal. Only administrators who understand that the values become executable storefront markup
should edit this setting. Never populate it from user-authored content.

### smartQuotes

carve-php 0.2 always writes English typographic quotes in HTML. When `true`, the plugin rewrites
them to the quote style of `smartQuotesLocale` (for example `„...“` for `de`). Apostrophes, code,
and quote characters typed as `„` or `“` stay as written. Only affects HTML output
(`|carve`, `|carve_ctx`).

Default: `false`.

### smartQuotesLocale

Sets the locale used to choose typographic quote characters. Only takes effect when `smartQuotes`
is `true`.

Default: `en` (English curly quotes: `"..."` / `'...'`).

Supported locales:

| Locale | Description |
|--------|-------------|
| `en` | English |
| `de` | German (de) |
| `de-CH` | German (Switzerland) |
| `fr` | French |
| `es` | Spanish |
| `it` | Italian |
| `pt` | Portuguese |
| `nl` | Dutch |
| `pl` | Polish |
| `ru` | Russian |
| `uk` | Ukrainian |
| `cs` | Czech |
| `hu` | Hungarian |
| `sv` | Swedish |
| `da` | Danish |
| `fi` | Finnish |
| `nb` | Norwegian Bokmal |
| `nn` | Norwegian Nynorsk |
| `ja` | Japanese |
| `zh` | Chinese |

Set `smartQuotesLocale` to `auto` to derive it from the sales-channel content language.

### enableMermaid

When `true`, ` ```mermaid ` fenced code blocks are rendered as interactive Mermaid diagrams.
The Mermaid.js library is lazy-loaded from jsDelivr CDN (`https://cdn.jsdelivr.net/npm/mermaid@11.17.2/dist/mermaid.esm.min.mjs`)
only when at least one `<pre class="mermaid">` element is present on the page.

Default: `false`.

### enableCharts

When `true`, ` ```chart ` fenced code blocks (containing a Chart.js config as JSON) are rendered
as charts. The Chart.js library is lazy-loaded from jsDelivr CDN (`https://cdn.jsdelivr.net/npm/chart.js@4.5.1/+esm`)
only when at least one `<div class="chart">` element is present on the page.

Default: `false`.

### enablePlantuml

When `true`, ` ```plantuml ` (and ` ```puml `) fenced code blocks are rendered as diagrams.
carve-php emits `<pre class="plantuml">SOURCE</pre>`; PlantUML has no in-browser renderer, so the
storefront JS sends each block's source to the external **Kroki** service
(`https://kroki.io/plantuml/svg`, HTTP POST as `text/plain`) only when at least one
`<pre class="plantuml">` element is present on the page. The returned SVG replaces the `<pre>`
with an inline `<img src="data:image/svg+xml;base64,...">`. No client library is loaded (Kroki
needs none). On a network/service error the original code block stays visible.

> [!IMPORTANT]
> The diagram source is transmitted to the public `kroki.io` service. If your content is
> confidential, [self-host Kroki](https://docs.kroki.io/kroki/setup/install/) and set
> `ShopwareCarve.config.krokiUrl` to its PlantUML endpoint.

Default: `false`.

### profile (Content profile)

Restricts which Carve node types are rendered in HTML output. Use `comment` or `minimal` for
untrusted user content such as product reviews, Q&A answers, or any other UGC surface. Disallowed
elements degrade to plain text. Applies to HTML output only (`|carve`, `|carve_ctx`).

Default: `none` (no restriction; carve-php 0.2 renders it as the `full` profile).

| Value | Name | What it restricts |
|-------|------|-------------------|
| `none` | None | No restrictions. All Carve elements render normally. |
| `article` | Article | Denies raw HTML blocks and inline raw HTML only. All other formatting (headings, images, tables, footnotes, etc.) is allowed. Suitable for blog posts and articles from trusted authors who must not embed scripts. |
| `comment` | Comment (UGC) | Allows only basic inline formatting (bold, italic, strikethrough, code, links, insert/delete/highlight/superscript/subscript) and block-level paragraphs, lists, blockquotes, and code blocks. Denies headings, images, tables, footnotes, raw HTML, divs, sections, definition lists, thematic breaks, and math. Links get `rel="nofollow ugc"`. Max nesting depth: 4. |
| `minimal` | Minimal (inline only) | Allows basic inline formatting (bold, italic, strikethrough, code, insert/delete/superscript/subscript, soft/hard breaks) and block-level paragraphs and lists only. Denies links, images, headings, tables, blockquotes, footnotes, raw HTML, and all advanced elements. Max nesting depth: 2. Suitable for chat messages and micro-posts. |
| `full` | Full | Explicitly marks all features as allowed. Functionally equivalent to `none` but records intent. Use for trusted admin content. |

#### Custom profiles

carve-php 0.2 has only the four named profiles; the 0.1 `Profile` builder for custom profiles is
gone. To restrict output further, decorate `CarveRenderer` and post-process the HTML, or register a
render hook (see [custom elements](custom-elements.md)).

### CDN, Kroki and CSP

When either `enableMermaid` or `enableCharts` is turned on, the storefront loads the
corresponding library from `https://cdn.jsdelivr.net`. If your shop enforces a Content Security
Policy, add `https://cdn.jsdelivr.net` to both `script-src` and `connect-src`.

When `enablePlantuml` is turned on, the storefront instead POSTs the diagram source to the
external Kroki service at `https://kroki.io` and inlines the returned SVG as an `<img>` data URI
(no library is loaded). For a CSP, add:

- `https://kroki.io` to `connect-src` (the `fetch` POST), and
- `data:` to `img-src` (the inlined SVG data URI).

If you self-host Kroki, substitute your own origin for `https://kroki.io` in both the CSP and set `krokiUrl`.

---

## Security note

The `|carve` and `|carve_ctx` filters are marked `is_safe => html` - meaning Twig will not
double-escape their output. This is safe because carve-php provides always-on hardening that
cannot be disabled by any plugin setting:

- `javascript:`, `data:`, `vbscript:`, and `file:` URL schemes are neutralized.
- `on*` event attributes, `srcdoc`, and `formaction` are stripped.
- Parse depth and input size are bounded against DoS.

The only thing the `ShopwareCarve.config.allowRawHtml` setting controls is whether authored raw
HTML (fenced ` ```=html ` blocks and inline `` `...`{=html} `` spans) is passed through or
escaped. By default (`allowRawHtml = false`) raw HTML is escaped and cannot reach the output.

**Enable `allowRawHtml` only if all content authors are fully trusted.** Enabling it while
`is_safe => html` is in the Twig filter registration creates a stored XSS vector - authors can
inject arbitrary HTML including `<script>` tags into the storefront.

---

## Shopware version support

| Shopware | Supported |
|---|---|
| 6.6.x | Yes |
| 6.7.x | Yes |
| < 6.6 | No |

Each supported line has its own CI leg that installs that line by name and reads the
installed version back, so a row here is a measured claim rather than a declared one. A
red leg therefore means support for that line is currently unverified - including when
the cause is upstream, such as Composer refusing a release over a security advisory.

The 6.6 legs run in [`ci.yml`](../.github/workflows/ci.yml). The 6.7 legs run
in [`shopware-67.yml`](../.github/workflows/shopware-67.yml) on pull requests.
Both verify the installed Shopware line and run tests and static analysis.
Security-advisory installation failures remain visible in the relevant leg.

See [Authoring](authoring.md) for newer commerce syntax and configuration.

## Development

Run `composer check` and the checks in the [storefront JavaScript workflow](../.github/workflows/storefront-js.yml) before submitting changes.
