<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\PdoRowSourceFactory;
use PHPUnit\Framework\TestCase;

/**
 * The same cursor-backed report written into a stream the caller owns, as CSV and as JSONL: every
 * line must parse, the totals must match the SQL oracle, and the stream must come back to the caller
 * still open.
 */
final class StreamedJsonlExportTest extends TestCase
{
    protected function setUp(): void
    {
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
    }

    public function testBothStreamingFormatsAgreeWithTheOracleOnAStreamTheCallerOwns(): void
    {
        $expectedNetByPayer = FixtureDatabase::expected('hospital');
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);

        $service = $this->service();
        $jsonl = $service->export(
            new ExportRequest('payer-net', ReportInput::ofRows([]), Format::JSONL),
            new StreamTarget($stream),
            new ExportControl(),
        );

        rewind($stream);
        $lines = array_values(array_filter(explode("\n", (string) stream_get_contents($stream))));
        $netByPayer = [];

        foreach ($lines as $line) {
            /** @var array{payer: string, net: string} $row */
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $netByPayer['net_by_payer|' . $row['payer']] = $row['net'];
        }

        self::assertSame(2, $jsonl->rows->written);
        self::assertSame(
            [
                'net_by_payer|Bảo hiểm Y tế Quốc gia' => $expectedNetByPayer['net_by_payer|Bảo hiểm Y tế Quốc gia'],
                'net_by_payer|Người bệnh tự chi trả' => $expectedNetByPayer['net_by_payer|Người bệnh tự chi trả'],
            ],
            $netByPayer,
            'the JSONL artifact carries the values the oracle computed',
        );
        self::assertSame(1, fwrite($stream, "\n"), 'the caller still owns an open stream');
        fclose($stream);

        $csvStream = fopen('php://temp', 'w+b');
        self::assertIsResource($csvStream);

        $csv = $service->export(
            new ExportRequest('payer-net', ReportInput::ofRows([]), Format::CSV),
            new StreamTarget($csvStream),
            new ExportControl(),
        );

        rewind($csvStream);
        $rows = [];

        while (($row = fgetcsv($csvStream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($csvStream);

        self::assertSame($jsonl->rows->written, $csv->rows->written, 'both formats see the same rows');
        self::assertSame(['Payer', 'Net'], $rows[0]);
        self::assertSame(
            [
                ['Bảo hiểm Y tế Quốc gia', $expectedNetByPayer['net_by_payer|Bảo hiểm Y tế Quốc gia']],
                ['Người bệnh tự chi trả', $expectedNetByPayer['net_by_payer|Người bệnh tự chi trả']],
            ],
            [$rows[1], $rows[2]],
            'CSV and JSONL cannot disagree about the same report',
        );
    }

    public function testAFormatThatNeedsToSeekIsRefusedBeforeTheCursorOpens(): void
    {
        $sources = $this->sources();
        $pipe = popen('cat > /dev/null', 'w');
        self::assertIsResource($pipe);

        try {
            $this->service($sources, seekableFormat: true)->export(
                new ExportRequest('payer-net', ReportInput::ofRows([]), Format::XLSX),
                new StreamTarget($pipe),
                new ExportControl(),
            );
            self::fail('a format that must seek cannot write into a forward-only stream');
        } catch (CapabilityException $failure) {
            self::assertSame('xlsx', $failure->context()['format']);
            self::assertNull($sources->last, 'the refusal comes before the cursor is opened');
        } finally {
            pclose($pipe);
        }
    }

    private function sources(): PdoRowSourceFactory
    {
        return new PdoRowSourceFactory(FixtureDatabase::connection(), <<<'SQL'
            SELECT p.name AS payer,
                   to_char(sum(CASE WHEN pay.kind = 'payment' THEN pay.amount ELSE -pay.amount END),
                           'FM999999999.00') AS net
            FROM hospital.payment pay
            JOIN hospital.invoice_allocation ia ON ia.id = pay.allocation_id
            JOIN hospital.invoice i ON i.id = ia.invoice_id
            JOIN hospital.payer p ON p.id = ia.payer_id
            WHERE (i.issued_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                  BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
            GROUP BY p.name
            ORDER BY p.name
            SQL);
    }

    private function service(?PdoRowSourceFactory $sources = null, bool $seekableFormat = false): ReportService
    {
        $sources ??= $this->sources();
        $definition = new class ($sources) implements ReportDefinition {
            public function __construct(private readonly PdoRowSourceFactory $sources)
            {
            }

            public function id(): string
            {
                return 'payer-net';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    $this->id(),
                    [new Column('payer', 'Payer'), new Column('net', 'Net', ColumnType::Decimal)],
                    $this->sources,
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                );
            }
        };

        $exporters = [new JsonlExporter(), new CsvExporter()];

        if ($seekableFormat) {
            $exporters[] = new \JOOservices\Reporter\Tests\Support\FakeExporter(
                Format::XLSX,
                [\JOOservices\Reporter\Capability\Capability::SeekableTargetRequired],
            );
        }

        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry($exporters),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }
}
