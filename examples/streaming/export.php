<?php

declare(strict_types=1);

/**
 * Phase 2 demo: the same report exported from a live database cursor to CSV and to JSONL, one row at
 * a time, with progress and measurements printed.
 *
 * Usage: php examples/streaming/export.php /path/to/output-directory
 * The fixtures database must be running: tools/fixtures-db reset
 */

use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\Examples\DepartmentEncountersReport;
use JOOservices\Reporter\Examples\PdoCursorSource;
use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;

// A consumer requires the autoloader of its own project. REPORTER_AUTOLOAD overrides that for
// a runtime matrix container, where the dependencies live in a directory of their own.
require getenv('REPORTER_AUTOLOAD') ?: __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../shared/PdoCursorSource.php';
require __DIR__ . '/../shared/DepartmentEncountersReport.php';

$directory = $argv[1] ?? sys_get_temp_dir();
$dsn = getenv('REPORTER_FIXTURES_DSN');
$connection = new PDO(
    is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql:host=127.0.0.1;port=15437;dbname=reporter_fixtures',
    'reporter',
    'reporter',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$printer = new class implements ExportObserver {
    public function exportStarted(ExportRequest $request): void
    {
        printf("start %s as %s\n", $request->reportId, $request->formatId);
    }

    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void
    {
        printf("  progress rows=%d bytes=%d\n", $rowsRead, $bytesWritten);
    }

    public function exportFinished(ExportResult $result): void
    {
        printf("  finished rows=%d bytes=%d\n", $result->rows->written, $result->file->bytes);
    }

    public function exportFailed(ExportRequest $request, ReporterException $failure): void
    {
        printf("  failed %s: %s\n", $request->reportId, $failure->getMessage());
    }
};

$formatters = new FormatterRegistry();
$service = new ReportService(
    new Planner(
        new ReportRegistry([new DepartmentEncountersReport(new PdoCursorSource($connection))]),
        new ExporterRegistry([new CsvExporter(), new JsonlExporter()]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
    $printer,
);

foreach ([Format::CSV, Format::JSONL] as $format) {
    $result = $service->export(
        new ExportRequest('department-encounters', ReportInput::ofRows([]), $format),
        new FileTarget($directory . '/department-encounters.' . $format),
        new ExportControl(new Limits(maxRows: 100000), new NeverCancelled(), 2),
    );

    printf(
        "artifact: %s\nbytes: %d\nrows: %d\nsha256: %s\nseconds: %.4f\n",
        (string) $result->file->uri,
        $result->file->bytes,
        $result->rows->written,
        (string) $result->file->checksum,
        $result->diagnostics->totalSeconds(),
    );
}
