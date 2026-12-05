<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Files;

use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\LocalFileStore;
use PHPUnit\Framework\TestCase;

final class LocalFileStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-' . bin2hex(random_bytes(6));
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

    public function testPublishesOnlyWhenTheWriteIsComplete(): void
    {
        $store = new LocalFileStore();
        $path = $this->directory . '/report.csv';

        $stream = $store->openStream($path);
        fwrite($stream, "a,b\r\n1,2\r\n");

        self::assertFileDoesNotExist($path, 'the destination stays untouched while the export runs');
        self::assertCount(1, glob($this->directory . '/*.part') ?: []);

        fclose($stream);
        $result = $store->commit($path, 10, 'text/csv');

        self::assertSame($path, $result->uri);
        self::assertSame(10, $result->bytes);
        self::assertSame('text/csv', $result->contentType);
        self::assertSame(hash('sha256', "a,b\r\n1,2\r\n"), $result->checksum);
        self::assertSame("a,b\r\n1,2\r\n", file_get_contents($path));
        self::assertSame([], glob($this->directory . '/*.part') ?: []);
    }

    public function testDiscardRemovesTheStagedFileAndPublishesNothing(): void
    {
        $store = new LocalFileStore();
        $path = $this->directory . '/discarded.csv';

        $stream = $store->openStream($path);
        fwrite($stream, 'partial');
        fclose($stream);

        $store->discard($path);

        self::assertFileDoesNotExist($path);
        self::assertSame([], glob($this->directory . '/*.part') ?: []);
    }

    public function testDiscardIsSafeWhenNothingWasStagedOrTheStagedFileIsAlreadyGone(): void
    {
        $store = new LocalFileStore();
        $path = $this->directory . '/never.csv';

        $store->discard($path);

        $stream = $store->openStream($path);
        fclose($stream);
        $staged = glob($this->directory . '/*.part') ?: [];
        self::assertCount(1, $staged);
        unlink($staged[0]);

        $store->discard($path);

        self::assertFileDoesNotExist($path);
    }

    public function testPublishesAStagedArtifactAnotherStepRendered(): void
    {
        $store = new LocalFileStore();
        $staged = $this->directory . '/staged.tmp';
        $path = $this->directory . '/document.pdf';
        file_put_contents($staged, 'rendered bytes');

        $result = $store->publish($path, $staged);

        self::assertSame($path, $result->uri);
        self::assertSame(14, $result->bytes);
        self::assertSame('application/octet-stream', $result->contentType);
        self::assertFileExists($path);
        self::assertFileDoesNotExist($staged);
    }

    public function testRefusesADestinationDirectoryThatDoesNotExist(): void
    {
        try {
            (new LocalFileStore())->openStream($this->directory . '/missing/report.csv');
            self::fail('a missing directory must not look like a writable destination');
        } catch (StoreException $failure) {
            self::assertSame($this->directory . '/missing', $failure->context()['directory']);
        }
    }

    public function testRefusesToCommitAKeyItNeverStaged(): void
    {
        $this->expectException(StoreException::class);
        $this->expectExceptionMessage('Nothing was staged under this key.');

        (new LocalFileStore())->commit($this->directory . '/report.csv', 0, 'text/csv');
    }

    public function testRefusesToPublishAStagedArtifactThatDoesNotExist(): void
    {
        $this->expectException(StoreException::class);
        $this->expectExceptionMessage('The staged artifact does not exist.');

        (new LocalFileStore())->publish($this->directory . '/report.pdf', $this->directory . '/gone.tmp');
    }

    public function testRefusesToPublishWhenTheDestinationCannotBeWritten(): void
    {
        $store = new LocalFileStore();
        $path = $this->directory . '/locked/report.csv';
        $staged = $this->directory . '/staged.tmp';
        file_put_contents($staged, 'bytes');

        try {
            $store->publish($path, $staged);
            self::fail('a destination inside a missing directory cannot be published');
        } catch (StoreException $failure) {
            self::assertSame('The artifact could not be published.', $failure->getMessage());
            self::assertSame($path, $failure->context()['key']);
            self::assertSame($staged, $failure->context()['staged']);
            self::assertStringContainsString('No such file or directory', (string) $failure->context()['reason']);
            self::assertFileExists($staged, 'the staged artifact is still there to retry or discard');
        }
    }

    public function testReportsAnUnwritableDirectoryInsteadOfAWarning(): void
    {
        if (posix_getuid() === 0) {
            self::markTestSkipped('root can write into a read-only directory');
        }

        $locked = $this->directory . '/read-only';
        mkdir($locked, 0o555);

        try {
            (new LocalFileStore())->openStream($locked . '/report.csv');
            self::fail('a read-only directory is not a writable destination');
        } catch (StoreException $failure) {
            self::assertSame('The destination could not be opened for writing.', $failure->getMessage());
            self::assertSame($locked . '/report.csv', $failure->context()['key']);
            self::assertStringContainsString('Permission denied', (string) $failure->context()['reason']);
        } finally {
            rmdir($locked);
        }
    }

    public function testReportsAnUnreadableStagedArtifactInsteadOfPublishingIt(): void
    {
        if (posix_getuid() === 0) {
            self::markTestSkipped('root can read a file with no permissions');
        }

        $staged = $this->directory . '/unreadable.tmp';
        file_put_contents($staged, 'bytes');
        chmod($staged, 0o000);

        try {
            (new LocalFileStore())->publish($this->directory . '/report.pdf', $staged);
            self::fail('an artifact that cannot be read must not be published');
        } catch (StoreException $failure) {
            self::assertSame('The artifact could not be read.', $failure->getMessage());
            self::assertStringContainsString('Permission denied', (string) $failure->context()['reason']);
        } finally {
            chmod($staged, 0o600);
        }
    }
}
