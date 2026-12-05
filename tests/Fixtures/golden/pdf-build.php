<?php

/**
 * Builds the golden PDF record: both finished reports, described as a reader perceives them. Pass
 * "check" to compare the current render against the approved record instead of replacing it.
 */

declare(strict_types=1);

require getenv('REPORTER_AUTOLOAD') ?: dirname(__DIR__, 3) . '/vendor/autoload.php';
require __DIR__ . '/pdf.php';

use JOOservices\Reporter\Tests\Fixtures\Golden\GoldenPdf;

$write = ($argv[1] ?? 'write') !== 'check';
$path = __DIR__ . '/pdfs.json';
$json = json_encode(
    GoldenPdf::record(),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
) . "\n";

if ($write) {
    file_put_contents($path, $json);
    printf("golden PDF record written: %d bytes\n", strlen($json));

    exit(0);
}

if (file_get_contents($path) === $json) {
    echo "golden PDF record matches\n";

    exit(0);
}

$actual = dirname(__DIR__, 3) . '/build/golden-pdfs.actual.json';
file_put_contents($actual, $json);
fwrite(STDERR, "the finished reports differ from the approved record\n");
fwrite(STDERR, 'what was rendered now is in ' . $actual . "\n");

exit(1);
