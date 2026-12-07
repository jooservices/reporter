<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Bench;

use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\StreamTarget;
use PhpBench\Attributes\Assert;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;

/**
 * The streaming path, measured rather than assumed.
 *
 * The times belong to the machine that ran them and are printed, not asserted: a threshold on a
 * shared runner measures the runner. What **is** asserted is the promise the package actually
 * makes - memory does not grow with the row count - and it is asserted at two sizes an order of
 * magnitude apart, so an export that starts collecting rows fails here instead of in production.
 */
#[BeforeMethods('setUp')]
final class CsvExportBench
{
    private ReportService $service;

    public function setUp(): void
    {
        $this->service = Reporter::create()
            ->withReport(new BenchReport())
            ->withExporter(new CsvExporter(), new JsonlExporter())
            ->build();
    }

    /**
     * @param array{rows: int} $params
     */
    #[Revs(5)]
    #[Iterations(3)]
    #[ParamProviders('rowCounts')]
    #[Assert('mode(variant.mem.peak) < 8 megabytes')]
    public function benchCsv(array $params): void
    {
        $this->export(Format::CSV, $params['rows']);
    }

    /**
     * @param array{rows: int} $params
     */
    #[Revs(5)]
    #[Iterations(3)]
    #[ParamProviders('rowCounts')]
    #[Assert('mode(variant.mem.peak) < 8 megabytes')]
    public function benchJsonLines(array $params): void
    {
        $this->export(Format::JSONL, $params['rows']);
    }

    /**
     * @return iterable<string, array{rows: int}>
     */
    public function rowCounts(): iterable
    {
        yield 'thousand' => ['rows' => 1_000];
        yield 'ten thousand' => ['rows' => 10_000];
    }

    private function export(string $format, int $rows): void
    {
        $stream = fopen('php://memory', 'w+b');

        if (!is_resource($stream)) {
            throw new \RuntimeException('No stream to write into.');
        }

        $this->service->export(
            new ExportRequest('bench', ReportInput::ofParameters(['rows' => $rows]), $format),
            new StreamTarget($stream),
            new ExportControl(),
        );

        fclose($stream);
    }
}

/**
 * A report whose rows are generated from its parameters, so a benchmark measures the export and not
 * the fixture that fed it.
 */
final readonly class BenchReport implements ReportDefinition
{
    public function id(): string
    {
        return 'bench';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $rows = $input->parameters['rows'] ?? 1_000;

        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('visits', 'Lượt', ColumnType::Integer),
                new Column('invoiced', 'Hóa đơn', ColumnType::Decimal),
            ],
            new GeneratedRows(is_numeric($rows) ? (int) $rows : 1_000),
            new \DateTimeZone('Asia/Ho_Chi_Minh'),
        );
    }
}

/**
 * Rows made up on the spot: no database, no file, nothing to warm up.
 */
final readonly class GeneratedRows implements RowSourceFactory
{
    public function __construct(private int $rows)
    {
    }

    public function create(): RowSource
    {
        return new GeneratedRowSource($this->rows);
    }
}

final class GeneratedRowSource implements RowSource
{
    public function __construct(private readonly int $rows)
    {
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    public function open(): \Generator
    {
        for ($index = 0; $index < $this->rows; ++$index) {
            yield [
                'department' => 'Khoa Nội tổng hợp ' . ($index % 7),
                'patient' => sprintf('BN-%06d', $index),
                'visits' => $index % 23,
                'invoiced' => sprintf('%d.%02d', $index % 1_000, $index % 100),
            ];
        }
    }

    public function close(): void
    {
    }
}
