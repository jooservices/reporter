<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Render;

use JOOservices\Reporter\Tests\Fixtures\Golden\GoldenPdf;
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\Pdf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type GoldenPdfRecord from GoldenPdf
 *
 * The approved appearance of the two finished reports. A PDF has no stable bytes, so what is approved
 * is everything a reader perceives: the number of pages, the paper size, the embedded fonts, the
 * placed images and the text of every page. A difference here is a visible difference in the report.
 */
final class GoldenPdfTest extends TestCase
{
    /** @var array<string, GoldenPdfRecord>|null */
    private static ?array $rendered = null;

    protected function setUp(): void
    {
        self::load();
        Pdf::requireTools();
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
    }

    #[DataProvider('reports')]
    public function testEveryPageOfTheFinishedReportMatchesTheApprovedRecord(string $report): void
    {
        self::assertArrayHasKey($report, $this->approved(), $report . ' has no approved record');
        self::assertArrayHasKey($report, $this->rendered(), $report . ' was not rendered');

        $approved = $this->approved()[$report];
        $rendered = $this->rendered()[$report];

        self::assertSame($approved['pages'], $rendered['pages'], $report . ': page count');
        self::assertSame($approved['pageSize'], $rendered['pageSize'], $report . ': paper size');
        self::assertSame($approved['fonts'], $rendered['fonts'], $report . ': embedded fonts');
        self::assertSame($approved['images'], $rendered['images'], $report . ': placed images');

        foreach ($approved['text'] as $page => $text) {
            self::assertSame($text, $rendered['text'][$page] ?? null, $report . ': the text of ' . $page);
        }
    }

    public function testTheApprovedRecordStatesWhatAReaderReceives(): void
    {
        foreach ($this->approved() as $report => $record) {
            self::assertStringContainsString('(A4)', $record['pageSize'], $report . ': printed on A4');
            self::assertNotEmpty($record['fonts'], $report . ': the document carries its fonts');

            foreach ($record['fonts'] as $font) {
                self::assertSame('yes', $font['embedded'], $report . ': ' . $font['name'] . ' is embedded');
            }

            self::assertCount(
                $record['pages'],
                $record['text'],
                $report . ': every page of the record has its text',
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reports(): iterable
    {
        self::load();

        foreach (GoldenPdf::REPORTS as $report) {
            yield $report => [$report];
        }
    }

    /**
     * The recorder lives beside the record it writes, outside the autoloaded namespace path, so it is
     * loaded explicitly: the tool and this test must read the same description of a document.
     */
    private static function load(): void
    {
        require_once dirname(__DIR__) . '/Fixtures/golden/pdf.php';
    }

    /**
     * @return array<string, GoldenPdfRecord>
     */
    private function approved(): array
    {
        $path = dirname(__DIR__) . '/Fixtures/golden/pdfs.json';
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded, 'the approved record is not readable JSON');

        /** @var array<string, GoldenPdfRecord> $decoded */
        return $decoded;
    }

    /**
     * Both reports are rendered once for the whole class: each one drives Chromium.
     *
     * @return array<string, GoldenPdfRecord>
     */
    private function rendered(): array
    {
        return self::$rendered ??= GoldenPdf::record();
    }
}
