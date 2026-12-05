<?php

declare(strict_types=1);

/**
 * Fails unless every executable line of the package is covered.
 *
 * Line coverage is gated at 100 percent. Branch coverage is reported, not gated: Xdebug adds an
 * exception edge to every function call, so a suite that exercises every reachable path still
 * measures below 100 percent (measured: 81.8 percent on a three-method probe, 95.9 percent here).
 * The strength of the assertions is gated by mutation testing instead.
 *
 * Usage: php tools/check-coverage.php build/cobertura.xml [minimum-line-percent]
 */

$report = $argv[1] ?? 'build/cobertura.xml';
$minimum = (float) ($argv[2] ?? '100');

if (!is_file($report)) {
    fwrite(STDERR, sprintf("coverage report %s does not exist\n", $report));

    exit(1);
}

$xml = simplexml_load_file($report);

if ($xml === false) {
    fwrite(STDERR, sprintf("coverage report %s cannot be read\n", $report));

    exit(1);
}

$lineRate = (float) $xml['line-rate'] * 100;
$branchRate = (float) $xml['branch-rate'] * 100;
$failed = [];

foreach ($xml->xpath('//class') ?: [] as $class) {
    $lines = $class->xpath('lines/line') ?: [];

    if ($lines === []) {
        // A file with no executable line, such as an enum of cases or a class of constants.
        continue;
    }

    $perFile = (float) $class['line-rate'] * 100;

    if ($perFile + 0.00001 < $minimum) {
        $failed[(string) $class['filename']] = $perFile;
    }
}

$branches = $branchRate > 0.0 ? sprintf('%.2f%%', $branchRate) : 'not measured by this driver';
printf("line coverage %.2f%% (gate %.2f%%), branch coverage %s\n", $lineRate, $minimum, $branches);

if ($failed === []) {
    echo "every file meets the line-coverage gate\n";

    exit(0);
}

foreach ($failed as $file => $rate) {
    printf("  %s: %.2f%%\n", $file, $rate);
}

fwrite(STDERR, sprintf("%d file(s) below the line-coverage gate\n", count($failed)));

exit(1);
