<?php

/**
 * The suite's autoloader. A project has one vendor directory and that is the default; a runtime
 * matrix container installs the dependencies of each runtime in a directory of its own and names it
 * in REPORTER_AUTOLOAD. Everything that runs the suite - PHPUnit, Infection and the tools - resolves
 * it here, so no caller has to pass a path.
 */

declare(strict_types=1);

$autoload = getenv('REPORTER_AUTOLOAD');
$autoload = is_string($autoload) && $autoload !== '' ? $autoload : dirname(__DIR__) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    fwrite(STDERR, 'The autoloader ' . $autoload . " does not exist. Run composer install.\n");

    exit(1);
}

require $autoload;

// The suite measures a page rasterized at 300 dpi, where one A4 image is about 35 MB, so it states
// the memory it needs instead of depending on the ini of whatever runtime runs it. A caller that
// already allows more keeps its own limit.
$configured = ini_get('memory_limit');
$needed = 512 * 1024 * 1024;
$current = match (true) {
    !is_string($configured) => 0,
    $configured === '-1' => PHP_INT_MAX,
    default => (int) $configured * match (strtolower(substr($configured, -1))) {
        'g' => 1024 ** 3,
        'm' => 1024 ** 2,
        'k' => 1024,
        default => 1,
    },
};

if ($current < $needed) {
    ini_set('memory_limit', (string) $needed);
}
