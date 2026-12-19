<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Carve\Option\RuleState;
use MarkupCarve\Shopware\Service\CarveConverterFactory;
use MarkupCarve\Shopware\Service\CarveLintRules;
use MarkupCarve\Shopware\Service\CarvePreviewLinter;
use MarkupCarve\Shopware\Service\CarveRenderer;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class CarveLintRulesTest extends TestCase
{
    /**
     * @var string
     */
    private const MIXED_HEADINGS = "= One\n\n# Two\n";

    public function testLinesBecomeRuleStatesAndBadLinesAreNamed(): void
    {
        $rules = CarveLintRules::fromConfig("heading-marker-mixed = on\r\n\n# a comment\nbroken-fragment-link=OFF\nno-such-rule = on\ntable-column-arity = maybe\nplus-attach\n");

        self::assertSame(['heading-marker-mixed' => RuleState::On, 'broken-fragment-link' => RuleState::Off], $rules->states);
        self::assertSame(['no-such-rule = on', 'table-column-arity = maybe', 'plus-attach'], $rules->invalid);
    }

    public function testUnsetConfigKeepsTheEngineDefaults(): void
    {
        $rules = CarveLintRules::fromConfig(null);

        self::assertSame([], $rules->states);
        self::assertSame([], $rules->invalid);
    }

    public function testStyleRuleIsOffByDefault(): void
    {
        self::assertNotContains('heading-marker-mixed', $this->lintedRules(null));
    }

    public function testConfiguredRuleTurnsAStyleRuleOn(): void
    {
        self::assertContains('heading-marker-mixed', $this->lintedRules('heading-marker-mixed = on'));
    }

    public function testConfiguredRuleTurnsADefaultRuleOff(): void
    {
        $source = "[x]: https://example.com\n\nText.\n";
        self::assertContains('unused-link-reference-definition', $this->lintedRules(null, $source));
        self::assertNotContains('unused-link-reference-definition', $this->lintedRules('unused-link-reference-definition = off', $source));
    }

    public function testRulesAreReadPerSalesChannel(): void
    {
        $config = $this->createStub(SystemConfigService::class);
        $config->method('get')->willReturnCallback(
            static fn (string $key, ?string $channel = null): ?string => $key === 'ShopwareCarve.config.lintRules' && $channel === 'docs' ? 'heading-marker-mixed = on' : null,
        );
        $renderer = new CarveRenderer($config);

        self::assertContains('heading-marker-mixed', array_column($renderer->lint(self::MIXED_HEADINGS, 'docs'), 'rule'));
        self::assertNotContains('heading-marker-mixed', array_column($renderer->lint(self::MIXED_HEADINGS, 'shop'), 'rule'));
    }

    /**
     * @return list<string>
     */
    private function lintedRules(?string $configured, string $source = self::MIXED_HEADINGS): array
    {
        $config = $this->createStub(SystemConfigService::class);
        $config->method('get')->willReturnCallback(
            static fn (string $key): ?string => $key === 'ShopwareCarve.config.lintRules' ? $configured : null,
        );
        $setup = (new CarveConverterFactory($config))->create();

        return array_column((new CarvePreviewLinter())->lint($source, $setup, $setup->render($source)), 'rule');
    }
}
