<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Spreadsheet;

use JOOservices\Reporter\Exporter\Format\Spreadsheet\ColumnTotals;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use PHPUnit\Framework\TestCase;

/**
 * The totals row is the number a reader would otherwise work out by hand, so it has to be the number
 * the data holds. Nothing here may pass through a float.
 */
final class ColumnTotalsTest extends TestCase
{
    public function testAddsDecimalsWithoutEverTouchingAFloat(): void
    {
        $totals = $this->totals();
        $totals->add(['Cardiology', 18, '0.1']);
        $totals->add(['Paediatrics', 11, '0.2']);

        // 0.1 + 0.2 is 0.3 here, which is the whole reason a decimal column carries a string.
        self::assertSame(['Total', '29', '0.3'], $totals->row('Total'));
    }

    public function testKeepsTheFinestScaleAColumnEverUsed(): void
    {
        $totals = $this->totals();
        $totals->add(['a', 1, '10']);
        $totals->add(['b', 2, '0.25']);
        $totals->add(['c', 3, '1.5']);

        self::assertSame(['Total', '6', '11.75'], $totals->row('Total'));
    }

    public function testSubtractsANegativeAmountInsteadOfAddingIt(): void
    {
        $totals = $this->totals();
        $totals->add(['refund', 1, '-250.50']);
        $totals->add(['payment', 1, '1000.00']);

        self::assertSame(['Total', '2', '749.50'], $totals->row('Total'));
    }

    public function testLeavesEveryColumnItCannotTotalEmpty(): void
    {
        $totals = $this->totals();
        $totals->add(['Khoa Nội', 4, '12.00']);

        $row = $totals->row('Tổng');

        self::assertSame('Tổng', $row[0], 'the label goes in the first column');
        self::assertSame('12.00', $row[2]);
        self::assertCount(3, $row, 'a totals row has exactly the columns the report has');
    }

    public function testIgnoresAValueThatIsNotANumberRatherThanGuessing(): void
    {
        $totals = $this->totals();
        $totals->add(['a', 5, '12.00']);
        $totals->add(['b', null, 'n/a']);
        $totals->add(['c', 5, null]);
        $totals->add(['d', true, '12abc']);
        $totals->add(['e', false, 'abc12']);
        $totals->add(['f', null, '--12']);

        // A column with nothing in it does not stop the columns after it from being totalled.
        $totals->add(['g', null, '5.00']);

        // A boolean is not a count, and none of "12abc", "abc12" or "--12" is an amount: a total
        // that quietly read any of them would be a number nobody could reproduce from the data.
        // "--12" is the one that proves the pattern is anchored at both ends: unanchored it reads
        // as minus twelve.
        self::assertSame(['Total', '10', '17.00'], $totals->row('Total'));
    }

    public function testReadsAPaddedFractionAsDecimalDigitsAndNotAsOctal(): void
    {
        $totals = $this->totals();
        $totals->add(['a', 0, '0.09']);
        $totals->add(['b', 0, '0.08']);

        // "009" and "008" are decimal; read in any other base they are not seventeen hundredths.
        self::assertSame(['Total', '0', '0.17'], $totals->row('Total'));
    }

    public function testATotalThatCancelsOutIsZeroAndNotMinusZero(): void
    {
        $totals = $this->totals();
        $totals->add(['charge', 1, '1.50']);
        $totals->add(['refund', -1, '-1.50']);

        self::assertSame(['Total', '0', '0.00'], $totals->row('Total'));
    }

    public function testRendersATotalThatCameOutNegative(): void
    {
        $totals = $this->totals();
        $totals->add(['refund', -3, '-1250.75']);
        $totals->add(['payment', 1, '250.25']);

        self::assertSame(['Total', '-2', '-1000.50'], $totals->row('Total'));
    }

    public function testAReportWithNoNumericColumnHasNothingToTotal(): void
    {
        $totals = new ColumnTotals([new Column('a', 'A'), new Column('b', 'B')]);

        self::assertFalse($totals->wanted());
    }

    public function testAColumnThatSawNoRowTotalsToZero(): void
    {
        self::assertSame(['Total', '0', '0'], $this->totals()->row('Total'));
    }

    private function totals(): ColumnTotals
    {
        return new ColumnTotals([
            new Column('department', 'Department'),
            new Column('people', 'People', ColumnType::Integer),
            new Column('amount', 'Amount', ColumnType::Decimal),
        ]);
    }
}
