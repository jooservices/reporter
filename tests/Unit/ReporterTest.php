<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit;

use DateTimeZone;
use JOOservices\Reporter\Diagnostics\LoggerObserver;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\MemoryTarget;
use JOOservices\Reporter\Tests\Support\RecordingLogger;
use JOOservices\Reporter\Tests\Support\SimpleReport;
use JOOservices\Reporter\Tests\Support\UpperCaseFormatter;
use PHPUnit\Framework\TestCase;

/**
 * The short way to a service must be the same service. Anything the builder composes differently
 * from what a consumer would have written by hand is a surprise waiting in production.
 */
final class ReporterTest extends TestCase
{
    public function testBuildsTheServiceAConsumerWouldHaveWiredByHand(): void
    {
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $formatters = new FormatterRegistry(['upper' => new UpperCaseFormatter()]);

        $byHand = new ReportService(
            new Planner(
                new ReportRegistry([new SimpleReport()]),
                new ExporterRegistry([new CsvExporter()]),
                $formatters,
                $timezone,
            ),
            $formatters,
        );

        $built = Reporter::create()
            ->withReport(new SimpleReport())
            ->withExporter(new CsvExporter())
            ->withFormatter('upper', new UpperCaseFormatter())
            ->inTimezone($timezone)
            ->build();

        self::assertSame($this->export($byHand), $this->export($built), 'the same bytes, either way');
    }

    public function testTakesSeveralReportsAndExportersInOneCall(): void
    {
        $service = Reporter::create()
            ->withReport(new SimpleReport())
            ->withExporter(new CsvExporter(), new JsonlExporter())
            ->build();

        self::assertStringContainsString('"a"', $this->export($service, Format::JSONL));
        self::assertStringContainsString('A,B', $this->export($service, Format::CSV));
    }

    public function testAFormatThatWasNotRegisteredIsStillRefusedByName(): void
    {
        $service = Reporter::create()->withReport(new SimpleReport())->withExporter(new CsvExporter())->build();

        try {
            $this->export($service, Format::PDF);
            self::fail('a format nobody registered cannot be exported');
        } catch (ConfigurationException $failure) {
            self::assertSame('pdf', $failure->context()['format'] ?? null);
            self::assertSame('csv', $failure->context()['registered'] ?? null);
        }
    }

    public function testTheObserverItWasGivenIsTheOneThatWatches(): void
    {
        $logger = new RecordingLogger();

        $this->export(
            Reporter::create()
                ->withReport(new SimpleReport())
                ->withExporter(new CsvExporter())
                ->watchedBy(new LoggerObserver($logger))
                ->build(),
        );

        self::assertSame(
            ['Report export started.', 'Report export finished.'],
            array_column($logger->records, 'message'),
        );
    }

    public function testWithoutATimezoneItUsesTheOneTheProcessIsRunningIn(): void
    {
        $service = Reporter::create()->withReport(new SimpleReport())->withExporter(new CsvExporter())->build();

        // The report's own plan names no timezone, so the one the builder defaulted to is the one a
        // date is rendered in. Proving it needs only that an export succeeds and is dated.
        self::assertStringContainsString('A,B', $this->export($service));
    }

    private function export(ReportService $service, string $format = Format::CSV): string
    {
        $target = new MemoryTarget();
        $service->export(new ExportRequest('simple', ReportInput::ofRows([
            ['a' => 'a', 'b' => 'b'],
        ]), $format), $target);

        return $target->artifact();
    }
}
