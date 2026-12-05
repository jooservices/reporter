<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Contract;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Files\FileStore;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Formatter\ValueFormatter;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Everything a consumer may add, added from outside the package: its own report, row source,
 * formatter, PDF engine and file store. If this passes, nothing in the package had to change to
 * support them - which is the whole promise of the design.
 */
final class ConsumerExtensionTest extends TestCase
{
    public function testAConsumerSuppliesEveryPortAndTheServiceIsUnchanged(): void
    {
        $engine = new class implements PdfEngine {
            public ?string $html = null;

            /** @var array<string, string> */
            public array $assets = [];

            public function id(): string
            {
                return 'consumer-engine';
            }

            public function isRemote(): bool
            {
                return true;
            }

            public function maxRows(): int
            {
                return 10;
            }

            /**
             * @param array<string, string> $assets
             */
            public function render(string $html, array $assets): string
            {
                $this->html = $html;
                $this->assets = $assets;

                return "%PDF-1.7 rendered by a consumer's own engine";
            }
        };

        $store = new class implements FileStore {
            /** @var array<string, string> */
            public array $published = [];

            /**
             * @return resource
             */
            public function openStream(string $key)
            {
                $stream = fopen('php://memory', 'w+b');

                if (!is_resource($stream)) {
                    throw new \RuntimeException('no stream');
                }

                return $stream;
            }

            public function commit(string $key, int $bytes, string $contentType): FileResult
            {
                return new FileResult('consumer:' . $key, $bytes, $contentType);
            }

            public function publish(string $key, string $stagedPath): FileResult
            {
                $this->published[$key] = (string) file_get_contents($stagedPath);
                unlink($stagedPath);

                return new FileResult('consumer:' . $key, strlen($this->published[$key]), 'application/pdf');
            }

            public function discard(string $key): void
            {
                unset($this->published[$key]);
            }
        };

        $formatter = new class implements ValueFormatter {
            public function format(string|int|bool|null $value): string
            {
                return '«' . (string) $value . '»';
            }
        };

        $sources = new class implements RowSourceFactory {
            public function create(): RowSource
            {
                return new class implements RowSource {
                    public bool $closed = false;

                    /**
                     * @return iterable<int, array<string, mixed>>
                     */
                    public function open(): iterable
                    {
                        yield ['department' => 'Khoa Nội tổng hợp', 'visits' => 3];
                    }

                    public function close(): void
                    {
                        $this->closed = true;
                    }
                };
            }
        };

        $report = new class ($sources) implements ReportDefinition {
            public function __construct(private readonly RowSourceFactory $sources)
            {
            }

            public function id(): string
            {
                return 'consumer-report';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    $this->id(),
                    [
                        new Column('department', 'Khoa', ColumnType::Text, 'quoted'),
                        new Column('visits', 'Lượt', ColumnType::Integer),
                    ],
                    $this->sources,
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                    ['title' => 'Báo cáo của consumer', 'period' => '2026-11', 'total_label' => 'Tổng'],
                );
            }
        };

        $formatters = new FormatterRegistry(['quoted' => $formatter]);
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition(
                    'consumer-template',
                    'php',
                    TemplateLayout::Table,
                    dirname(__DIR__) . '/Fixtures/pdf/table.php',
                    ['consumer-engine'],
                    ['title', 'period', 'total_label'],
                ),
            ]),
            new PdfEngineRegistry([$engine]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        $service = new ReportService(
            new Planner(
                new ReportRegistry([$report]),
                new ExporterRegistry([$exporter]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );

        $result = $service->export(
            new ExportRequest(
                'consumer-report',
                ReportInput::ofRows([]),
                Format::PDF,
                'consumer-template',
                'consumer-engine',
            ),
            new StoreTarget($store, 'reports/consumer.pdf'),
            new ExportControl(),
        );

        self::assertSame(1, $result->rows->written);
        self::assertSame('consumer:reports/consumer.pdf', $result->file->uri);
        self::assertSame('consumer-engine', $result->diagnostics->engineId);
        self::assertTrue($result->diagnostics->engineIsRemote);
        self::assertStringContainsString(
            '«Khoa Nội tổng hợp»',
            (string) $engine->html,
            "the consumer's own formatter shaped the value the template drew",
        );
        self::assertSame(
            ['reports/consumer.pdf' => "%PDF-1.7 rendered by a consumer's own engine"],
            $store->published,
            "and the consumer's own store published what its engine produced",
        );
    }
}
