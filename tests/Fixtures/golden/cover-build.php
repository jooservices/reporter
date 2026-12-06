<?php

/**
 * Builds the approved cover snapshots: page one of each finished report, rasterized at print
 * resolution and reduced to a reviewable image. Pass "check" to measure the current render against
 * the approved snapshots instead of replacing them.
 */

declare(strict_types=1);

require getenv('REPORTER_AUTOLOAD') ?: dirname(__DIR__, 3) . '/vendor/autoload.php';
require __DIR__ . '/pdf.php';

use JOOservices\Reporter\Tests\Fixtures\Golden\CoverSnapshots;

require __DIR__ . '/cover.php';

$check = ($argv[1] ?? 'write') === 'check';
$snapshots = CoverSnapshots::render();
$failed = false;

try {
    foreach ($snapshots as $report => $page) {
        $approved = CoverSnapshots::approvedPath($report);
        $reduced = CoverSnapshots::reduced($page);

        if (!$check) {
            CoverSnapshots::write($reduced, $approved);
            printf("%-18s snapshot written: %s\n", $report, basename($approved));

            continue;
        }

        $difference = CoverSnapshots::compare($reduced, $approved);
        $tolerance = CoverSnapshots::TOLERANCE;
        printf(
            "%-18s mean difference %.4f levels (tolerance %.2f)\n",
            $report,
            $difference,
            $tolerance,
        );

        if ($difference > $tolerance) {
            $failed = true;
            $actual = dirname(__DIR__, 3) . '/build/' . $report . '-cover.actual.png';
            CoverSnapshots::write($reduced, $actual);
            fwrite(STDERR, $report . ': the cover changed; what was rendered now is in ' . $actual . "\n");
        }
    }
} finally {
    CoverSnapshots::clean();
}

exit($failed ? 1 : 0);
