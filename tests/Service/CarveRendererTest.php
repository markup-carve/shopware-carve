<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Shopware\Service\CarveConverterFactory;
use MarkupCarve\Shopware\Service\CarveImport;
use MarkupCarve\Shopware\Service\CarveRenderer;
use MarkupCarve\Shopware\Service\CarveSetup;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class CarveRendererTest extends TestCase
{
    private CarveRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new CarveRenderer($this->makeConfigMock(null));
    }

    public function testReferenceLintUsesTheRenderingFactoryExtensionsAndContext(): void
    {
        $factory = $this->createMock(CarveConverterFactory::class);
        $factory->expects(self::once())->method('create')->with('channel', 'de')
            ->willReturn(new CarveSetup(['headingIds' => 'ascii']));
        $renderer = new CarveRenderer($this->makeConfigMock(null), factory: $factory);
        $warnings = $renderer->lint("# Café\n\n[read](#Cafe)", 'channel', 'de');
        self::assertNotContains('broken-fragment-link', array_map(static fn ($warning): string => $warning->rule, $warnings));
    }

    public function testBlankReturnsEmpty(): void
    {
        self::assertSame('', $this->renderer->toHtml(null));
        self::assertSame('', $this->renderer->toHtml('   '));
    }

    public function testRendersBasicMarkup(): void
    {
        $html = $this->renderer->toHtml('*bold* text');
        self::assertStringContainsString('<strong>bold</strong>', $html);
    }

    public function testPublishedEngineRendersDocumentSurfacesThroughPluginEntry(): void
    {
        $source = <<<'CARVE'
{#sample}
= Sample

|= Name |= Qty |
| Apples | 2 |

[Guide](https://example.com)

--> <==> <=>

```php
<?php echo 1;
```

```js
const n = 1;
```

```carve
= Nested
```
CARVE;
        $html = $this->renderer->toHtml($source);

        self::assertStringContainsString('<section id="sample">', $html);
        self::assertStringContainsString('<th scope="col">Name</th>', $html);
        self::assertStringContainsString('href="https://example.com"', $html);
        self::assertStringContainsString('<p>→ ⇔ &lt;=&gt;</p>', $html);
        foreach (['php', 'js', 'carve'] as $language) {
            self::assertStringContainsString('class="language-' . $language . '"', $html);
        }

        $tree = $this->renderer->converter()->parse($source);
        $encoded = Carve::encodeTree($tree);
        self::assertStringContainsString('"astVersion":"3.0"', $encoded);
        self::assertStringContainsString('"attrs":{"id":"sample"}', $encoded);
        self::assertSame($html, $this->renderer->toHtml(CarveImport::convert('html', $html)['source']));
    }

    public function testMappedSymbolShortcodeIsReplacedAndUnmappedIsLiteral(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, symbols: 'rocket=🚀'));

        $html = $renderer->toHtml(':rocket: :unknown:');

        self::assertStringContainsString('🚀', $html);
        self::assertStringContainsString(':unknown:', $html);
        self::assertStringNotContainsString(':rocket:', $html);
    }

    public function testMalformedSymbolLinesAreIgnoredAndWhitespaceIsTrimmed(): void
    {
        $symbols = "\nmissing equals\n  rocket = 🚀  \n";
        $renderer = new CarveRenderer($this->makeConfigMock(null, symbols: $symbols));

        $html = $renderer->toHtml(':rocket: :missing:');

        self::assertStringContainsString('🚀', $html);
        self::assertStringContainsString(':missing:', $html);
    }

    /**
     * The name guard is asserted on the parsed map, not on rendered output.
     * carve-php would not match a malformed shortcode anyway, so an output-only
     * assertion passes with the guard removed and proves nothing. What the guard
     * actually does is keep anything outside the shortcode grammar from reaching
     * carve-php's raw symbol renderer, and that is visible only in the map.
     *
     * @return void
     */
    public function testInvalidSymbolNamesNeverReachTheSymbolMap(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(
            null,
            symbols: "bad name=<script>alert(1)</script>\n9lead=x\n<img src=x>=y\nok_one=A\n  spaced  =  B  ",
        ));

        $factory = new CarveConverterFactory($this->makeConfigMock(null, symbols: "bad name=<script>alert(1)</script>\n9lead=x\n<img src=x>=y\nok_one=A\n  spaced  =  B  "));
        $method = new ReflectionMethod($factory, 'symbols');
        $symbols = $method->invoke($factory, null);

        self::assertSame(['ok_one' => 'A', 'spaced' => 'B'], $symbols);
    }

    public function testMalformedSymbolLinesAreIgnored(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, symbols: "\n   \nnoequals\nrocket=X\n"));

        $factory = new CarveConverterFactory($this->makeConfigMock(null, symbols: "\n   \nnoequals\nrocket=X\n"));
        $method = new ReflectionMethod($factory, 'symbols');

        self::assertSame(['rocket' => 'X'], $method->invoke($factory, null));
    }

    public function testNeutralizesJavascriptScheme(): void
    {
        $html = $this->renderer->toHtml('[x](javascript:alert(1))');
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testEscapesRawScript(): void
    {
        $html = $this->renderer->toHtml('<script>alert(2)</script>');
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testPlainTextStripsFormatting(): void
    {
        $text = $this->renderer->toText('*bold*');
        self::assertStringNotContainsString('<strong>', $text);
        self::assertStringContainsString('bold', $text);
    }

    public function testMarkdownRoundTrips(): void
    {
        $md = $this->renderer->toMarkdown('*bold*');
        self::assertStringContainsString('bold', $md);
    }

    public function testRawHtmlAllowedViaConfig(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(true));

        // Raw HTML block (``` =html fence) passes through unescaped when allowRawHtml is true.
        $rawHtmlSource = "``` =html\n<script>alert(2)</script>\n```";
        $html = $renderer->toHtml($rawHtmlSource);

        self::assertStringContainsString('<script>', $html);
    }

    public function testSmartQuotesUsesConfiguredLocale(): void
    {
        // carve-php emits English-style typographic quotes by default, so an "en" locale
        // would look identical whether or not the extension is wired. Use "de" instead:
        // German opens with U+201E (low double quote), which only appears when the
        // SmartQuotesExtension is actually added with the configured locale.
        $renderer = new CarveRenderer($this->makeConfigMock(null, true, 'de'));

        $html = $renderer->toHtml('"hi"');

        // U+201E DOUBLE LOW-9 QUOTATION MARK (German opening quote) proves the extension
        // was added with locale "de".
        self::assertStringContainsString("\u{201E}", $html);
        // The plain ASCII double quote must not survive.
        self::assertStringNotContainsString('"', $html);
    }

    public function testSmartQuotesDisabledKeepsDefaultStyle(): void
    {
        // With smart quotes off, no locale extension is added, so the default
        // English-style opening quote (U+201C) is used and the German low quote
        // (U+201E) must not appear.
        $renderer = new CarveRenderer($this->makeConfigMock(null, false, 'de'));

        $html = $renderer->toHtml('"hi"');

        self::assertStringContainsString("\u{201C}", $html);
        self::assertStringNotContainsString("\u{201E}", $html);
    }

    public function testSmartQuotesAcceptsStringTrueFromCliConfig(): void
    {
        // Shopware's system:config:set and config imports store booleans as strings.
        // The configBool() helper must accept string "true" just as it does real bool true.
        // When smartQuotes is the string "true" with locale "de", the German low quote (U+201E)
        // must appear, proving the SmartQuotesExtension was added with the configured locale.
        $renderer = new CarveRenderer($this->makeConfigMock(null, 'true', 'de'));

        $html = $renderer->toHtml('"x"');

        // String "true" must enable the extension, producing German low-9 quote.
        self::assertStringContainsString("\u{201E}", $html);
        self::assertStringNotContainsString('"', $html);
    }

    public function testAdmonitionRendersWithCorrectClasses(): void
    {
        // AdmonitionExtension emits <div class="admonition warning" role="alert">
        // with a <p class="admonition-title"> child when defaultTitle is true (the default).
        $html = $this->renderer->toHtml("::: warning\nWatch out!\n:::");

        self::assertStringContainsString('class="admonition warning"', $html);
        // 0.2 (C2-H-154): an admonition is an <aside> named by its kind label; it has no role="alert"
        // and writes <p class="admonition-title"> only for a title on the opener.
        self::assertStringContainsString('<aside class="admonition warning" aria-label="Warning">', $html);
        self::assertStringContainsString('class="admonition-title"', $this->renderer->toHtml("::: warning \"Careful\"\nWatch out!\n:::"));
    }

    public function testListTableRendersAsTable(): void
    {
        // ListTableExtension converts ::: list-table blocks to real <table> markup.
        $source = implode("\n", [
            '{header-rows=1}',
            '::: list-table',
            '- - Product',
            '  - Price',
            '- - Widget',
            '  - 9.99',
            ':::',
        ]);

        $html = $this->renderer->toHtml($source);

        self::assertStringContainsString('<table', $html);
        self::assertStringContainsString('<th scope="col">', $html);
        self::assertStringContainsString('<td>', $html);
        // Must not fall back to a plain div wrapper.
        self::assertStringNotContainsString('class="list-table"', $html);
    }

    public function testMermaidEnabledEmitsHydrationMarkup(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, null, null, true, null));

        $html = $renderer->toHtml("``` mermaid\ngraph LR\nA --> B\n```");

        // Diagram placeholders are named images before the client hydrates them.
        self::assertStringContainsString('<pre class="mermaid" role="img" aria-label="mermaid">', $html);
        // Must NOT fall back to a plain code block
        self::assertStringNotContainsString('<code class="language-mermaid">', $html);
    }

    public function testMermaidDisabledByDefaultYieldsCodeBlock(): void
    {
        // Default renderer (enableMermaid = null/false) must not emit the hydration markup
        $html = $this->renderer->toHtml("``` mermaid\ngraph LR\nA --> B\n```");

        self::assertStringNotContainsString('<pre class="mermaid">', $html);
        self::assertStringContainsString('<code', $html);
    }

    public function testChartEnabledEmitsHydrationMarkup(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, null, null, null, true));

        $json = '{"type":"bar","data":{"labels":["A"],"datasets":[{"data":[1]}]}}';
        $html = $renderer->toHtml("``` chart\n{$json}\n```");

        self::assertStringContainsString('<div class="chart" role="img" aria-label="chart">', $html);
        self::assertStringContainsString('<script type="application/json">', $html);
        self::assertStringNotContainsString('<code class="language-chart">', $html);
    }

    public function testChartsDisabledByDefaultYieldsCodeBlock(): void
    {
        $html = $this->renderer->toHtml("``` chart\n{\"type\":\"bar\"}\n```");

        self::assertStringNotContainsString('<div class="chart">', $html);
        self::assertStringContainsString('<code', $html);
    }

    public function testPlantumlEnabledEmitsHydrationMarkup(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, null, null, null, null, null, true));

        $html = $renderer->toHtml("``` plantuml\n@startuml\nA -> B\n@enduml\n```");

        self::assertStringContainsString('<pre class="plantuml" role="img" aria-label="plantuml">', $html);
        // Must NOT fall back to a plain code block
        self::assertStringNotContainsString('<code class="language-plantuml">', $html);
    }

    public function testPlantumlDisabledByDefaultYieldsCodeBlock(): void
    {
        // Default renderer (enablePlantuml = null/false) must not emit the hydration markup
        $html = $this->renderer->toHtml("``` plantuml\n@startuml\nA -> B\n@enduml\n```");

        self::assertStringNotContainsString('<pre class="plantuml">', $html);
        self::assertStringContainsString('<code', $html);
    }

    public function testSpoilerBlockRendersAsNativeDetails(): void
    {
        // SpoilerExtension converts ::: spoiler "Title" to a native <details> disclosure
        // widget that is collapsed by default - no JS required.
        $html = $this->renderer->toHtml("::: spoiler \"My Secret\"\nHidden content.\n:::");

        self::assertStringContainsString('<details class="spoiler">', $html);
        self::assertStringContainsString('<summary>My Secret</summary>', $html);
        self::assertStringContainsString('Hidden content.', $html);
        // Must not fall back to a plain div wrapper.
        self::assertStringNotContainsString('<div class="spoiler">', $html);
    }

    public function testSpoilerInlineRendersAsSpan(): void
    {
        // SpoilerExtension converts :spoiler[text] to <span class="spoiler"> (CSS blur reveal,
        // no JS). Must not fall back to the generic ext-spoiler class.
        $html = $this->renderer->toHtml('Before :spoiler[secret text] after.');

        self::assertStringContainsString('<span class="spoiler">secret text</span>', $html);
        self::assertStringNotContainsString('ext-spoiler', $html);
    }

    public function testProfileCommentDisallowsHeadings(): void
    {
        // The 'comment' preset allowBlock list does not include 'heading', so a heading in the
        // source must NOT produce an <h1>-<h6> tag - it degrades to plain text per the profile's
        // default ACTION_TO_TEXT action. With profile 'none' the same source renders an <h1>.
        $renderer = new CarveRenderer($this->makeConfigMock(null, null, null, null, null, 'comment'));
        $source = '# Section Heading';

        $html = $renderer->toHtml($source);

        // Heading tag must not appear in profiled output
        self::assertStringNotContainsString('<h1', $html);
        // The heading text itself must survive (degraded to plain text, not stripped)
        self::assertStringContainsString('Section Heading', $html);
    }

    public function testProfileNoneAllowsHeadings(): void
    {
        // With profile 'none' (the default / no restriction), headings render normally.
        $renderer = new CarveRenderer($this->makeConfigMock(null, null, null, null, null, 'none'));
        $source = '# Section Heading';

        $html = $renderer->toHtml($source);

        self::assertStringContainsString('<h1', $html);
        self::assertStringContainsString('Section Heading', $html);
    }

    public function testCodeGroupRendersRadioTabMarkup(): void
    {
        // CodeGroupExtension converts ::: code-group with labeled fences to a CSS radio-tab
        // pattern: all inputs+labels first, then all panels. Tab switching is CSS-only - no JS.
        $source = implode("\n", [
            '::: code-group',
            '``` bash [npm]',
            'npm install',
            '```',
            '``` bash [pnpm]',
            'pnpm install',
            '```',
            ':::',
        ]);

        $html = $this->renderer->toHtml($source);

        // Radio inputs for CSS switching
        self::assertStringContainsString('class="code-group-radio"', $html);
        // Labels carry the tab titles - the key fix: [npm]/[pnpm] must not be lost
        self::assertStringContainsString('class="code-group-label"', $html);
        self::assertStringContainsString('>npm<', $html);
        self::assertStringContainsString('>pnpm<', $html);
        // Panels wrap the code blocks
        self::assertStringContainsString('class="code-group-panel"', $html);
        // Must not fall back to a plain fenced code block without group structure
        self::assertStringNotContainsString('[npm]', $html);
    }

    // -----------------------------------------------------------------------
    // toHtmlUgc tests
    // -----------------------------------------------------------------------

    public function testUgcBlankReturnsEmpty(): void
    {
        self::assertSame('', $this->renderer->toHtmlUgc(null));
        self::assertSame('', $this->renderer->toHtmlUgc('   '));
    }

    public function testUgcStripsHeadingEvenWhenGlobalProfileIsNone(): void
    {
        // toHtmlUgc must always apply the comment profile, regardless of global config.
        // Global profile = 'none' and allowRawHtml = true are both set, yet headings
        // must still be stripped because toHtmlUgc forces comment profile + safe mode.
        $renderer = new CarveRenderer(
            $this->makeConfigMock(allowRawHtmlValue: true, profile: 'none'),
        );

        $html = $renderer->toHtmlUgc('# Heading text');

        self::assertStringNotContainsString('<h1', $html);
        self::assertStringContainsString('Heading text', $html);
    }

    public function testUgcEscapesRawScriptEvenWhenAllowRawHtmlIsTrue(): void
    {
        // toHtmlUgc must force safe mode on so raw HTML stays escaped even if
        // allowRawHtml is globally enabled.
        $renderer = new CarveRenderer(
            $this->makeConfigMock(allowRawHtmlValue: true),
        );

        $rawHtmlSource = "``` =html\n<script>alert('xss')</script>\n```";
        $html = $renderer->toHtmlUgc($rawHtmlSource);

        self::assertStringNotContainsString('<script>', $html);
    }

    public function testUgcRendersBasicInlineFormatting(): void
    {
        // Bold and italic are allowed by the comment profile.
        $html = $this->renderer->toHtmlUgc('*bold* and _italic_');

        self::assertStringContainsString('<strong>bold</strong>', $html);
    }

    /**
     * Symbol values are trusted raw HTML, and a customer review is the one place
     * that trust should not reach. The comment profile does not allow symbol
     * nodes, so the shortcode stays literal in UGC even with a map configured.
     */
    public function testUgcLeavesConfiguredSymbolsLiteral(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, symbols: 'rocket=🚀'));

        $html = $renderer->toHtmlUgc(':rocket:');

        self::assertStringContainsString(':rocket:', $html);
        self::assertStringNotContainsString('🚀', $html);
    }

    public function testUgcDoesNotExpandSymbolsThatCarryMarkup(): void
    {
        $renderer = new CarveRenderer($this->makeConfigMock(null, symbols: 'promo=<span onclick="x()">deal</span>'));

        $html = $renderer->toHtmlUgc('great :promo: here');

        self::assertStringNotContainsString('<span', $html);
        self::assertStringNotContainsString('onclick', $html);
    }

    // -----------------------------------------------------------------------
    // Memoization tests
    // -----------------------------------------------------------------------

    public function testSameConfigProducesIdenticalOutputOnReuse(): void
    {
        // Correctness: reusing the memoized converter across calls must not bleed
        // per-document state between calls (stateful extensions are reset each time).
        $first = $this->renderer->toHtml('*bold*');
        $second = $this->renderer->toHtml('*bold*');

        self::assertSame($first, $second);
    }

    public function testDifferentInputsSameMemoizedConverter(): void
    {
        // Correctness with different inputs: the memoized converter must render
        // each document independently even when its internal state is reset rather
        // than rebuilt.
        $a = $this->renderer->toHtml('*one*');
        $b = $this->renderer->toHtml('*two*');

        self::assertStringContainsString('<strong>one</strong>', $a);
        self::assertStringContainsString('<strong>two</strong>', $b);
    }

    public function testMemoizationOneEntryAfterTwoSameConfigCalls(): void
    {
        // Reflection check: two calls with identical config must reuse one converter
        // instance, leaving exactly one entry in the internal cache.
        $renderer = new CarveRenderer($this->makeConfigMock(null));
        $renderer->toHtml('first call');
        $renderer->toHtml('second call');

        $ref = new ReflectionProperty(CarveRenderer::class, 'htmlConverters');
        $cache = $ref->getValue($renderer);

        self::assertCount(1, $cache, 'Expected 1 cached converter after 2 identical-config calls.');
    }

    public function testMemoizationTwoEntriesAfterDifferingConfigCalls(): void
    {
        // Reflection check: after one call with config A (allowRawHtml=false) and one
        // with config B (allowRawHtml=true) the cache must hold 2 distinct converters.
        $configA = $this->makeConfigMock(allowRawHtmlValue: false);
        $configB = $this->makeConfigMock(allowRawHtmlValue: true);

        // Build a renderer, call once with each config by constructing two renderers
        // that share the same cache backing (not directly possible), so instead assert
        // that separate renderer instances each end up with 1 entry - then verify two
        // DIFFERENT signature strings would have been produced.
        $rendererA = new CarveRenderer($configA);
        $rendererB = new CarveRenderer($configB);

        $rendererA->toHtml('*hello*');
        $rendererA->toHtml('*world*'); // same config, still 1 entry

        $rendererB->toHtml('*hello*');

        $ref = new ReflectionProperty(CarveRenderer::class, 'htmlConverters');
        $cacheA = $ref->getValue($rendererA);
        $cacheB = $ref->getValue($rendererB);

        self::assertCount(1, $cacheA, 'Config A cache must have exactly 1 entry after 2 identical calls.');
        self::assertCount(1, $cacheB, 'Config B cache must have exactly 1 entry.');

        // The two entries must have DIFFERENT keys (different configs -> different signatures).
        self::assertNotSame(array_keys($cacheA)[0], array_keys($cacheB)[0], 'Differing configs must produce distinct cache keys.');
    }

    public function testMemoizationSignatureChangesWhenSymbolsConfigChanges(): void
    {
        $symbols = 'status=old';
        $config = $this->createStub(SystemConfigService::class);
        $config->method('get')
            ->willReturnCallback(static function (string $key) use (&$symbols): mixed {
                return $key === 'ShopwareCarve.config.symbols' ? $symbols : null;
            });
        $renderer = new CarveRenderer($config);

        self::assertStringContainsString('old', $renderer->toHtml(':status:'));
        $symbols = 'status=new';
        self::assertStringContainsString('new', $renderer->toHtml(':status:'));

        $ref = new ReflectionProperty(CarveRenderer::class, 'htmlConverters');
        self::assertCount(2, $ref->getValue($renderer));
    }

    public function testMemoizationUgcAndHtmlShareCacheArrayButDifferentKeys(): void
    {
        // toHtml() and toHtmlUgc() share $htmlConverters but use distinct key prefixes
        // (UGC keys start with "ugc|"). After one call each, the cache has 2 entries.
        $renderer = new CarveRenderer($this->makeConfigMock(null));
        $renderer->toHtml('*hello*');
        $renderer->toHtmlUgc('*hello*');

        $ref = new ReflectionProperty(CarveRenderer::class, 'htmlConverters');
        $cache = $ref->getValue($renderer);

        self::assertCount(2, $cache, 'HTML and UGC converters must each occupy one cache entry.');

        $keys = array_keys($cache);
        $ugcKey = array_filter($keys, static fn (int|string $k): bool => str_starts_with((string)$k, 'ugc|'));
        self::assertCount(1, $ugcKey, 'Exactly one UGC-prefixed key must exist.');
    }

    /**
     * @return \Shopware\Core\System\SystemConfig\SystemConfigService&\PHPUnit\Framework\MockObject\Stub
     */
    private function makeConfigMock(
        bool|null $allowRawHtmlValue,
        string|bool|null $smartQuotesValue = null,
        string|null $smartQuotesLocale = null,
        bool|null $enableMermaid = null,
        bool|null $enableCharts = null,
        string|null $profile = null,
        bool|null $enablePlantuml = null,
        string|null $symbols = null,
    ): SystemConfigService {
        $mock = $this->createStub(SystemConfigService::class);

        $configMap = [
            'ShopwareCarve.config.allowRawHtml' => $allowRawHtmlValue,
            'ShopwareCarve.config.smartQuotes' => $smartQuotesValue,
            'ShopwareCarve.config.smartQuotesLocale' => $smartQuotesLocale,
            'ShopwareCarve.config.enableMermaid' => $enableMermaid,
            'ShopwareCarve.config.enableCharts' => $enableCharts,
            'ShopwareCarve.config.enablePlantuml' => $enablePlantuml,
            'ShopwareCarve.config.profile' => $profile,
            'ShopwareCarve.config.symbols' => $symbols,
        ];

        $mock->method('get')
            ->willReturnCallback(static function (string $key) use ($configMap): mixed {
                return $configMap[$key] ?? null;
            });

        return $mock;
    }
}
