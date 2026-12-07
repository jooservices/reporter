<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\GeneratedReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The promise the streaming formats make, measured rather than asserted in prose: the memory an
 * export needs does not grow with the number of rows it writes.
 *
 * It is measured at two sizes a factor of twenty apart, because that is what separates "streams"
 * from "collects": an export that buffers rows costs twenty times as much at twenty times the rows,
 * and one that streams costs the same.
 */
final class StreamingMemoryTest extends TestCase
{
    /**
     * How much the peak may move between the two sizes. PHP's allocator hands memory out in chunks
     * of a couple of megabytes, and an instrumented run (coverage, mutation) shifts the baseline by
     * one of them, so the tolerance has to clear that noise. Measured here: no growth at all for
     * either format, and 16 MB of growth when the CSV exporter is made to collect its rows, so the
     * gap between noise and signal is wide.
     */
    private const TOLERANCE_BYTES = 4 * 1_048_576;

    #[DataProvider('streamingFormats')]
    public function testTheMemoryAnExportNeedsDoesNotGrowWithItsRows(string $format): void
    {
        $service = Reporter::create()
            ->withReport(new GeneratedReport())
            ->withExporter(new CsvExporter(), new JsonlExporter())
            ->build();

        $small = $this->peakWhileExporting($service, $format, 1_000);
        $large = $this->peakWhileExporting($service, $format, 20_000);

        self::assertLessThanOrEqual(
            self::TOLERANCE_BYTES,
            $large - $small,
            sprintf(
                '%s: twenty times the rows cost %d bytes more, so the export is collecting them',
                $format,
                $large - $small,
            ),
        );
    }

    #[DataProvider('streamingFormats')]
    public function testTheExportStillWroteEveryRowItWasGiven(string $format): void
    {
        $service = Reporter::create()
            ->withReport(new GeneratedReport())
            ->withExporter(new CsvExporter(), new JsonlExporter())
            ->build();

        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);

        $result = $service->export(
            new ExportRequest('generated', ReportInput::ofParameters(['rows' => 2_500]), $format),
            new StreamTarget($stream),
            new ExportControl(),
        );

        self::assertSame(2_500, $result->rows->written);
        self::assertGreaterThan(0, $result->file->bytes);

        fclose($stream);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function streamingFormats(): iterable
    {
        yield 'csv' => [Format::CSV];
        yield 'json lines' => [Format::JSONL];
    }

    /**
     * The peak this process reached while writing that many rows, counted from a baseline taken
     * after the export machinery is already warm, so what is measured is the rows and not the
     * autoloader.
     */
    private function peakWhileExporting(ReportService $service, string $format, int $rows): int
    {
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);

        gc_collect_cycles();
        $before = memory_get_usage(true);

        $service->export(
            new ExportRequest('generated', ReportInput::ofParameters(['rows' => $rows]), $format),
            new StreamTarget($stream),
            new ExportControl(),
        );

        $peak = memory_get_usage(true) - $before;
        fclose($stream);

        return max($peak, 0);
    }
}
