<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Shopware\Service\CarveCommerce;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection;
use Shopware\Core\Content\Seo\SeoUrlPlaceholderHandlerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\System\Currency\CurrencyFormatter;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class TypedCommercePrefetchTest extends TestCase
{
    public function testGridPrefetchIncludesCodeSpanSku(): void
    {
        $context = $this->createStub(SalesChannelContext::class);
        $framework = Context::createDefaultContext();
        $context->method('getContext')->willReturn($framework);
        $context->method('getSalesChannelId')->willReturn(str_repeat('a', 32));

        $repository = $this->createMock(SalesChannelRepository::class);
        $repository->expects(self::once())->method('search')->willReturnCallback(
            static function (Criteria $criteria, SalesChannelContext $actual) use ($context, $framework): EntitySearchResult {
                self::assertSame($context, $actual);
                $filters = array_values(array_filter($criteria->getFilters(), static fn ($filter): bool => $filter instanceof EqualsAnyFilter));
                self::assertCount(1, $filters);
                self::assertSame(['CODE'], $filters[0]->getValue());

                return new EntitySearchResult('product', 0, new SalesChannelProductCollection(), null, $criteria, $framework);
            },
        );
        $commerce = new CarveCommerce(
            $repository,
            $this->createStub(SeoUrlPlaceholderHandlerInterface::class),
            $this->createStub(CurrencyFormatter::class),
            $this->createStub(TranslatorInterface::class),
            new Environment(new ArrayLoader()),
            $this->createStub(EventDispatcherInterface::class),
        );

        $commerce->prepare(Carve::parse("::: product-grid\n`CODE`\n:::"), $context);
    }

    public function testTypedDocumentCollectsProductReferencesOnce(): void
    {
        $context = $this->createStub(SalesChannelContext::class);
        $framework = Context::createDefaultContext();
        $context->method('getContext')->willReturn($framework);
        $context->method('getSalesChannelId')->willReturn(str_repeat('a', 32));

        $repository = $this->createMock(SalesChannelRepository::class);
        $repository->expects(self::once())->method('search')->willReturnCallback(
            static function (Criteria $criteria, SalesChannelContext $actual) use ($context, $framework): EntitySearchResult {
                self::assertSame($context, $actual);
                self::assertSame(4, $criteria->getLimit());
                $filters = array_values(array_filter($criteria->getFilters(), static fn ($filter): bool => $filter instanceof EqualsAnyFilter));
                self::assertCount(1, $filters);
                $values = $filters[0]->getValue();
                sort($values);
                self::assertSame(['CARD', 'GRID--1', 'OTHER', 'SKU--1'], $values);

                return new EntitySearchResult('product', 0, new SalesChannelProductCollection(), null, $criteria, $framework);
            },
        );
        $commerce = new CarveCommerce(
            $repository,
            $this->createStub(SeoUrlPlaceholderHandlerInterface::class),
            $this->createStub(CurrencyFormatter::class),
            $this->createStub(TranslatorInterface::class),
            new Environment(new ArrayLoader()),
            $this->createStub(EventDispatcherInterface::class),
        );

        $source = ":product[SKU--1] :product[*SKU--1*] :rating[OTHER]\n\n{sku=\"CARD\"}\n::: product-card\n:::\n\n::: product-grid\nGRID--1\n:::";
        $commerce->prepare(Carve::parse($source), $context);
        $commerce->prepare(Carve::parse(':product[SKU--1]'), $context);
    }
}
