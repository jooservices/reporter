<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use JOOservices\Reporter\Format;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * What the engine actually writes into a workbook, read back by a library other than the one that
 * wrote it. A presentation that only exists in our own objects is not a presentation.
 */
final class SpreadsheetPresentationTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/jrpt-present-' . bin2hex(random_bytes(6)) . '.xlsx';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testEverySheetKeepsItsHeaderInView(): void
    {
        $engine = new OpenSpoutEngine();
        $engine->present(new SheetPresentation(freezeHeader: true));
        $engine->open($this->path, Format::XLSX, 'First');
        $engine->writeRow(['Khoa', 'Lượt']);
        $engine->writeRow(['Nội', 1]);
        $engine->startSheet('Second');
        $engine->writeRow(['Khoa', 'Lượt']);
        $engine->writeRow(['Nhi', 2]);
        $engine->close();

        $workbook = IOFactory::load($this->path);

        // A long report continues on another sheet, and a reader scrolling that one needs the
        // header just as much as on the first.
        self::assertSame('A2', $workbook->getSheetByName('First')?->getFreezePane());
        self::assertSame('A2', $workbook->getSheetByName('Second')?->getFreezePane());
    }

    public function testASheetNobodyAskedToFreezeScrollsAsItAlwaysDid(): void
    {
        $engine = new OpenSpoutEngine();
        $engine->present(new SheetPresentation([1 => 24.0]));
        $engine->open($this->path, Format::XLSX, 'Plain');
        $engine->writeRow(['Khoa']);
        $engine->close();

        $sheet = IOFactory::load($this->path)->getActiveSheet();

        self::assertNull($sheet->getFreezePane());
        self::assertSame(24.0, $sheet->getColumnDimension('A')->getWidth());
    }

    public function testTheOdsWriterIsLeftAloneBecauseItHasNoSheetView(): void
    {
        $path = substr($this->path, 0, -4) . 'ods';
        $engine = new OpenSpoutEngine();
        $engine->present(new SheetPresentation(freezeHeader: true));
        $engine->open($path, Format::ODS, 'Plain');
        $engine->writeRow(['Khoa']);
        $engine->close();

        self::assertFileExists($path, 'the workbook is still written');
        self::assertNull(IOFactory::load($path)->getActiveSheet()->getFreezePane());

        unlink($path);
    }

    public function testTheEngineSaysWhichFormatCanKeepAHeaderInView(): void
    {
        $engine = new OpenSpoutEngine();

        self::assertTrue($engine->supportsFrozenHeader(Format::XLSX));
        self::assertFalse($engine->supportsFrozenHeader(Format::ODS));
    }
}
