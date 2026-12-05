<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Target;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\FileStore;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use PHPUnit\Framework\TestCase;

final class TargetTest extends TestCase
{
    public function testAFileTargetIsSeekableAndDescribesItsPath(): void
    {
        $target = new FileTarget('/tmp/report.csv');

        self::assertTrue($target->isSeekable());
        self::assertSame('file:/tmp/report.csv', $target->describe());
        self::assertSame('/tmp/report.csv', $target->path);
    }

    public function testAFileTargetNeedsAPath(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A file target needs a path.');

        new FileTarget('');
    }

    public function testAStreamTargetReportsWhetherItCanSeek(): void
    {
        $memory = fopen('php://memory', 'wb');
        self::assertIsResource($memory);
        $seekable = new StreamTarget($memory);

        self::assertTrue($seekable->isSeekable());
        self::assertSame('stream', $seekable->describe());
        self::assertSame($memory, $seekable->stream());
        fclose($memory);

        $pipe = popen('cat > /dev/null', 'w');
        self::assertIsResource($pipe);

        self::assertFalse((new StreamTarget($pipe))->isSeekable());
        pclose($pipe);
    }

    public function testAStreamTargetNeedsAnOpenResource(): void
    {
        try {
            new StreamTarget('php://memory');
            self::fail('a string is not a stream');
        } catch (ConfigurationException $failure) {
            self::assertSame(['given' => 'string'], $failure->context());
        }
    }

    public function testAStoreTargetCarriesItsStoreAndKey(): void
    {
        $store = $this->emptyStore();
        $target = new StoreTarget($store, 'reports/2026-11.csv');

        self::assertTrue($target->isSeekable());
        self::assertSame('store:reports/2026-11.csv', $target->describe());
        self::assertSame($store, $target->store);
        self::assertSame('reports/2026-11.csv', $target->key);
    }

    public function testAStoreTargetNeedsAKey(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A store target needs a key.');

        new StoreTarget($this->emptyStore(), '');
    }

    private function emptyStore(): FileStore
    {
        return new InMemoryFileStore();
    }
}
