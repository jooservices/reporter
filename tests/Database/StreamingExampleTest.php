<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Runs the published phase 2 example the way a developer runs it and checks what it promises: two
 * artifacts from one database cursor, progress while the rows move, and row counts that match the
 * oracle rather than the example's own output.
 */
final class StreamingExampleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        FixtureDatabase::rebuild('hospital');
        $directory = sys_get_temp_dir() . '/jrpt-demo-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir($this->directory);
    }

    public function testTheExampleExportsBothStreamingFormatsFromOneCursor(): void
    {
        $root = dirname(__DIR__, 2);
        $command = sprintf(
            'cd %s && php examples/streaming/export.php %s 2>&1',
            escapeshellarg($root),
            escapeshellarg($this->directory),
        );
        $output = [];
        $status = 0;
        exec($command, $output, $status);
        $text = implode("\n", $output);

        self::assertSame(0, $status, 'the example must run cleanly: ' . $text);
        self::assertStringNotContainsString('Warning', $text);
        self::assertStringNotContainsString('failed', $text);

        $expected = FixtureDatabase::count(
            "SELECT count(*) FROM hospital.encounter e
             JOIN hospital.invoice i ON i.encounter_id = e.id
             WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                   BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'",
        );

        self::assertSame(2, substr_count($text, 'rows: ' . $expected), 'both formats wrote every row');
        self::assertStringContainsString('progress rows=2', $text, 'progress is reported while rows move');

        $csv = $this->directory . '/department-encounters.csv';
        $jsonl = $this->directory . '/department-encounters.jsonl';

        self::assertFileExists($csv);
        self::assertFileExists($jsonl);
        self::assertCount(
            $expected + 1,
            file($csv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
            'the CSV carries a header and one line per encounter',
        );

        $lines = file($jsonl, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        self::assertCount($expected, $lines, 'JSON Lines carries one object per encounter');

        foreach ($lines as $line) {
            /** @var array{department: string, patient: string, started_on: string, invoiced: string} $row */
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            self::assertMatchesRegularExpression('/^2026-11-\d{2}$/', $row['started_on']);
            self::assertMatchesRegularExpression('/^\d+\.\d{2}$/', $row['invoiced']);
        }
    }
}
