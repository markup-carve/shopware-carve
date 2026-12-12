<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Shopware\Service\CarveHostExtensions;
use MarkupCarve\Shopware\Service\CarvePreviewLinter;
use MarkupCarve\Shopware\Service\CarveSetup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CarvePreviewLinterTest extends TestCase
{
    #[DataProvider('fragmentCases')]
    public function testFragmentWarningsMatchTheVisiblePreview(string $source, string $html, bool $broken): void
    {
        $warnings = (new CarvePreviewLinter())->lint($source, new CarveSetup(), $html);
        self::assertSame($broken, in_array('broken-fragment-link', array_column($warnings, 'rule'), true));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function fragmentCases(): array
    {
        return [
            'generated id' => ['[go](#widget)', '<div id="widget"></div><a href="#widget">go</a>', false],
            'missing target' => ['[go](#missing)', '<a href="#missing">go</a>', true],
            'input name is not an anchor' => ['[go](#missing)', '<input id="field" name="missing"><a href="#missing">go</a>', true],
            'comment is not an anchor' => ['[go](#missing)', '<!-- <div id="missing"> --><a href="#missing">go</a>', true],
            'template is not an anchor' => ['[go](#missing)', '<template><div id="missing"></div></template><a href="#missing">go</a>', true],
            'named anchor' => ['[go](#legacy)', '<a name="legacy"></a><a href="#legacy">go</a>', false],
            'encoded unicode' => ['[go](#caf%C3%A9)', '<div id="café"></div><a href="#caf%C3%A9">go</a>', false],
            'case matters' => ['[go](#widget)', '<div id="Widget"></div><a href="#widget">go</a>', true],
            'top' => ['[go](#TOP)', '<a href="#TOP">go</a>', false],
            'text directive' => ['[go](#widget:~:text=word)', '<div id="widget"></div><a href="#widget:~:text=word">go</a>', false],
            'namespaced target' => ['[go](#widget)', '<div id="carve-ns-widget"></div><a href="#carve-ns-widget">go</a>', false],
            'omitted link' => ['[go](#missing)', '<p>go</p>', false],
            'code is not a link' => ['`[go](#missing)`', '<code>[go](#missing)</code><a href="#missing">other</a>', false],
        ];
    }

    public function testUnicodeBeforeTheLinkKeepsItsSourceByteRange(): void
    {
        $source = 'é [go](#missing)';
        $warnings = (new CarvePreviewLinter())->lint($source, new CarveSetup(), '<p>é <a href="#missing">go</a></p>');
        $warning = array_values(array_filter($warnings, static fn ($warning): bool => $warning->rule === 'broken-fragment-link'))[0];
        self::assertSame(1, $warning->line);
        self::assertSame(3, $warning->column);
        self::assertSame('[go](#missing)', substr($source, $warning->start, $warning->end - $warning->start));
    }

    public function testClaimedDivReportsItsLinkOnce(): void
    {
        $source = "::: details\n[go](#missing)\n:::";
        $setup = new CarveSetup();
        (new CarveHostExtensions())->register($setup);
        $warnings = (new CarvePreviewLinter())->lint($source, $setup, $setup->render($source));

        self::assertSame(1, count(array_filter($warnings, static fn ($warning): bool => $warning->rule === 'broken-fragment-link')));
    }

    public function testThePreviewRunsEveryDocumentLinterRule(): void
    {
        $source = "- item\n\n  text\n - x\n";
        $warnings = (new CarvePreviewLinter())->lint($source, new CarveSetup(), (new CarveSetup())->render($source));
        // 0.2 (C2-B-025, C2-B-027): ` - x` below the item's content column is item body, reported by the new rule.
        self::assertContains('list-item-body-below-content-column', array_column($warnings, 'rule'));
    }

    public function testDeprecatedSpellingsAreReported(): void
    {
        // carve#6499 (C2-W-156): these migration notices run only for a document that declares Carve 0.1.
        $source = "---\ncarve: 0.1\n---\n|= Size |=> Load |\n| 6 mm | 320 kg |\n\n---\n\nNext.\n";
        $warnings = (new CarvePreviewLinter())->lint($source, new CarveSetup(), (new CarveSetup())->render($source));
        $rules = array_column($warnings, 'rule');
        self::assertContains('deprecated-cell-alignment', $rules);
        self::assertContains('thematic-break-spelling', $rules);
    }

    public function testResolvedIncludesSuppressOnlyReferenceFindings(): void
    {
        $source = "[x][missing] and **bold**\n";
        $html = (new CarveSetup())->render($source);
        $checked = array_column((new CarvePreviewLinter())->lint($source, new CarveSetup(), $html), 'rule');
        $unchecked = array_column((new CarvePreviewLinter())->lint($source, new CarveSetup(), $html, false), 'rule');
        self::assertContains('unresolved-reference-link', $checked);
        self::assertNotContains('unresolved-reference-link', $unchecked);
        self::assertContains('markdown-strong-double-star', $unchecked);
    }
}
