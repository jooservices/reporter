<?php

declare(strict_types=1);

/**
 * Phase 3 demo: the same database report as a streaming workbook and as a filled template.
 *
 * Usage: php examples/spreadsheet/export.php /path/to/output-directory
 * The fixtures database must be running: tools/fixtures-db reset
 */

use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Examples\DepartmentEncountersReport;
use JOOservices\Reporter\Examples\PdoCursorSource;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\Engine\Workbook\PhpSpreadsheetTemplateEngine;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\TemplateWorkbookExporter;
use JOOservices\Reporter\ExportRequest;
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

$formatters = new FormatterRegistry();
$report = new DepartmentEncountersReport(new PdoCursorSource($connection));
$template = __DIR__ . '/../../tests/Fixtures/templates/outpatient.xlsx';

$service = new ReportService(
    new Planner(
        new ReportRegistry([$report]),
        new ExporterRegistry([
            new SpreadsheetExporter(
                Format::XLSX,
                new OpenSpoutEngine(),
                new SpreadsheetOptions(sheetName: 'Khám ngoại trú'),
            ),
            new SpreadsheetExporter(
                Format::ODS,
                new OpenSpoutEngine(),
                new SpreadsheetOptions(sheetName: 'Khám ngoại trú'),
            ),
        ]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
);

foreach ([Format::XLSX, Format::ODS] as $format) {
    $result = $service->export(
        new ExportRequest('department-encounters', ReportInput::ofRows([]), $format),
        new FileTarget($directory . '/department-encounters.' . $format),
        new ExportControl(),
    );

    printf(
        "%-5s %s (%d bytes, %d rows, %.3f s)\n",
        $format,
        (string) $result->file->uri,
        $result->file->bytes,
        $result->rows->written,
        $result->diagnostics->totalSeconds(),
    );
}

// The same report into the designed workbook: the template keeps its title, styles and logo.
$designed = new ReportService(
    new Planner(
        new ReportRegistry([$report]),
        new ExporterRegistry([new TemplateWorkbookExporter(new PhpSpreadsheetTemplateEngine(), $template)]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
);

$filled = $designed->export(
    new ExportRequest('department-encounters', ReportInput::ofRows([]), Format::XLSX, 'outpatient'),
    new FileTarget($directory . '/department-encounters-designed.xlsx'),
    new ExportControl(),
);

printf(
    "template %s (%d bytes, %d rows, %.3f s)\n",
    (string) $filled->file->uri,
    $filled->file->bytes,
    $filled->rows->written,
    $filled->diagnostics->totalSeconds(),
);
