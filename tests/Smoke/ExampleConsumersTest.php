<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Smoke;

use PHPUnit\Framework\TestCase;

/**
 * Runs the two published examples the way a developer runs them, in their own PHP process, and
 * proves that a plain consumer and a Phalcon consumer produce the same artifact from the same
 * report, and that the plain run loads no framework class at all.
 */
final class ExampleConsumersTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-smoke-' . bin2hex(random_bytes(6));
        mkdir($directory . '/plain', 0o777, true);
        mkdir($directory . '/phalcon', 0o777, true);
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        foreach (['plain', 'phalcon'] as $consumer) {
            foreach (glob($this->directory . '/' . $consumer . '/*') ?: [] as $leftover) {
                unlink($leftover);
            }

            rmdir($this->directory . '/' . $consumer);
        }

        rmdir($this->directory);
    }

    public function testBothConsumersPublishTheSameArtifact(): void
    {
        $plain = $this->runExample('examples/plain-php/export.php', $this->directory . '/plain');
        $phalcon = $this->runExample('examples/phalcon/export.php', $this->directory . '/phalcon');

        $plainArtifact = $this->directory . '/plain/department-headcount.csv';
        $phalconArtifact = $this->directory . '/phalcon/department-headcount.csv';

        self::assertFileExists($plainArtifact, 'the plain example documents this output path');
        self::assertFileExists($phalconArtifact, 'the Phalcon example documents this output path');
        self::assertSame(
            file_get_contents($plainArtifact),
            file_get_contents($phalconArtifact),
            'the same report through two consumers must produce the same bytes',
        );
        self::assertStringContainsString('rows: 2', $plain);
        self::assertStringContainsString('rows: 2', $phalcon);
        self::assertSame(
            hash_file('sha256', $plainArtifact),
            hash_file('sha256', $phalconArtifact),
        );

        $expected = "Department,People,Monthly payroll,Reviewed\r\n"
            . "Cardiology,18,184500.00,2026-12-01\r\n"
            . "\"Paediatrics, outpatient\",11,96250.50,2026-12-01\r\n";

        self::assertSame($expected, file_get_contents($plainArtifact));
    }

    public function testThePlainConsumerLoadsNoFrameworkClass(): void
    {
        $script = 'require "vendor/autoload.php";'
            . 'require "examples/shared/DepartmentHeadcountReport.php";'
            . '$loaded = array_filter(get_declared_classes(), static fn (string $c): bool'
            . ' => str_starts_with($c, "Phalcon\\\\"));'
            . 'echo count($loaded);';

        $output = [];
        $status = 0;
        $command = sprintf('cd %s && php -r %s 2>&1', escapeshellarg($this->root()), escapeshellarg($script));
        exec($command, $output, $status);

        self::assertSame(0, $status);
        self::assertSame(['0'], $output, 'Reporter and its report contracts pull in no Phalcon class');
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
