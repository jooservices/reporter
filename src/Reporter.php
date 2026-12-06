<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use DateTimeZone;
use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\Diagnostics\NullObserver;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Formatter\ValueFormatter;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportRegistry;

/**
 * The short way to a service. It composes exactly what a consumer would have composed by hand - the
 * three registries, the planner and the service - and nothing else; the registries stay public, so
 * an application that builds its own container keeps doing that.
 *
 * ```
 * $service = Reporter::create()
 *     ->withReport(new MonthlyStatement($rows))
 *     ->withExporter(new CsvExporter())
 *     ->withFormatter('amount', new VietnameseAmount())
 *     ->inTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))
 *     ->build();
 * ```
 */
final class Reporter
{
    /** @var list<ReportDefinition> */
    private array $reports = [];

    /** @var list<Exporter> */
    private array $exporters = [];

    /** @var array<string, ValueFormatter> */
    private array $formatters = [];

    private DateTimeZone $timezone;

    private ExportObserver $observer;

    private function __construct()
    {
        $this->timezone = new DateTimeZone(date_default_timezone_get());
        $this->observer = new NullObserver();
    }

    public static function create(): self
    {
        return new self();
    }

    public function withReport(ReportDefinition ...$reports): self
    {
        foreach ($reports as $report) {
            $this->reports[] = $report;
        }

        return $this;
    }

    public function withExporter(Exporter ...$exporters): self
    {
        foreach ($exporters as $exporter) {
            $this->exporters[] = $exporter;
        }

        return $this;
    }

    public function withFormatter(string $id, ValueFormatter $formatter): self
    {
        $this->formatters[$id] = $formatter;

        return $this;
    }

    /**
     * The timezone every moment in a report is rendered in, unless a report's own plan names one.
     * Without this call it is the process timezone, which is what a consumer who has not thought
     * about it already assumes.
     */
    public function inTimezone(DateTimeZone $timezone): self
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function watchedBy(ExportObserver $observer): self
    {
        $this->observer = $observer;

        return $this;
    }

    public function build(): ReportService
    {
        $formatters = new FormatterRegistry($this->formatters);

        return new ReportService(
            new Planner(
                new ReportRegistry($this->reports),
                new ExporterRegistry($this->exporters),
                $formatters,
                $this->timezone,
            ),
            $formatters,
            $this->observer,
        );
    }
}
