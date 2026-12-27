<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Shopware\Service\CarveIncludeGate;
use MarkupCarve\Shopware\Service\CarveIncludeResult;
use RuntimeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class CarveIncludeGateTest extends CarveIncludeTestCase
{
    public function testAChangedRootTakesEffectAndABadRootKeepsFailing(): void
    {
        $first = $this->makeRoot();
        $second = $this->makeRoot();
        $root = $first;
        $config = $this->createStub(SystemConfigService::class);
        $config->method('get')->willReturnCallback(static function () use (&$root): mixed {
            return $root;
        });
        $gate = new CarveIncludeGate($config);

        self::assertSame($first, $gate->root());
        $resolver = $gate->resolver();
        self::assertSame($resolver, $gate->resolver());
        $root = $second;
        self::assertSame($second, $gate->root());
        self::assertNotSame($resolver, $gate->resolver());
        $root = null;
        self::assertNull($gate->root());
        self::assertNull($gate->resolver());

        $root = 'src';
        $failures = 0;
        for ($try = 0; $try < 2; $try++) {
            try {
                $gate->resolver();
            } catch (RuntimeException) {
                $failures++;
            }
        }
        self::assertSame(2, $failures);
    }

    public function testNoConfiguredRootLeavesInclusionOff(): void
    {
        $gate = new CarveIncludeGate($this->makeConfig(null));

        self::assertNull($gate->root());
        self::assertNull($gate->resolver());
    }

    public function testABlankRootLeavesInclusionOff(): void
    {
        $gate = new CarveIncludeGate($this->makeConfig('   '));

        self::assertNull($gate->resolver());
    }

    public function testARelativeRootIsRefused(): void
    {
        // `src` exists relative to the working directory, so a root that gets
        // canonicalized first would be accepted here.
        self::assertDirectoryExists(getcwd() . '/src');

        $gate = new CarveIncludeGate($this->makeConfig('src'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(CarveIncludeGate::CONFIG_KEY);
        $gate->resolver();
    }

    public function testTheDedicatedPrivilegeGatesAnAdministrationIdentity(): void
    {
        $gate = new CarveIncludeGate($this->makeConfig($this->makeRoot()));

        self::assertTrue($gate->isGranted($this->privilegedAdmin()));
        self::assertFalse($gate->isGranted($this->cmsOnlyAdmin()));
        // Shopware allows every non-administration source, so the storefront
        // render of already-authored content expands as the preview showed.
        self::assertTrue($gate->isGranted(Context::createDefaultContext()));
    }

    public function testAnIdentityOutsideTheRootIsMasked(): void
    {
        $root = $this->makeRoot();
        $gate = new CarveIncludeGate($this->makeConfig($root));

        self::assertSame('chapters/one.crv', $gate->containedIdentity($root . '/chapters/one.crv'));
        self::assertSame('.', $gate->containedIdentity($root));
        self::assertSame(CarveIncludeResult::OUTSIDE_ROOT, $gate->containedIdentity('/etc/passwd'));
        self::assertSame(CarveIncludeResult::OUTSIDE_ROOT, $gate->containedIdentity('../secret.crv'));
        self::assertSame(CarveIncludeResult::OUTSIDE_ROOT, $gate->containedIdentity('a/../../secret.crv'));
        self::assertSame('linked.crv', $gate->containedIdentity('linked.crv'));
    }
}
