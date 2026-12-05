<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Engine;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Format;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenSpoutEngineTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/jrpt-engine-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->path . '*') ?: [] as $leftover) {
            unlink($leftover);
        }
    }

    public function testNamesItselfItsFormatsAndItsLimits(): void
    {
        $engine = new OpenSpoutEngine();

        self::assertSame('openspout', $engine->id());
        self::assertSame(['xlsx', 'ods'], $engine->formats());
        self::assertSame(1_048_576, $engine->maxRowsPerSheet(Format::XLSX));
        self::assertSame(1_048_576, $engine->maxRowsPerSheet(Format::ODS));
        self::assertSame(32_767, $engine->maxCellLength());
    }

    #[DataProvider('formats')]
    public function testWritesSeveralSheetsAndClosesTheWorkbook(string $format): void
    {
        $path = $this->path . '.' . $format;
        $engine = new OpenSpoutEngine();

        $engine->open($path, $format, 'Đầu kỳ');
        $engine->writeRow(['Khoa', 'Lượt']);
        $engine->writeRow(['Nội tổng hợp', 412]);
        $engine->startSheet('Cuối kỳ');
        $engine->writeRow(['Khoa', 'Lượt']);
        $engine->writeRow(['北京办公室', 97]);
        $engine->close();

        $workbook = IOFactory::load($path);

        self::assertSame(['Đầu kỳ', 'Cuối kỳ'], $workbook->getSheetNames());
        self::assertSame('Nội tổng hợp', $workbook->getSheet(0)->getCell('A2')->getFormattedValue());
        self::assertSame(97, $workbook->getSheet(1)->getCell('B2')->getValue());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'xlsx' => [Format::XLSX];
        yield 'ods' => [Format::ODS];
    }

    public function testRefusesAFormatItDoesNotWrite(): void
    {
        try {
            (new OpenSpoutEngine())->open($this->path . '.csv', Format::CSV, 'Report');
            self::fail('this engine writes workbooks, not CSV');
        } catch (CapabilityException $failure) {
            self::assertSame(['engine' => 'openspout', 'format' => 'csv'], $failure->context());
        }
    }

    public function testRefusesToWriteBeforeItWasOpened(): void
    {
        try {
            (new OpenSpoutEngine())->writeRow(['a']);
            self::fail('an engine that was never opened cannot write');
        } catch (CapabilityException $failure) {
            self::assertSame(['engine' => 'openspout'], $failure->context());
        }
    }

    public function testDiscardRemovesTheWorkbookAndTheLibrarysWorkingFiles(): void
    {
        $path = $this->path . '.xlsx';
        $before = glob(sys_get_temp_dir() . '/xlsx*') ?: [];
        $engine = new OpenSpoutEngine();

        $engine->open($path, Format::XLSX, 'Report');
        $engine->writeRow(['Khoa']);

        self::assertNotSame(
            $before,
            glob(sys_get_temp_dir() . '/xlsx*') ?: [],
            'the library is building the workbook somewhere',
        );

        $engine->discard();

        self::assertFileDoesNotExist($path);
        self::assertSame(
            $before,
            glob(sys_get_temp_dir() . '/xlsx*') ?: [],
            'a discarded export leaves nothing of the library behind either',
        );

        $engine->discard();

        self::assertFileDoesNotExist($path, 'discarding twice changes nothing');
    }

    public function testDiscardSurvivesAWorkbookThatCannotBeClosed(): void
    {
        $directory = $this->path . '-dir';
        mkdir($directory);
        $path = $directory . '/report.xlsx';
        $engine = new OpenSpoutEngine();

        $engine->open($path, Format::XLSX, 'Report');
        $engine->writeRow(['Khoa']);

        // The destination disappears under the engine, which is what a failing export looks like
        // from the outside: closing the workbook now fails, and discarding must still succeed.
        unlink($path);
        rmdir($directory);

        $engine->discard();

        self::assertFileDoesNotExist($path);

        try {
            $engine->writeRow(['again']);
            self::fail('a discarded engine is closed');
        } catch (CapabilityException $failure) {
            self::assertSame('This engine was not opened.', $failure->getMessage());
        }
    }
}
