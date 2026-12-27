<?php

declare(strict_types=1);

namespace MarkupCarve\Shopware\Tests\Service;

use MarkupCarve\Shopware\Service\CarveLineIndex;
use PHPUnit\Framework\TestCase;

class CarveLineIndexTest extends TestCase
{
    public function testOffsetsMapToLinesAndCharacterColumns(): void
    {
        $index = new CarveLineIndex("é line\n\nab cd");

        self::assertSame([0, 1, 1], $index->locate(-3));
        self::assertSame([2, 1, 2], $index->locate(2));
        self::assertSame([7, 1, 7], $index->locate(7));
        self::assertSame([8, 2, 1], $index->locate(8));
        self::assertSame([9, 3, 1], $index->locate(9));
        self::assertSame([14, 3, 6], $index->locate(99));
        self::assertSame([0, 1, 1], (new CarveLineIndex(''))->locate(0));
    }
}
