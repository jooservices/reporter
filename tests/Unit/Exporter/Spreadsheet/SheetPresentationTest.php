<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Spreadsheet;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use PHPUnit\Framework\TestCase;

/**
 * How a sheet is presented is checked where it is written down, not where a workbook is produced: a
 * width of zero or a column numbered from the wrong end is a mistake in the wiring, and it is said
 * so at construction rather than in a file nobody can read.
 */
final class SheetPresentationTest extends TestCase
{
    public function testAskingForNothingIsTheDefaultAndSaysSo(): void
    {
        $presentation = new SheetPresentation();

        self::assertTrue($presentation->isEmpty());
        self::assertSame([], $presentation->columnWidths);
        self::assertNull($presentation->defaultColumnWidth);
        self::assertFalse($presentation->freezeHeader);
    }

    public function testKeepsTheWidthsItWasGivenAgainstTheirColumnNumbers(): void
    {
        $presentation = new SheetPresentation([1 => 36.0, 3 => 12.5], defaultColumnWidth: 18.0);

        self::assertSame([1 => 36.0, 3 => 12.5], $presentation->columnWidths);
        self::assertSame(18.0, $presentation->defaultColumnWidth);
        self::assertFalse($presentation->isEmpty());
    }

    public function testAFrozenHeaderAloneIsStillSomethingToDo(): void
    {
        self::assertFalse((new SheetPresentation(freezeHeader: true))->isEmpty());
    }

    public function testEitherKindOfWidthAloneIsAlreadySomethingToDo(): void
    {
        self::assertFalse((new SheetPresentation([1 => 20.0])->isEmpty()), 'a named width is a presentation');
        self::assertFalse((new SheetPresentation(defaultColumnWidth: 20.0))->isEmpty());
    }

    public function testRefusesAColumnNumberedFromTheWrongEnd(): void
    {
        try {
            new SheetPresentation([0 => 12.0]);
            self::fail('a spreadsheet has no column zero');
        } catch (ConfigurationException $failure) {
            self::assertSame(['column' => 0], $failure->context());
        }
    }

    public function testRefusesAWidthThatWouldHideTheColumn(): void
    {
        try {
            new SheetPresentation([2 => 0.0]);
            self::fail('a column of no width is not a presentation');
        } catch (ConfigurationException $failure) {
            self::assertSame(['column' => 2, 'width' => 0.0], $failure->context());
        }
    }

    public function testRefusesADefaultWidthThatWouldHideEveryColumn(): void
    {
        foreach ([-1.0, 0.0] as $width) {
            try {
                new SheetPresentation(defaultColumnWidth: $width);
                self::fail('a default of no width is not a presentation');
            } catch (ConfigurationException $failure) {
                self::assertSame(['defaultColumnWidth' => $width], $failure->context());
            }
        }
    }

    public function testAWorkbookHasNoTotalsRowUnlessItsLabelWasNamed(): void
    {
        self::assertFalse((new SpreadsheetOptions())->hasTotals());
        self::assertTrue((new SpreadsheetOptions(totalsLabel: 'Tổng'))->hasTotals());
    }
}
