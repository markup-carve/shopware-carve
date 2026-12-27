<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Carve\Ast\Node\InlineExtension;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Shopware\Service\CarveHookCall;
use MarkupCarve\Shopware\Service\CarveHostExtensions;
use MarkupCarve\Shopware\Service\CarveLintWarning;
use MarkupCarve\Shopware\Service\CarvePresentation;
use MarkupCarve\Shopware\Service\CarveRenderer;
use MarkupCarve\Shopware\Service\CarveSetup;
use MarkupCarve\Shopware\Service\CarveTree;
use MarkupCarve\Shopware\Service\CarveWriterUnavailable;
use PHPUnit\Framework\TestCase;

class CarveSetupTest extends TestCase
{
    public function testLocaleQuotesLeaveApostrophesAndTypedQuotesAlone(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->smartQuotes($setup, 'de');
        (new CarvePresentation())->register($setup);

        self::assertSame("<p>\u{201A}it\u{2019}s nice\u{2018}</p>", trim($setup->render("'it's nice'")));
        self::assertSame("<p>\u{201E}Sehr gut\u{201C}</p>", trim($setup->render("\u{201E}Sehr gut\u{201C}")));
        self::assertStringContainsString("\u{201E}neu\u{201C}</span>", $setup->render(':badge["neu"]'));
    }

    public function testExternalLinkAttributesReachAutolinks(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->externalLinks($setup, 'nofollow noopener', '_blank');

        $html = $setup->render("<https://example.com/a> <https://example.com/b>{rel=me} <me@example.com>\n");

        self::assertStringContainsString('<a href="https://example.com/a" rel="nofollow noopener" target="_blank">', $html);
        self::assertStringContainsString('<a href="https://example.com/b" rel="me" target="_blank">', $html);
        self::assertStringContainsString('<a href="mailto:me@example.com">', $html);
    }

    public function testTabMarkupMatchesTheStorefrontStyles(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);
        $html = $setup->render(":::: tabs\n::: tab \"One\"\nFirst\n:::\n::: tab \"Two\"\nSecond\n:::\n::::\n");
        $styles = (string)file_get_contents(__DIR__ . '/../../src/Resources/app/storefront/src/scss/base.scss');

        self::assertMatchesRegularExpression('~<div class="tabs"[^>]*><input type="radio"[^>]*><label for="[^"]+">~', $html);
        self::assertStringContainsString('<div class="tab-panel"', $html);
        self::assertStringContainsString('.tabs > input:nth-of-type(#{$i}):checked ~ .tab-panel:nth-of-type(#{$i})', $styles);
        self::assertStringContainsString('.tabs > input:nth-of-type(n + 9) ~ .tab-panel', $styles);
    }

    public function testTheFirstHookWithHtmlWinsAndANullKeepsTheCoreRendering(): void
    {
        $setup = new CarveSetup();
        $setup->on('inline', 'badge', static fn (CarveHookCall $call): ?string => null);
        $setup->on('inline', 'badge', static fn (CarveHookCall $call): string => '<b>' . $call->argument() . '|' . $call->attribute('variant') . '</b>');
        $setup->on('inline', 'other', static fn (CarveHookCall $call): ?string => null);

        $html = $setup->render(":badge[New *x*]{variant=ok} :other[y]{.k}\n");

        self::assertSame('<p><b>New x|ok</b> <span class="ext-other k">y</span></p>', $html);
    }

    public function testRenderOverridesReachTypedOptions(): void
    {
        $setup = new CarveSetup();

        self::assertSame(
            '<p><a href="">Guide</a></p>',
            $setup->render('[Guide](https://example.com)', ['urlPolicy' => ['deny' => ['https']]]),
        );
        self::assertStringContainsString(
            'data-source-line="1"',
            $setup->render('# Title', ['sourceLines' => true]),
        );
        self::assertStringContainsString(
            'id="prefix-Title"',
            $setup->render('# Title', ['idPrefix' => 'prefix-']),
        );
    }

    public function testNestedHtmlHookReceivesPerCallUrlPolicy(): void
    {
        $setup = new CarveSetup();
        $setup->on('div', 'box', static fn (CarveHookCall $call): string => '<section>' . $call->childrenHtml() . '</section>');

        self::assertStringContainsString(
            '<a href="">Guide</a>',
            $setup->render("::: box\n[Guide](https://example.com)\n:::", ['urlPolicy' => ['deny' => ['https']]]),
        );
    }

    public function testHookArgumentsKeepNestedTextSymbolsAndMathOnce(): void
    {
        $setup = new CarveSetup();
        $setup->on('inline', 'badge', static fn (CarveHookCall $call): string => '<b>' . htmlspecialchars($call->argument()) . '</b>');
        $setup->on('inline', 'other', static fn (CarveHookCall $call): string => '<i>' . $call->argument() . '</i>');

        self::assertSame(
            '<p><b>outer inner</b> <b>a :heart: b</b> <b>x+y</b></p>',
            $setup->render(':badge[outer :other[inner]] :badge[a :heart: b] :badge[$`x+y`]'),
        );
    }

    public function testDivAndFenceHooksReadTitleChildrenAndBody(): void
    {
        $setup = new CarveSetup();
        $setup->on('div', 'box', static fn (CarveHookCall $call): string => '<section title="' . $call->title() . '">' . $call->childrenHtml() . '</section>');
        $setup->on('fence', 'raw', static fn (CarveHookCall $call): string => '<pre data-raw>' . htmlspecialchars($call->argument()) . '</pre>');

        $html = $setup->render("::: box \"Q?\"\nBody *b*\n:::\n\n```raw\na<b\n```\n");

        self::assertStringContainsString('<section title="Q?"><p>Body <strong>b</strong></p></section>', $html);
        self::assertStringContainsString('<pre data-raw>a&lt;b</pre>', $html);
    }

    public function testAHookedTreeKeepsItsClaimedNodeForPreparation(): void
    {
        $setup = new CarveSetup();
        $setup->on('inline', 'product', static fn (CarveHookCall $call): string => $call->argument());
        $found = [];
        CarveTree::walk($setup->parse("::: note\n:product[A-1]{.card} and :product[#B2]\n:::\n"), static function ($node) use (&$found): void {
            $core = CarveTree::core($node);
            if ($core instanceof InlineExtension && $core->name === 'product') {
                $found[] = CarveTree::text($core) . (CarveTree::hasClass($core, 'card') ? '+card' : '');
            }
        });

        self::assertSame(['A-1+card', '#B2'], $found);
    }

    public function testExternalLinksGetRelAndTargetAndLocalLinksStayPlain(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->externalLinks($setup, 'nofollow noopener', '_blank');

        $html = $setup->render("[out](https://example.com) [in](/catalog) [own](https://example.com){rel=me}\n");

        self::assertStringContainsString('<a href="https://example.com" rel="nofollow noopener" target="_blank">out</a>', $html);
        self::assertStringContainsString('<a href="/catalog">in</a>', $html);
        self::assertStringContainsString('rel="me" target="_blank">own</a>', $html);
    }

    public function testLocaleQuotesKeepApostrophesAndCode(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->smartQuotes($setup, 'de');

        $html = $setup->render("\"Hallo\" 'Welt' geht's `\"x\"`\n");

        self::assertSame("<p>\u{201E}Hallo\u{201C} \u{201A}Welt\u{2018} geht\u{2019}s <code>\"x\"</code></p>", $html);
    }

    public function testDetailsDisclosureUsesItsTitle(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);

        self::assertSame(
            '<details class="details"><summary>More</summary><p>Body</p></details>',
            $setup->render("::: details \"More\"\nBody\n:::\n"),
        );
    }

    public function testDisclosureChildrenKeepTheDocumentHeadingIdScope(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);

        $html = $setup->render("# Hello\n\n::: details\n# Hello\n:::\n");

        self::assertStringContainsString('<section id="Hello">', $html);
        self::assertStringContainsString('<h1 id="Hello-2">Hello</h1>', $html);
        self::assertSame(1, substr_count($html, 'id="Hello"'));
    }

    public function testNestedPresentationHookRunsInsideDisclosure(): void
    {
        $setup = new CarveSetup();
        (new CarvePresentation())->register($setup);

        self::assertSame(
            '<details class="carve-faq"><summary>Question</summary><p><span class="carve-badge carve-badge--danger">Sale</span></p></details>',
            $setup->render("::: faq\n:badge[Sale|danger]\n:::\n"),
        );
    }

    public function testAListTableWithMoreHeaderRowsThanRowsStaysWellFormed(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);

        self::assertSame(
            '<table><thead><tr><th scope="col">A</th><th scope="col">B</th></tr></thead></table>',
            $setup->render("{header-rows=3}\n::: list-table\n- - A\n  - B\n:::\n"),
        );
    }

    public function testListTableCellUsesTheRegisteredInlineHooks(): void
    {
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);
        (new CarvePresentation())->register($setup);

        self::assertSame(
            '<table><thead><tr><th scope="col"><span class="carve-badge carve-badge--danger">Sale</span></th><th scope="col">B</th></tr></thead></table>',
            $setup->render("{header-rows=1}\n::: list-table\n- - :badge[Sale|danger]\n  - B\n:::\n"),
        );
    }

    public function testMissingWritersFailWithAClearError(): void
    {
        if (Carve::writers()->has('text')) {
            self::markTestSkipped('carve-php registers the text writer now.');
        }
        $this->expectException(CarveWriterUnavailable::class);
        $this->expectExceptionMessage('The Carve "missing" writer is not available yet in carve-php 0.2.');

        CarveRenderer::write('missing', '*bold*');
    }

    public function testLintWarningsCountCharacterColumns(): void
    {
        $warning = CarveLintWarning::at("é line\nab cd", 10, 12, 'rule', 'message');

        self::assertSame([2, 3], [$warning->line, $warning->column]);
    }
}
