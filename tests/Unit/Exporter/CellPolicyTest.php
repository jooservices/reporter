<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter;

use JOOservices\Reporter\Exporter\CellPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CellPolicyTest extends TestCase
{
    #[DataProvider('formulaLookingValues')]
    public function testPrefixesAValueASpreadsheetWouldEvaluate(string $value): void
    {
        $policy = new CellPolicy();

        self::assertSame("'" . $value, $policy->apply($value));
        self::assertSame(1, $policy->sanitizedCells());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formulaLookingValues(): iterable
    {
        yield 'equals' => ['=1+1'];
        yield 'plus' => ['+1'];
        yield 'minus' => ['-1+1'];
        yield 'at' => ['@SUM(A1)'];
        yield 'tab' => ["\tvalue"];
        yield 'carriage return' => ["\rvalue"];
    }

    public function testLeavesOrdinaryValuesAloneAndCountsNothing(): void
    {
        $policy = new CellPolicy();

        self::assertSame('Cardiology', $policy->apply('Cardiology'));
        self::assertSame('1250.75', $policy->apply('1250.75'));
        self::assertSame('12', $policy->apply(12));
        self::assertSame('true', $policy->apply(true));
        self::assertSame('false', $policy->apply(false));
        self::assertSame('', $policy->apply(null));
        self::assertSame('', $policy->apply(''));
        self::assertSame(0, $policy->sanitizedCells());
    }

    public function testCanBeTurnedOffWhenTheConsumerWantsTheRawValue(): void
    {
        $policy = new CellPolicy(false);

        self::assertSame('=1+1', $policy->apply('=1+1'));
        self::assertSame(0, $policy->sanitizedCells());
    }

    public function testCountsEveryValueItChanged(): void
    {
        $policy = new CellPolicy();
        $policy->apply('=1');
        $policy->apply('ok');
        $policy->apply('@SUM(A1)');

        self::assertSame(2, $policy->sanitizedCells());
    }
}
