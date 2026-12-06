<?php

/**
 * Builds the golden spreadsheet fixtures: the exported workbook read back by PhpSpreadsheet, cell by
 * cell, with the data type a spreadsheet application would see.
 */

declare(strict_types=1);

require getenv('REPORTER_AUTOLOAD') ?: dirname(__DIR__, 3) . '/vendor/autoload.php';
require __DIR__ . '/report.php';

use JOOservices\Reporter\Tests\Fixtures\Golden\GoldenReport;

$write = ($argv[1] ?? 'write') !== 'check';
$actual = GoldenReport::record();
$path = __DIR__ . '/spreadsheets.json';
$json = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

if ($write) {
    file_put_contents($path, $json);
    printf("golden fixtures written: %d bytes\n", strlen($json));

    exit(0);
}

$expected = file_get_contents($path);

if ($expected === $json) {
    echo "golden fixtures match\n";

    exit(0);
}

fwrite(STDERR, "golden fixtures differ from the recorded ones\n");

exit(1);
