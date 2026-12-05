<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Smoke;

use PHPUnit\Framework\TestCase;

/**
 * Runs the published examples the way a developer runs them, in their own PHP process, and proves
 * that a plain consumer, a Phalcon consumer and a Laravel consumer produce the same artifact from
 * the same report, and that the plain run loads no framework class at all.
 */
final class ExampleConsumersTest extends TestCase
{
    /** The published consumers, and the example each one runs. */
    private const CONSUMERS = ['plain', 'phalcon', 'laravel'];

    private const EXAMPLES = [
        'plain' => 'examples/plain-php/export.php',
        'phalcon' => 'examples/phalcon/export.php',
        'laravel' => 'examples/laravel/export.php',
    ];

    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-smoke-' . bin2hex(random_bytes(6));
        foreach (self::CONSUMERS as $consumer) {
            mkdir($directory . '/' . $consumer, 0o777, true);
        }
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        foreach (self::CONSUMERS as $consumer) {
            foreach (glob($this->directory . '/' . $consumer . '/*') ?: [] as $leftover) {
                unlink($leftover);
            }

            rmdir($this->directory . '/' . $consumer);
        }

        rmdir($this->directory);
    }

    public function testEveryConsumerPublishesTheSameArtifact(): void
    {
        $artifacts = [];

        foreach (self::CONSUMERS as $consumer) {
            $directory = $this->directory . '/' . $consumer;
            $output = $this->runExample(self::EXAMPLES[$consumer], $directory);
            $artifact = $directory . '/department-headcount.csv';

            self::assertFileExists($artifact, $consumer . ': the example documents this output path');
            self::assertStringContainsString('rows: 2', $output, $consumer . ': the rows it wrote');

            $artifacts[$consumer] = $artifact;
        }

        $expected = "Department,People,Monthly payroll,Reviewed\r\n"
            . "Cardiology,18,184500.00,2026-12-01\r\n"
            . "\"Paediatrics, outpatient\",11,96250.50,2026-12-01\r\n";

        foreach ($artifacts as $consumer => $artifact) {
            self::assertSame(
                $expected,
                file_get_contents($artifact),
                $consumer . ': the same report through any consumer must produce the same bytes',
            );
            self::assertSame(
                hash_file('sha256', $artifacts['plain']),
                hash_file('sha256', $artifact),
                $consumer . ': the published artifact differs from the plain one',
            );
        }
    }

    public function testThePlainConsumerLoadsNoFrameworkClass(): void
    {
        // The autoloader of the project under test, which in a runtime matrix container is not the
        // directory a consumer's project would have.
        $autoload = getenv('REPORTER_AUTOLOAD');
        $autoload = is_string($autoload) && $autoload !== '' ? $autoload : 'vendor/autoload.php';

        $script = 'require ' . var_export($autoload, true) . ';'
            . 'require "examples/shared/DepartmentHeadcountReport.php";'
            . '$loaded = array_filter(get_declared_classes(), static fn (string $c): bool'
            . ' => str_starts_with($c, "Phalcon\\\\") || str_starts_with($c, "Illuminate\\\\"));'
            . 'echo count($loaded);';

        $output = [];
        $status = 0;
        $command = sprintf('cd %s && php -r %s 2>&1', escapeshellarg($this->root()), escapeshellarg($script));
        exec($command, $output, $status);

        self::assertSame(0, $status);
        self::assertSame(['0'], $output, 'Reporter and its report contracts pull in no framework class');
    }

    private function runExample(string $example, string $directory): string
    {
        $output = [];
        $status = 0;

        $command = sprintf(
            'cd %s && php %s %s 2>&1',
            escapeshellarg($this->root()),
            escapeshellarg($example),
            escapeshellarg($directory),
        );

        exec($command, $output, $status);

        $text = implode("\n", $output);

        self::assertSame(0, $status, 'the example must run cleanly: ' . $text);
        self::assertStringNotContainsString('Warning', $text, 'an example must not emit a PHP warning');

        return $text;
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
