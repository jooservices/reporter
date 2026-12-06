<?php

declare(strict_types=1);

/**
 * Phase 4 demo: the two finished reports a reader receives, as PDF.
 *
 * Usage: php examples/pdf/export.php /path/to/output-directory
 * The fixtures database and the renderer must be running: tools/fixtures-db reset && tools/gotenberg up
 */

use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Examples\ClinicOutpatientReport;
use JOOservices\Reporter\Examples\SchoolTermReport;
use JOOservices\Reporter\Examples\VietnameseAmountFormatter;
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

// A consumer requires the autoloader of its own project. REPORTER_AUTOLOAD overrides that for
// a runtime matrix container, where the dependencies live in a directory of their own.
require getenv('REPORTER_AUTOLOAD') ?: __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../shared/PdoCursorSource.php';
require __DIR__ . '/../shared/ClinicOutpatientReport.php';
require __DIR__ . '/../shared/SchoolTermReport.php';
require __DIR__ . '/../shared/VietnameseAmountFormatter.php';

$directory = $argv[1] ?? sys_get_temp_dir();
$dsn = getenv('REPORTER_FIXTURES_DSN');
$renderer = getenv('REPORTER_RENDERER_URL');
$connection = new PDO(
    is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql:host=127.0.0.1;port=15437;dbname=reporter_fixtures',
    'reporter',
    'reporter',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

// The report is dated, so the example takes the date from the environment when it needs to be
// reproducible and from the clock otherwise.
$stamp = getenv('REPORTER_PREPARED_AT');
$preparedAt = new DateTimeImmutable(is_string($stamp) && $stamp !== '' ? $stamp : 'now');

$brand = __DIR__ . '/../../tests/Fixtures/brand';
$templates = __DIR__ . '/templates';
$factory = new Psr17Factory();
$formatters = new FormatterRegistry(['amount' => new VietnameseAmountFormatter()]);

$clinic = new ClinicOutpatientReport($connection, $preparedAt);
$school = new SchoolTermReport($connection, $preparedAt);

$exporter = new PdfExporter(
    new TemplateRegistry([
        new TemplateDefinition(
            'clinic-outpatient',
            'php',
            TemplateLayout::Document,
            $templates . '/clinic.php',
            ['gotenberg'],
            [
                'title', 'subtitle', 'organisation', 'period', 'prepared_by', 'prepared_on',
                'encounters', 'patients', 'departments', 'services', 'invoiced', 'net_insurer',
                'net_self', 'cancelled', 'open_encounters', 'total_label', 'method', 'confidentiality',
            ],
            ['hospital-logo.png', 'hospital-cover.png'],
        ),
        new TemplateDefinition(
            'school-term',
            'php',
            TemplateLayout::Document,
            $templates . '/school.php',
            ['gotenberg'],
            [
                'title', 'subtitle', 'organisation', 'term', 'period', 'prepared_by', 'prepared_on',
                'students', 'classes', 'sessions', 'present', 'attendance_rate', 'billed', 'paid',
                'withdrawn', 'timezone', 'total_label', 'method', 'confidentiality',
            ],
            ['school-logo.png', 'school-cover.png'],
        ),
    ]),
    new PdfEngineRegistry([
        new GotenbergPdfEngine(
            new Psr18Client(),
            $factory,
            $factory,
            is_string($renderer) && $renderer !== '' ? $renderer : 'http://127.0.0.1:13000',
        ),
        new DompdfPdfEngine(),
    ]),
    new PhpTemplateRenderer(),
    new AssetResolver([$brand]),
);

$service = new ReportService(
    new Planner(
        new ReportRegistry([$clinic, $school]),
        new ExporterRegistry([$exporter]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
);

foreach (['clinic-outpatient' => 'clinic-outpatient', 'school-term' => 'school-term'] as $report => $file) {
    $result = $service->export(
        new ExportRequest($report, ReportInput::ofRows([]), Format::PDF),
        new FileTarget($directory . '/' . $file . '.pdf'),
        new ExportControl(),
    );

    printf(
        "%-18s %s (%d bytes, %d rows, %s, %.3f s)\n",
        $report,
        (string) $result->file->uri,
        $result->file->bytes,
        $result->rows->written,
        (string) $result->diagnostics->engineId,
        $result->diagnostics->totalSeconds(),
    );
}
