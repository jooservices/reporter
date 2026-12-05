<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * Runs the published phase 3 example and checks what it promises: three workbooks from one database
 * cursor, the streaming ones and the designed one, with the rows the oracle counts and the design
 * still intact.
 */
final class SpreadsheetExampleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        FixtureDatabase::rebuild('hospital');
        $directory = sys_get_temp_dir() . '/jrpt-sheet-demo-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir($this->directory);
    }

    public function testTheExampleWritesBothStreamingWorkbooksAndTheDesignedOne(): void
    {
        $root = dirname(__DIR__, 2);
        $command = sprintf(
            'cd %s && php examples/spreadsheet/export.php %s 2>&1',
            escapeshellarg($root),
            escapeshellarg($this->directory),
        );
        $output = [];
        $status = 0;
        exec($command, $output, $status);
        $text = implode("\n", $output);

        self::assertSame(0, $status, 'the example must run cleanly: ' . $text);
        self::assertStringNotContainsString('Warning', $text);

        $expected = FixtureDatabase::count(
            "SELECT count(*) FROM hospital.encounter e
             JOIN hospital.invoice i ON i.encounter_id = e.id
             WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                   BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'",
        );

        self::assertSame(3, substr_count($text, $expected . ' rows'), 'all three workbooks carry every row');

        foreach (['department-encounters.xlsx', 'department-encounters.ods'] as $name) {
            $sheet = IOFactory::load($this->directory . '/' . $name)->getActiveSheet();

            self::assertSame('Khám ngoại trú', $sheet->getTitle(), $name . ': the sheet is named');
            self::assertSame('Khoa', $sheet->getCell('A1')->getFormattedValue(), $name . ': header');
            self::assertSame(
                $expected + 1,
                $sheet->getHighestRow(),
                $name . ': a header and one row per encounter',
            );
        }

        $designed = IOFactory::load($this->directory . '/department-encounters-designed.xlsx')->getActiveSheet();

        self::assertSame('BÁO CÁO KHÁM NGOẠI TRÚ', $designed->getCell('A1')->getFormattedValue());
        self::assertTrue($designed->getStyle('A1')->getFont()->getBold(), 'the design survives');
        self::assertCount(1, $designed->getDrawingCollection(), 'the logo is still there');
        self::assertSame('2026-11', $designed->getCell('B2')->getFormattedValue(), 'the period is filled');
        self::assertSame('Nội tổng hợp', $designed->getCell('A6')->getFormattedValue(), 'rows start at the marker');
    }
}
