<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Contract;

use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour every row source must show, whatever it reads from: a fresh single-pass stream per
 * export, the declared rows in order, and a close that is safe to call after success or failure.
 */
final class RowSourceContractTest extends TestCase
{
    public function testEveryFactoryOpensAFreshSinglePassStream(): void
    {
        foreach ($this->factories() as $name => $factory) {
            $first = $factory->create();
            $second = $factory->create();

            self::assertNotSame($first, $second, $name . ' must hand out a new source per export');

            $rows = [];

            foreach ($first->open() as $row) {
                $rows[] = $row;
            }

            self::assertSame([['id' => 1], ['id' => 2]], $rows, $name . ' must yield its rows in order');

            $first->close();
            $first->close();
            $second->close();

            self::assertSame([], iterator_to_array($this->drain($second)), $name . ' closed twice stays closed');
        }
    }

    /**
     * @return array<string, RowSourceFactory>
     */
    private function factories(): array
    {
        return [
            'ArrayRowSourceFactory' => new ArrayRowSourceFactory([['id' => 1], ['id' => 2]]),
        ];
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    private function drain(\JOOservices\Reporter\Report\RowSource $source): \Generator
    {
        yield from [];
        $source->close();
    }
}
