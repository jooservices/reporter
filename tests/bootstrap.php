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
