<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Shopware\Service\CarveIncludeResult;
use Shopware\Core\Framework\Context;

class CarveIncludeRenderTest extends CarveIncludeTestCase
{
    public function testAMissingNestedIncludeIsReportedBelowTheRoot(): void
    {
        $root = $this->makeRoot(['en/page.crv' => "{{ ./gone.crv }}\n\n{{ ../shared/gone.crv }}\n\n{{ ../../gone.crv }}\n"]);

        $result = $this->makeRenderer($root)->toHtmlWithIncludes("{{ en/page.crv }}\n", $this->privilegedAdmin());

        self::assertSame(['en/page.crv', 'en/gone.crv', 'shared/gone.crv', CarveIncludeResult::OUTSIDE_ROOT], array_column($result->dependencies, 'path'));
    }

    public function testAContainedIncludeExpandsAndIsReported(): void
    {
        $root = $this->makeRoot([
            'chapters/one.crv' => "Included.\n",
        ]);

        $result = $this->makeRenderer($root)->toHtmlWithIncludes("{{ chapters/one.crv }}\n", $this->privilegedAdmin());

        self::assertTrue($result->expanded);
        self::assertStringContainsString('Included.', $result->html);
        self::assertSame([['path' => 'chapters/one.crv', 'resolved' => true]], $result->dependencies);
        self::assertSame([], $result->warnings);
    }

    public function testTranslatedSectionSelectionAndHeadingShift(): void
    {
        $root = $this->makeRoot([
            'en-GB/shared.crv' => "{#care}\n# Care\n\nEnglish care.\n\n{#delivery}\n# Delivery\n\nNot selected.\n",
            'de-DE/shared.crv' => "{#care}\n# Pflege\n\nDeutsche Pflege.\n",
        ]);
        $renderer = $this->makeRenderer($root);
        $english = $renderer->toHtmlWithIncludes('{{ en-GB/shared.crv #care @shift:1 }}', $this->privilegedAdmin());
        $german = $renderer->toHtmlWithIncludes('{{ de-DE/shared.crv #care @shift:1 }}', $this->privilegedAdmin());
        self::assertStringContainsString('<h2>Care</h2>', $english->html);
        self::assertStringNotContainsString('Not selected', $english->html);
        self::assertStringContainsString('Deutsche Pflege.', $german->html);
        self::assertStringNotContainsString('English care.', $german->html);
    }

    public function testRegionAndCodeIncludesReachTheStorefront(): void
    {
        $root = $this->makeRoot([
            'shared/care.crv' => "Intro.\n\n%% #region care\nCare *text*.\n%% #endregion\n",
            'snippets/setup.php' => "<?php\n// #region demo\necho 1;\n// #endregion\n",
        ]);
        $renderer = $this->makeRenderer($root);

        $region = $renderer->toHtmlWithIncludes('{{ shared/care.crv @region:care }}', $this->privilegedAdmin());
        $code = $renderer->toHtmlWithIncludes('{{ snippets/setup.php @region:demo @code:php }}', $this->privilegedAdmin());

        self::assertStringContainsString('Care <strong>text</strong>.', $region->html);
        self::assertStringNotContainsString('Intro.', $region->html);
        self::assertStringContainsString('<code class="language-php">echo 1;', $code->html);
        self::assertStringNotContainsString('#region', $code->html);
    }

    public function testATableIncludeSelectsRowsAndColumns(): void
    {
        $root = $this->makeRoot([
            'data/sizes.csv' => "Size,Load,Weight\n6 mm,320 kg,0.2\n8 mm,560 kg,0.3\n10 mm,880 kg,0.4\n",
        ]);

        $result = $this->makeRenderer($root)->toHtmlWithIncludes(
            "{table}\n{{ data/sizes.csv @code:csv @rows:2-3 @cols:\"Load,Size\" }}\n",
            $this->privilegedAdmin(),
        );

        self::assertStringContainsString('<tr><th scope="col">Load</th><th scope="col">Size</th></tr>', $result->html);
        self::assertStringContainsString('<tr><td>560 kg</td><td>8 mm</td></tr>', $result->html);
        self::assertStringNotContainsString('10 mm', $result->html);
        self::assertStringNotContainsString('Weight', $result->html);
        self::assertSame([], $result->warnings);
    }

    public function testTraversalAndSymlinkEscapeStayLiteralAndReportNoPath(): void
    {
        $root = $this->makeRoot();
        $outside = $this->makeOutsideFile("SECRET\n");
        symlink($outside, $root . '/linked.crv');
        $source = '{{ ../' . basename($outside) . " }}\n\n{{ linked.crv }}\n\n{{ " . $outside . " }}\n";

        $result = $this->makeRenderer($root)->toHtmlWithIncludes($source, $this->privilegedAdmin());

        self::assertStringNotContainsString('SECRET', $result->html);
        // The traversal and the absolute spec name paths outside the root and
        // are masked; the symlink names one inside it, so its own spelling says
        // which directive was refused.
        self::assertSame(
            [
                ['path' => CarveIncludeResult::OUTSIDE_ROOT, 'resolved' => false],
                ['path' => 'linked.crv', 'resolved' => false],
                ['path' => CarveIncludeResult::OUTSIDE_ROOT, 'resolved' => false],
            ],
            $result->dependencies,
        );
        self::assertCount(3, $result->warnings);
        foreach ($result->warnings as $warning) {
            // 0.2 (C2-N-061): a path outside the root reports include-outside-root, where 0.1 said include-unresolved.
            self::assertSame('include-outside-root', $warning['rule']);
            self::assertSame(['rule', 'message', 'file', 'line', 'column'], array_keys($warning));
        }
        // `message` quotes the directive the author typed, which is theirs to
        // know. The containment root is the server's, and the resolver's own
        // message embeds it on the engine's `detail` channel, which this plugin
        // never reports.
        self::assertStringNotContainsString($root, serialize($result->toArray()));
    }

    public function testANestedRelativeIncludeResolvesAgainstItsOwnParent(): void
    {
        $root = $this->makeRoot([
            'chapters/one.crv' => "{{ parts/deep.crv }}\n",
            'chapters/parts/deep.crv' => "DEEP\n",
        ]);

        $result = $this->makeRenderer($root)->toHtmlWithIncludes("{{ chapters/one.crv }}\n", $this->privilegedAdmin());

        self::assertStringContainsString('DEEP', $result->html);
        self::assertSame(
            [
                ['path' => 'chapters/one.crv', 'resolved' => true],
                ['path' => 'chapters/parts/deep.crv', 'resolved' => true],
            ],
            $result->dependencies,
        );
    }

    public function testCmsEditingRightsAloneLeaveDirectivesLiteral(): void
    {
        $root = $this->makeRoot(['secret.crv' => "SECRET\n"]);

        $result = $this->makeRenderer($root)->toHtmlWithIncludes("{{ secret.crv }}\n", $this->cmsOnlyAdmin());

        self::assertFalse($result->expanded);
        self::assertStringNotContainsString('SECRET', $result->html);
        self::assertStringContainsString('{{ secret.crv }}', $result->html);
        self::assertSame([], $result->dependencies);
    }

    public function testAnUnsetRootLeavesDirectivesLiteralForEveryIdentity(): void
    {
        $root = $this->makeRoot(['secret.crv' => "SECRET\n"]);
        $renderer = $this->makeRenderer(null);

        foreach ([$this->privilegedAdmin(), $this->cmsOnlyAdmin(), Context::createDefaultContext()] as $context) {
            $result = $renderer->toHtmlWithIncludes("{{ secret.crv }}\n", $context);
            self::assertFalse($result->expanded);
            self::assertStringNotContainsString('SECRET', $result->html);
        }
        self::assertDirectoryExists($root);
    }

    public function testUntrustedEntityFieldsKeepDirectivesLiteral(): void
    {
        $root = $this->makeRoot(['secret.crv' => "SECRET\n"]);
        $renderer = $this->makeRenderer($root);

        // Product, category and manufacturer bodies and storefront reviews all
        // render through these, whoever wrote them, and an import writes those
        // fields too.
        // toText and toMarkdown wait for the 0.2 writers: see testUntrustedTextAndMarkdownKeepDirectivesLiteral.
        foreach (['toHtml', 'toHtmlUgc'] as $method) {
            $rendered = $renderer->{$method}("{{ secret.crv }}\n");
            self::assertStringNotContainsString('SECRET', $rendered, $method);
            self::assertStringContainsString('{{ secret.crv }}', $rendered, $method);
        }
    }

    public function testUntrustedTextAndMarkdownKeepDirectivesLiteral(): void
    {
        $renderer = $this->makeRenderer($this->makeRoot(['secret.crv' => "SECRET\n"]));
        foreach (['toText', 'toMarkdown'] as $method) {
            $rendered = $renderer->{$method}("{{ secret.crv }}\n");
            self::assertStringNotContainsString('SECRET', $rendered, $method);
            self::assertStringContainsString('{{ secret.crv }}', $rendered, $method);
        }
    }

    public function testAMissingTargetIsReportedSoACacheCanInvalidateOnItsArrival(): void
    {
        $root = $this->makeRoot();
        $renderer = $this->makeRenderer($root);

        $before = $renderer->toHtmlWithIncludes("{{ later.crv }}\n", $this->privilegedAdmin());
        self::assertStringContainsString('{{ later.crv }}', $before->html);
        // Named where the file WOULD be, which is the path a cache watches:
        // creating it is exactly what makes the directive start working.
        self::assertSame([['path' => 'later.crv', 'resolved' => false]], $before->dependencies);

        file_put_contents($root . '/later.crv', "ARRIVED\n");
        $after = $renderer->toHtmlWithIncludes("{{ later.crv }}\n", $this->privilegedAdmin());
        self::assertStringContainsString('ARRIVED', $after->html);
        self::assertSame([['path' => 'later.crv', 'resolved' => true]], $after->dependencies);
    }
}
