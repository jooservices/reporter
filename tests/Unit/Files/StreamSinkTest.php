<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Files;

use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\Sink\StreamSink;
use JOOservices\Reporter\Target\StreamTarget;
use PHPUnit\Framework\TestCase;

/**
 * A caller-owned stream: the sink writes into it, copies a whole rendered artifact into it, and
 * never closes or deletes what is not the package's.
 */
final class StreamSinkTest extends TestCase
{
    public function testSequentialWritingGoesStraightIntoTheCallersStream(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        $sink = new StreamSink(new StreamTarget($stream));

        fwrite($sink->open(), 'a,b');
        $result = $sink->finish(3, 'text/csv');
        $sink->discard();

        rewind($stream);

        self::assertSame('a,b', stream_get_contents($stream));
        self::assertNull($result->uri, 'a stream has no address to report');
        self::assertSame(3, $result->bytes);
        self::assertSame('text/csv', $result->contentType);
        self::assertNull($result->checksum);
        self::assertSame(1, fwrite($stream, 'x'), 'the stream is still the caller is');

        fclose($stream);
    }

    public function testCopiesAWholeRenderedArtifactIntoTheStreamAndTakesOverTheTemporaryCopy(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        $staged = tempnam(sys_get_temp_dir(), 'jrpt');
        self::assertIsString($staged);
        file_put_contents($staged, 'PK rendered workbook');

        $result = (new StreamSink(new StreamTarget($stream)))->publishStaged($staged, 'application/zip');

        rewind($stream);

        self::assertSame('PK rendered workbook', stream_get_contents($stream));
        self::assertSame(20, $result->bytes);
        self::assertSame('application/zip', $result->contentType);
        self::assertNull($result->uri);
        self::assertFileDoesNotExist($staged, 'the temporary copy is gone');
        self::assertSame(1, fwrite($stream, 'x'), 'the stream stays open for the caller');

        fclose($stream);
    }

    public function testCopiesAnArtifactLargerThanOneReadAndCountsEveryByte(): void
    {
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        $staged = tempnam(sys_get_temp_dir(), 'jrpt');
        self::assertIsString($staged);
        $bytes = str_repeat("PK binary\x00payload\n", 2000);
        file_put_contents($staged, $bytes);

        $result = (new StreamSink(new StreamTarget($stream)))->publishStaged($staged, 'application/zip');

        rewind($stream);

        self::assertSame(strlen($bytes), $result->bytes, 'every byte of a large artifact is counted');
        self::assertSame($bytes, stream_get_contents($stream), 'and every byte arrives unchanged');

        fclose($stream);
    }

    public function testRefusesToPublishAnArtifactThatIsNotThere(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        try {
            (new StreamSink(new StreamTarget($stream)))->publishStaged('/nonexistent/report.xlsx', 'application/zip');
            self::fail('an artifact that does not exist cannot be published');
        } catch (StoreException $failure) {
            self::assertSame(['staged' => '/nonexistent/report.xlsx'], $failure->context());
        } finally {
            fclose($stream);
        }
    }
}
