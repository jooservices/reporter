#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The documentation is held to the same bar as the code. Every ```php block in README.md and under
 * docs/ must parse, and a block marked `// runnable` is executed against the package, so an example
 * that no longer matches the API fails here instead of in a reader's project.
 *
 * Parsing uses token_get_all(TOKEN_PARSE): syntax only, no symbol resolution, so a block that shows
 * a consumer's own class stays valid. A block that claims to work must say so with `// runnable`.
 *
 * Usage: php tools/check-docs.php [file-or-dir ...]   (default: README.md and docs)
 */

$root = dirname(__DIR__);
$autoload = getenv('REPORTER_AUTOLOAD');
$autoload = is_string($autoload) && $autoload !== '' ? $autoload : $root . '/vendor/autoload.php';

$paths = array_slice($argv, 1);
$paths = $paths === [] ? ['README.md', 'docs'] : $paths;
$files = [];

foreach ($paths as $path) {
    $full = str_starts_with($path, '/') ? $path : $root . '/' . $path;

    if (is_dir($full)) {
        $tree = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($tree as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isFile() && $entry->getExtension() === 'md') {
                $files[] = $entry->getPathname();
            }
        }

        continue;
    }

    if (is_file($full)) {
        $files[] = $full;

        continue;
    }

    fwrite(STDERR, 'There is no documentation at ' . $path . "\n");

    exit(1);
}

sort($files);
$checked = 0;
$ran = 0;
$failures = 0;

foreach ($files as $file) {
    $content = (string) file_get_contents($file);
    $label = substr($file, strlen($root) + 1);

    preg_match_all('/```php\s*\n(.*?)```/s', $content, $blocks, PREG_SET_ORDER);

    foreach ($blocks as $index => $block) {
        ++$checked;
        $snippet = (string) preg_replace('/^\s*<\?php\s*/', '', $block[1]);
        $where = $label . ' block ' . ($index + 1);

        try {
            token_get_all('<?php ' . $snippet, TOKEN_PARSE);
        } catch (ParseError $error) {
            fwrite(STDERR, $where . ' does not parse: ' . $error->getMessage() . "\n");
            ++$failures;

            continue;
        }

        if (!str_contains($snippet, '// runnable')) {
            continue;
        }

        ++$ran;
        $file = tempnam(sys_get_temp_dir(), 'reporter-docs-');

        if ($file === false) {
            fwrite(STDERR, 'Could not stage ' . $where . "\n");
            ++$failures;

            continue;
        }

        file_put_contents(
            $file,
            "<?php\n\ndeclare(strict_types=1);\n\nrequire " . var_export($autoload, true) . ";\n\n" . $snippet,
        );

        $output = [];
        $status = 0;
        exec('php ' . escapeshellarg($file) . ' 2>&1', $output, $status);
        unlink($file);

        if ($status !== 0) {
            fwrite(STDERR, $where . " fails when it is run:\n" . implode("\n", $output) . "\n");
            ++$failures;
        }
    }
}

printf("docs: %d blocks parsed, %d of them run, %d failed\n", $checked, $ran, $failures);

exit($failures > 0 ? 1 : 0);
