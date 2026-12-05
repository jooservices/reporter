<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Render;

use DateTimeZone;
use Generator;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use JOOservices\Reporter\Tests\Support\RendererService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A table longer than a page. The heading has to come back on every page, the rows must not be lost
 * at a page break, a long value must wrap instead of running off the paper, and the total must be the
 * number of rows the export really wrote.
 */
final class PaginatedTableTest extends TestCase
{
    private const ROWS = 90;

    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-pages-' . bin2hex(random_bytes(6));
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

    #[DataProvider('engines')]
    public function testEveryPageRepeatsTheHeadingAndNoRowIsLost(string $engineId): void
    {
        $path = $this->directory . '/' . $engineId . '.pdf';
        $outcome = $this->export($path, $engineId);

        self::assertSame(self::ROWS, $outcome->rows->written);

        $pages = $this->pages($path);

        self::assertGreaterThan(1, count($pages), 'ninety rows do not fit on one page');

        foreach ($pages as $number => $text) {
            self::assertStringContainsString(
                'Khoa / Department',
                $text,
                $engineId . ': page ' . ($number + 1) . ' lost the heading',
            );
        }

        $whole = implode("\n", $pages);
        preg_match_all('/Khoa số (\d+)/u', $whole, $found);
        $numbers = array_map('intval', $found[1]);
        sort($numbers);

        self::assertSame(
            range(1, self::ROWS),
            $numbers,
            $engineId . ': every row must appear exactly once across the pages',
        );

        self::assertStringContainsString('Tổng số dòng: ' . self::ROWS, $whole, $engineId . ': the total');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function engines(): iterable
    {
        yield 'gotenberg' => ['gotenberg'];
        yield 'dompdf' => ['dompdf'];
    }

    #[DataProvider('engines')]
    public function testALongValueWrapsInsteadOfRunningOffThePaper(string $engineId): void
    {
        $path = $this->directory . '/wrap-' . $engineId . '.pdf';
        $this->export($path, $engineId, 'Khoa ' . str_repeat('rất dài ', 12));

        $text = implode("\n", $this->pages($path));
        $flat = (string) preg_replace('/\s+/u', '', $text);

        self::assertStringContainsString('rấtdàirấtdài', $flat, $engineId . ': the long value is in the page');
        self::assertMatchesRegularExpression(
            '/rất dài\s+rất dài/u',
            $text,
            $engineId . ': and it was broken across lines rather than cut',
        );
    }

    private function export(
        string $path,
        string $engineId,
        ?string $longLabel = null,
    ): \JOOservices\Reporter\ExportResult {
        $factory = RendererService::factory();
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition(
                    'table',
                    'php',
                    TemplateLayout::Table,
                    dirname(__DIR__) . '/Fixtures/pdf/table.php',
                    ['gotenberg', 'dompdf'],
                    ['title', 'period', 'total_label'],
                ),
            ]),
            new PdfEngineRegistry([
                new GotenbergPdfEngine(RendererService::client(), $factory, $factory, RendererService::url()),
                new DompdfPdfEngine(),
            ]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        $outcome = $exporter->export(
            $this->plan($engineId, $longLabel),
            new FileTarget($path),
            new FormatterRegistry(),
            new ExportControl(),
        );

        return new \JOOservices\Reporter\ExportResult(
            'paginated',
            $outcome->file,
            $outcome->rows,
            new \JOOservices\Reporter\Diagnostics\ExportDiagnostics(
                [],
                0,
                'pdf',
                $outcome->engineId,
                (bool) $outcome->engineIsRemote,
                new \DateTimeImmutable(),
                new \DateTimeImmutable(),
            ),
        );
    }

    private function plan(string $engineId, ?string $longLabel): ReportPlan
    {
        $rows = [];

        for ($row = 1; $row <= self::ROWS; ++$row) {
            $rows[] = [
                'department' => $longLabel !== null && $row === 1 ? $longLabel : 'Khoa số ' . $row,
                'visits' => $row,
            ];
        }

        $sources = new class ($rows) implements RowSourceFactory {
            /**
             * @param list<array<string, mixed>> $rows
             */
            public function __construct(private readonly array $rows)
            {
            }

            public function create(): RowSource
            {
                return new class ($this->rows) implements RowSource {
                    /**
                     * @param list<array<string, mixed>> $rows
                     */
                    public function __construct(private readonly array $rows)
                    {
                    }

                    /**
                     * @return Generator<int, array<string, mixed>>
                     */
                    public function open(): Generator
                    {
                        yield from $this->rows;
                    }

                    public function close(): void
                    {
                    }
                };
            }
        };

        return new ReportPlan(
            'paginated',
            [new Column('department', 'Khoa / Department'), new Column('visits', 'Lượt', ColumnType::Integer)],
            $sources,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            [
                'template' => 'table',
                'engine' => $engineId,
                'title' => 'Báo cáo nhiều trang',
                'period' => 'Tháng 11 năm 2026',
                'total_label' => 'Tổng số dòng',
            ],
        );
    }

    /**
     * The text of each page, in order.
     *
     * @return list<string>
     */
    private function pages(string $path): array
    {
        $info = [];
        exec(sprintf('pdfinfo %s 2>/dev/null', escapeshellarg($path)), $info, $status);

        if ($status !== 0) {
            self::markTestSkipped('poppler-utils is not installed on this machine');
        }

        $count = 0;

        foreach ($info as $line) {
            if (str_starts_with($line, 'Pages:')) {
                $count = (int) trim(substr($line, 6));
            }
        }

        $pages = [];

        for ($page = 1; $page <= $count; ++$page) {
            $output = [];
            exec(
                sprintf('pdftotext -enc UTF-8 -f %d -l %d %s - 2>/dev/null', $page, $page, escapeshellarg($path)),
                $output,
            );
            $pages[] = implode("\n", $output);
        }

        return $pages;
    }
}
