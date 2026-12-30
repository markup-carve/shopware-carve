<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use InvalidArgumentException;
use MarkupCarve\Carve\Include\IncludeResolver;
use MarkupCarve\Shopware\Service\CarveSetup;
use PHPUnit\Framework\TestCase;

final class TypedIncludeOptionsTest extends TestCase
{
    public function testIncludeMapRetainsFileAndLimitsForParseAndRender(): void
    {
        $resolver = $this->createStub(IncludeResolver::class);
        $include = ['resolver' => $resolver, 'file' => 'content/post.crv', 'depth' => 3, 'bytes' => 2048, 'maxDiagnostics' => 7, 'count' => 12];
        $setup = new CarveSetup();

        foreach ([$setup->parseOptions(['includes' => $include]), $setup->options(['includes' => $include])] as $options) {
            self::assertNotNull($options->includes);
            self::assertSame($resolver, $options->includes->resolver);
            self::assertSame('content/post.crv', $options->includes->file);
            self::assertSame(3, $options->includes->depth);
            self::assertSame(2048, $options->includes->bytes);
            self::assertSame(7, $options->includes->maxDiagnostics);
            self::assertSame(12, $options->includes->count);
        }
    }

    public function testIncludeCountMustBeAnInteger(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Malformed include options.');

        (new CarveSetup())->options(['includes' => ['resolver' => $this->createStub(IncludeResolver::class), 'count' => '12']]);
    }
}
