<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use JOOservices\Reporter\Tests\Fixtures\Golden\GoldenReport;
use PHPUnit\Framework\TestCase;

/**
 * The approved output: every cell of the exported XLSX and ODS, as an independent reader sees it,
 * compared with the recorded fixture. A change in a value, a data type or a formatted string fails
 * here, which is what keeps a refactor from quietly changing what a reader sees.
 */
final class GoldenSpreadsheetTest extends TestCase
{
    public function testEveryCellOfBothFormatsMatchesTheApprovedFixture(): void
    {
        require_once dirname(__DIR__) . '/Fixtures/golden/report.php';

        /** @var array<string, array<string, array{value: scalar|null, type: string, formatted: string}>> $expected */
        $expected = json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/Fixtures/golden/spreadsheets.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame($expected, GoldenReport::record());
    }

    public function testTheApprovedFixtureStatesWhatASpreadsheetApplicationSees(): void
    {
        /** @var array<string, array<string, array{value: scalar|null, type: string, formatted: string}>> $golden */
        $golden = json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/Fixtures/golden/spreadsheets.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        foreach (['xlsx', 'ods'] as $format) {
            self::assertArrayHasKey($format, $golden);
            $cells = $golden[$format];

            self::assertSame('Khoa', $cells['A1']['value'], $format . ': the header is the declared one');
            self::assertSame(412, $cells['B2']['value'], $format . ': a count is a number');
            self::assertSame('n', $cells['B2']['type'], $format . ': and the reader sees a number');
            self::assertSame('184500.00', $cells['C2']['value'], $format . ': a decimal keeps its digits');
            self::assertSame('2026-11-30', $cells['D2']['value'], $format . ': the local date, not the UTC one');
            self::assertSame('2026-12-01', $cells['D3']['value'], $format . ': the day after the boundary');
            self::assertTrue($cells['E2']['value'], $format . ': a boolean is a boolean');
            self::assertNull($cells['C3']['value'], $format . ': an empty value stays empty');
            self::assertSame(
                "'=SUM(A1:A2)",
                $cells['A4']['value'],
                $format . ': a formula-looking value is text, not a formula',
            );
            self::assertSame(-7, $cells['B4']['value'], $format . ': a negative number survives');
            self::assertSame('0.05', $cells['C4']['value'], $format . ': a small decimal is not rounded away');
        }
    }
}
