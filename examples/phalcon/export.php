<?php

declare(strict_types=1);

/**
 * The same Reporter service registered in a Phalcon v6 container. Reporter itself imports no
 * Phalcon class: the framework only builds the service.
 *
 * Usage: php examples/phalcon/export.php /path/to/output-directory
 */

use JOOservices\Reporter\Examples\DepartmentHeadcountReport;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use Phalcon\Di\Di;

// A consumer requires the autoloader of its own project. REPORTER_AUTOLOAD overrides that for
// a runtime matrix container, where the dependencies live in a directory of their own.
require getenv('REPORTER_AUTOLOAD') ?: __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../shared/DepartmentHeadcountReport.php';

$directory = $argv[1] ?? sys_get_temp_dir();
$container = new Di();

// Phalcon v6 binds the container to a service closure, so the closures here are not static:
// a static closure cannot be bound and Phalcon then fails to resolve the service.
$container->setShared('reporter.formatters', fn (): FormatterRegistry => new FormatterRegistry());

$container->setShared('reporter', function () use ($container): ReportService {
    $formatters = $container->get('reporter.formatters');

    return new ReportService(
        new Planner(
            new ReportRegistry([new DepartmentHeadcountReport()]),
            new ExporterRegistry([new CsvExporter()]),
            $formatters,
            new \DateTimeZone('Asia/Ho_Chi_Minh'),
        ),
        $formatters,
    );
});

$request = require __DIR__ . '/../shared/fixture.php';
$result = $container->get('reporter')->export($request, new FileTarget($directory . '/department-headcount.csv'));

printf(
    "artifact: %s\nbytes: %d\nrows: %d\nsha256: %s\nseconds: %.4f\n",
    (string) $result->file->uri,
    $result->file->bytes,
    $result->rows->written,
    (string) $result->file->checksum,
    $result->diagnostics->totalSeconds(),
);
