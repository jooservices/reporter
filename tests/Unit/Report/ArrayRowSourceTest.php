<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use JOOservices\Reporter\Report\Source\ArrayRowSource;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use PHPUnit\Framework\TestCase;

final class ArrayRowSourceTest extends TestCase
{
    public function testOpensItsRowsAndClosesOnce(): void
    {
        $source = new ArrayRowSource([['a' => 1], ['a' => 2]]);

        self::assertFalse($source->isClosed());
        self::assertSame([['a' => 1], ['a' => 2]], iterator_to_array($this->iterate($source->open())));

        $source->close();

        self::assertTrue($source->isClosed());
    }

    public function testTheFactoryHandsOutAFreshSourcePerExport(): void
    {
        $factory = new ArrayRowSourceFactory([['a' => 1]]);

        $first = $factory->create();
        $second = $factory->create();
        $first->close();

        self::assertNotSame($first, $second);
        self::assertInstanceOf(ArrayRowSource::class, $second);
        self::assertFalse($second->isClosed());
    }

    /**
     * @param iterable<int, array<string, mixed>> $rows
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function iterate(iterable $rows): \Generator
    {
        yield from $rows;
    }
}
