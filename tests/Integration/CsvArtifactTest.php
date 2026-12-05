<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use DateTimeZone;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Tests\Support\FailingPublishStore;
use JOOservices\Reporter\Tests\Support\UnicodeReport;
use PHPUnit\Framework\TestCase;

/**
 * The whole path a consumer takes: a report, a real file on disk, and an independent CSV reader that
 * recovers the values. The failure case proves a refused publication leaves nothing behind.
 */
final class CsvArtifactTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-csv-' . bin2hex(random_bytes(6));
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

    public function testAnExportedCsvIsRecoveredByAnIndependentReader(): void
    {
        $path = $this->directory . '/unicode.csv';

        $result = $this->service()->export($this->request(), new FileTarget($path));

        self::assertFileExists($path);
        self::assertSame($path, $result->file->uri);
        self::assertSame(filesize($path), $result->file->bytes);
        self::assertSame(hash_file('sha256', $path), $result->file->checksum);
        self::assertSame(2, $result->rows->written);
        self::assertSame(1, $result->diagnostics->sanitizedCells);
        self::assertSame(['plan', 'export'], array_keys($result->diagnostics->stages));

        $handle = fopen($path, 'rb');
        self::assertIsResource($handle);
        $rows = [];

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        self::assertSame([
            ['Khoa, phòng', 'Ghi chú', 'Số người'],
            ['Nội tổng hợp', "Ghi \"chú\"; nhiều\ndòng", '12'],
            ["'=1+1", '北京办公室', '7'],
        ], $rows);
    }

    public function testARefusedPublicationLeavesNoArtifactAndRaisesATypedFailure(): void
    {
        $store = new FailingPublishStore();

        try {
            $this->service()->export($this->request(), new StoreTarget($store, $this->directory . '/refused.csv'));
            self::fail('a refused publication must not look like a successful export');
        } catch (StoreException $failure) {
            self::assertSame('publication failed', $failure->getMessage());
            self::assertSame([], glob($this->directory . '/*') ?: []);
            self::assertNotSame('', $store->wrote(), 'the bytes were written before publication failed');
        }
    }

    private function service(): ReportService
    {
        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([new UnicodeReport()]),
                new ExporterRegistry([new CsvExporter()]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }

    private function request(): ExportRequest
    {
        return new ExportRequest(
            'unicode',
            ReportInput::ofRows([
                ['department' => 'Nội tổng hợp', 'note' => "Ghi \"chú\"; nhiều\ndòng", 'people' => 12],
                ['department' => '=1+1', 'note' => '北京办公室', 'people' => 7],
            ]),
            Format::CSV,
        );
    }
}
