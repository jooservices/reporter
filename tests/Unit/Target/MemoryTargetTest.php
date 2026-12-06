<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Target;

use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\MemoryTarget;
use JOOservices\Reporter\Tests\Support\FailingReport;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\SimpleReport;
use PHPUnit\Framework\TestCase;

/**
 * A destination that keeps the artifact here must behave like one that writes a file: the same
 * bytes, the same count, nothing readable before the export finished, and nothing at all after one
 * that failed.
 */
final class MemoryTargetTest extends TestCase
{
    public function testGivesBackExactlyWhatAFileTargetWouldHaveWritten(): void
    {
        $service = Reporter::create()->withReport(new SimpleReport())->withExporter(new CsvExporter())->build();
        $request = new ExportRequest('simple', ReportInput::ofRows([
            ['a' => 'Khoa Nội', 'b' => 'x,y'],
            ['a' => '北京门诊部', 'b' => "line\nbreak"],
        ]), Format::CSV);

        $path = sys_get_temp_dir() . '/jrpt-memory-' . bin2hex(random_bytes(6)) . '.csv';
        $toFile = $service->export($request, new FileTarget($path));

        $memory = new MemoryTarget();
        $toMemory = $service->export($request, $memory);

        self::assertSame((string) file_get_contents($path), $memory->artifact());
        self::assertSame($toFile->file->bytes, $toMemory->file->bytes);
        self::assertSame($toFile->rows->written, $toMemory->rows->written);
        self::assertSame(hash('sha256', $memory->artifact()), $toMemory->file->checksum);
        self::assertNull($toMemory->file->uri, 'nothing was published anywhere else');

        unlink($path);
    }

    public function testNothingIsReadableBeforeTheExportFinished(): void
    {
        $target = new MemoryTarget();

        self::assertFalse($target->hasArtifact());

        try {
            $target->artifact();
            self::fail('an artifact that does not exist cannot be read');
        } catch (StoreException $failure) {
            self::assertSame(['target' => 'memory'], $failure->context());
        }
    }

    public function testAFailedExportLeavesNothingToRead(): void
    {
        $service = Reporter::create()
            ->withReport(new FailingReport(new FailingRowSourceFactory(rowsBeforeFailure: 1)))
            ->withExporter(new CsvExporter())
            ->build();
        $target = new MemoryTarget();

        try {
            $service->export(
                new ExportRequest('failing', ReportInput::ofRows([]), Format::CSV),
                $target,
            );
            self::fail('the source fails, so the export must fail');
        } catch (RowSourceException) {
            self::assertFalse($target->hasArtifact(), 'a failed export publishes nothing');
        }
    }

    public function testItSaysWhatItIsAndThatItCanSeek(): void
    {
        $target = new MemoryTarget();

        self::assertSame('memory', $target->describe());
        self::assertTrue($target->isSeekable(), 'a spreadsheet and a PDF both need to seek');
    }

    public function testKeepsADocumentThatWasRenderedWholeAndTakesOverItsStagedCopy(): void
    {
        $target = new MemoryTarget();
        $staged = sys_get_temp_dir() . '/jrpt-staged-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($staged, "%PDF-1.7 Khoa Nội\n北京门诊部\n");

        $result = (new SinkFactory())->for($target)->publishStaged($staged, 'application/pdf');

        self::assertSame("%PDF-1.7 Khoa Nội\n北京门诊部\n", $target->artifact());
        self::assertSame(strlen($target->artifact()), $result->bytes);
        self::assertSame('application/pdf', $result->contentType);
        self::assertSame(hash('sha256', $target->artifact()), $result->checksum);
        self::assertFileDoesNotExist($staged, 'the sink takes over the staged copy');
    }

    public function testADocumentThatCannotBeReadIsAStoreFailureAndNotAnEmptyArtifact(): void
    {
        $target = new MemoryTarget();

        try {
            (new SinkFactory())->for($target)->publishStaged('/nowhere/at/all.pdf', 'application/pdf');
            self::fail('a staged file that cannot be read cannot be published');
        } catch (StoreException $failure) {
            self::assertSame(['staged' => '/nowhere/at/all.pdf'], $failure->context());
            self::assertFalse($target->hasArtifact());
        }
    }

    public function testDiscardingLeavesNothingBehindBecauseNothingWasPublished(): void
    {
        $target = new MemoryTarget();
        (new SinkFactory())->for($target)->discard();

        self::assertFalse($target->hasArtifact());
    }
}
