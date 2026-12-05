<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Tests\Support\FakeExporter;
use JOOservices\Reporter\Tests\Support\HeadcountDto;
use JOOservices\Reporter\Tests\Support\HeadcountReport;
use JOOservices\Reporter\Tests\Support\InvoiceTotalsReport;
use JOOservices\Reporter\Tests\Support\UpperCaseFormatter;
use PHPUnit\Framework\TestCase;

/**
 * What a consumer does with nothing but the public API: register two independent reports, run both
 * through the same service, and stay free of any framework.
 */
final class CleanConsumerTest extends TestCase
{
    public function testTwoIndependentReportsShareOneServiceWithoutEditingIt(): void
    {
        $formatters = new FormatterRegistry(['upper' => new UpperCaseFormatter()]);
        $exporter = new FakeExporter(Format::CSV);
        $service = new ReportService(
            new Planner(
                new ReportRegistry([new InvoiceTotalsReport(), new HeadcountReport()]),
                new ExporterRegistry([$exporter]),
                $formatters,
                new DateTimeZone('UTC'),
            ),
            $formatters,
        );

        $invoices = $service->export(
            new ExportRequest(
                'invoice-totals',
                ReportInput::ofRows([
                    [
                        'number' => 'INV-1',
                        'issued_at' => new DateTimeImmutable('2026-11-30T10:00:00+07:00'),
                        'net_amount' => '1250.75',
                        'settled' => true,
                    ],
                ], ['period' => '2026-11']),
                Format::CSV,
            ),
            new FileTarget('/tmp/invoice-totals.csv'),
        );

        self::assertSame(['Invoice', 'Issued', 'Net amount', 'Settled'], $exporter->headers);
        self::assertSame([['INV-1', '2026-11-30', '1250.75', true]], $exporter->rows);
        self::assertSame(1, $invoices->rows->written);

        $headcount = $service->export(
            new ExportRequest(
                'headcount',
                ReportInput::ofObject(new HeadcountDto('2026-11', [
                    ['department' => 'Cardiology', 'people' => 12],
                    ['department' => 'Paediatrics', 'people' => 7],
                ])),
                Format::CSV,
            ),
            new FileTarget('/tmp/headcount.csv'),
        );

        self::assertSame(['Department', 'People'], $exporter->headers);
        self::assertSame(2, $headcount->rows->written);
        self::assertSame(
            [['INV-1', '2026-11-30', '1250.75', true], ['CARDIOLOGY', 12], ['PAEDIATRICS', 7]],
            $exporter->rows,
        );
    }

    public function testNoFrameworkClassIsLoadedByTheCoreService(): void
    {
        $loaded = array_merge(get_declared_classes(), get_declared_interfaces());
        $frameworkClasses = array_filter(
            $loaded,
            static fn (string $class): bool => str_starts_with($class, 'Phalcon\\')
                || str_starts_with($class, 'Illuminate\\'),
        );

        self::assertSame([], array_values($frameworkClasses));
        self::assertFalse(class_exists('Phalcon\\Di\\Di', false));
        self::assertFalse(class_exists('Illuminate\\Container\\Container', false));
    }
}
