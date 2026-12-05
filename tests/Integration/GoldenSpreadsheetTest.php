<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use JOOservices\Reporter\Tests\Fixtures\Golden\GoldenReport;
use JOOservices\Reporter\Tests\Support\Languages;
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

        $languages = Languages::rows();
        $edge = count($languages) + 2;

        foreach (['xlsx', 'ods'] as $format) {
            self::assertArrayHasKey($format, $golden);
            $cells = $golden[$format];

            self::assertSame('Khoa', $cells['A1']['value'], $format . ': the header is the declared one');

            $row = 2;

            foreach ($languages as $tag => $expected) {
                self::assertSame(
                    $expected['department'],
                    $cells['A' . $row]['value'],
                    $format . ': ' . $tag . ' lost its label',
                );
                self::assertSame($expected['visits'], $cells['B' . $row]['value'], $format . ': ' . $tag);
                self::assertSame('n', $cells['B' . $row]['type'], $format . ': ' . $tag . ' is a number');
                self::assertSame($expected['revenue'], $cells['C' . $row]['value'], $format . ': ' . $tag);
                self::assertSame(
                    '2026-11-30',
                    $cells['D' . $row]['value'],
                    $format . ': the local date, not the UTC one',
                );
                self::assertTrue($cells['E' . $row]['value'], $format . ': a boolean is a boolean');
                ++$row;
            }

            self::assertNull($cells['C' . $edge]['value'], $format . ': an empty amount stays empty');
            self::assertSame(
                '2026-12-01',
                $cells['D' . $edge]['value'],
                $format . ': the day after the local boundary',
            );
            self::assertSame(
                "'=SUM(A1:A2)",
                $cells['A' . ($edge + 1)]['value'],
                $format . ': a formula-looking value is text, not a formula',
            );
            self::assertSame(-7, $cells['B' . ($edge + 1)]['value'], $format . ': a negative number survives');
            self::assertSame(
                '0.05',
                $cells['C' . ($edge + 1)]['value'],
                $format . ': a small decimal is not rounded away',
            );
        }
    }
}
