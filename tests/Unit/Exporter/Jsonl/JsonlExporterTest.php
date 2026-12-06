<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Jsonl;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Exception\LimitExceededException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlOptions;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use JOOservices\Reporter\Tests\Support\RecordingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\UnicodeReport;
use PHPUnit\Framework\TestCase;

final class JsonlExporterTest extends TestCase
{
    public function testDeclaresItselfAsAStreamingJsonlFormat(): void
    {
        $exporter = new JsonlExporter();

        self::assertSame(Format::JSONL, $exporter->formatId());
        self::assertSame([Capability::Streaming], $exporter->capabilities());
    }

    public function testWritesOneObjectPerRowKeyedByColumn(): void
    {
        $store = new InMemoryFileStore();

        $outcome = (new JsonlExporter())->export(
            $this->plan([
                ['department' => 'Nội tổng hợp', 'note' => 'ổn/đủ', 'people' => 12],
                ['department' => '北京办公室', 'note' => null, 'people' => 0],
            ]),
            new StoreTarget($store, 'reports/unicode.jsonl'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        $written = $store->contents('reports/unicode.jsonl');

        self::assertSame(
            '{"department":"Nội tổng hợp","note":"ổn/đủ","people":12}' . "\n"
            . '{"department":"北京办公室","note":null,"people":0}' . "\n",
            $written,
        );
        self::assertSame(2, $outcome->rows->written);
        self::assertSame(2, $outcome->rows->read);
        self::assertSame(2, $outcome->rows->accepted);
        self::assertSame(0, $outcome->rows->skipped);
        self::assertSame(strlen($written), $outcome->file->bytes);
        self::assertSame('application/x-ndjson; charset=utf-8', $outcome->file->contentType);
        self::assertSame(0, $outcome->sanitizedCells, 'JSON needs no formula policy');

        foreach (explode("\n", trim($written)) as $line) {
            self::assertIsArray(json_decode($line, true, 512, JSON_THROW_ON_ERROR));
        }
    }

    public function testCanEscapeUnicodeAndSlashesAndLeaveNullsOut(): void
    {
        $store = new InMemoryFileStore();

        (new JsonlExporter(new JsonlOptions(false, false, true)))->export(
            $this->plan([['department' => 'Nhi/khoa', 'note' => null, 'people' => 3]]),
            new StoreTarget($store, 'reports/escaped.jsonl'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(
            '{"department":"Nhi\/khoa","people":3}' . "\n",
            $store->contents('reports/escaped.jsonl'),
        );
    }

    public function testStopsAtTheRowLimitAndPublishesNothing(): void
    {
        $store = new InMemoryFileStore();

        try {
            (new JsonlExporter())->export(
                $this->plan([
                    ['department' => 'Nhi', 'note' => 'ok', 'people' => 1],
                    ['department' => 'Nội', 'note' => 'ok', 'people' => 2],
                    ['department' => 'Sản', 'note' => 'ok', 'people' => 3],
                ]),
                new StoreTarget($store, 'reports/limited.jsonl'),
                new FormatterRegistry(),
                new ExportControl(new Limits(maxRows: 2), new NeverCancelled(), 1),
            );
            self::fail('an export past its row limit must not publish');
        } catch (LimitExceededException $failure) {
            self::assertSame('maxRows', $failure->context()['limit']);
            self::assertSame(3, $failure->context()['rows']);
            self::assertSame([], $store->committed);
            self::assertSame(['reports/limited.jsonl'], $store->discarded);
        }
    }

    public function testWritesNothingForAnEmptyReport(): void
    {
        $store = new InMemoryFileStore();

        $outcome = (new JsonlExporter())->export(
            $this->plan([]),
            new StoreTarget($store, 'reports/empty.jsonl'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame('', $store->contents('reports/empty.jsonl'), 'JSON Lines has no header');
        self::assertSame(0, $outcome->rows->written);
        self::assertSame(0, $outcome->file->bytes);
    }

    public function testClosesTheSourceAfterASuccessfulExport(): void
    {
        $sources = new RecordingRowSourceFactory([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]);
        $plan = $this->plan([]);

        (new JsonlExporter())->export(
            new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata),
            new StoreTarget(new InMemoryFileStore(), 'reports/closed.jsonl'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertNotNull($sources->last);
        self::assertTrue($sources->last->isClosed(), 'a finished export releases its source');
    }

    public function testWritesIntoAStreamTheCallerOwns(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        $outcome = (new JsonlExporter())->export(
            $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
            new StreamTarget($stream),
            new FormatterRegistry(),
            new ExportControl(),
        );

        rewind($stream);

        self::assertSame('{"department":"Nhi","note":"ok","people":5}' . "\n", stream_get_contents($stream));
        self::assertNull($outcome->file->uri);
        self::assertSame(1, fwrite($stream, 'x'), 'the caller still owns an open stream');
        fclose($stream);
    }

    public function testRefusesAValueThatIsNotValidUtf8InsteadOfWritingBrokenJson(): void
    {
        $store = new InMemoryFileStore();

        try {
            (new JsonlExporter())->export(
                $this->plan([['department' => "Khoa \xC3\x28", 'note' => 'ok', 'people' => 1]]),
                new StoreTarget($store, 'reports/broken.jsonl'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a value that is not UTF-8 must not be written as JSON');
        } catch (MappingException $failure) {
            self::assertSame('A row cannot be written as JSON.', $failure->getMessage());
            self::assertSame('unicode', $failure->context()['report']);
            self::assertStringContainsString('UTF-8', (string) $failure->context()['reason']);
            self::assertSame([], $store->committed, 'nothing is published');
            self::assertSame(['reports/broken.jsonl'], $store->discarded);
        }
    }

    public function testClosesTheSourceAndPublishesNothingWhenTheRowsFail(): void
    {
        $store = new InMemoryFileStore();
        $sources = new FailingRowSourceFactory(1);

        try {
            (new JsonlExporter())->export(
                $this->planWith($sources),
                new StoreTarget($store, 'reports/failed.jsonl'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a failing row source must not produce an artifact');
        } catch (RowSourceException $failure) {
            self::assertSame(['rows' => 1], $failure->context());
            self::assertNotNull($sources->last);
            self::assertTrue($sources->last->closed);
            self::assertSame([], $store->committed);
            self::assertSame(['reports/failed.jsonl'], $store->discarded);
        }
    }

    public function testRaisesATypedFailureWhenTheDestinationStopsAcceptingBytes(): void
    {
        $stream = fopen('php://memory', 'rb');
        self::assertIsResource($stream);

        try {
            (new JsonlExporter())->export(
                $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
                new StreamTarget($stream),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a read-only destination must not look like a successful export');
        } catch (StoreException $failure) {
            self::assertSame('The destination stopped accepting bytes.', $failure->getMessage());
            self::assertSame(['bytes' => 44], $failure->context());
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function plan(array $rows): ReportPlan
    {
        return (new UnicodeReport())->plan(ReportInput::ofRows($rows));
    }

    private function planWith(FailingRowSourceFactory $sources): ReportPlan
    {
        $plan = $this->plan([]);

        return new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata);
    }
}
