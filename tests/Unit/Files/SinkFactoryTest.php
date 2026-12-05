<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Files;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Files\Sink\StoreSink;
use JOOservices\Reporter\Files\Sink\StreamSink;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Target\Target;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use PHPUnit\Framework\TestCase;

final class SinkFactoryTest extends TestCase
{
    public function testAPathAndAStoreKeyBothWriteThroughAStore(): void
    {
        $factory = new SinkFactory();

        self::assertInstanceOf(StoreSink::class, $factory->for(new FileTarget('/tmp/report.csv')));
        self::assertInstanceOf(
            StoreSink::class,
            $factory->for(new StoreTarget(new InMemoryFileStore(), 'reports/report.csv')),
        );
    }

    public function testACallerOwnedStreamWritesThroughAStreamSink(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        self::assertInstanceOf(StreamSink::class, (new SinkFactory())->for(new StreamTarget($stream)));

        fclose($stream);
    }

    public function testRefusesADestinationItHasNoSinkFor(): void
    {
        try {
            (new SinkFactory())->for($this->unknownTarget());
            self::fail('an unknown destination must not be written blindly');
        } catch (ConfigurationException $failure) {
            self::assertSame('ftp://example.invalid', $failure->context()['target']);
        }
    }

    private function unknownTarget(): Target
    {
        return new class implements Target {
            public function isSeekable(): bool
            {
                return false;
            }

            public function describe(): string
            {
                return 'ftp://example.invalid';
            }
        };
    }
}
