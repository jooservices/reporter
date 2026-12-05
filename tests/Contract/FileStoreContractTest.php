<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Contract;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\FileStore;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour every file store must show: a writable stream for sequential formats, publication of
 * a staged artifact for formats that render a whole document, and a discard that removes what an
 * interrupted export left behind.
 */
final class FileStoreContractTest extends TestCase
{
    public function testEveryStoreAcceptsASequentialWrite(): void
    {
        foreach ($this->stores() as $name => $store) {
            $stream = $store->openStream('reports/2026-11.csv');
            fwrite($stream, "Invoice,Net\nINV-1,1250.75\n");

            self::assertSame(
                "Invoice,Net\nINV-1,1250.75\n",
                $store->contents('reports/2026-11.csv'),
                $name . ' must keep what was written into its stream',
            );

            fclose($stream);
        }
    }

    public function testEveryStorePublishesAStagedArtifact(): void
    {
        $staged = tempnam(sys_get_temp_dir(), 'jrpt');
        self::assertIsString($staged);
        file_put_contents($staged, 'staged bytes');

        try {
            foreach ($this->stores() as $name => $store) {
                $result = $store->publish('reports/2026-11.xlsx', $staged);

                self::assertSame(12, $result->bytes, $name . ' must report the published size');
                self::assertNotNull($result->uri, $name . ' must say where the artifact is');
            }
        } finally {
            unlink($staged);
        }
    }

    public function testEveryStoreRefusesToPublishAnArtifactItCannotRead(): void
    {
        foreach ($this->stores() as $name => $store) {
            try {
                $store->publish('reports/missing.xlsx', '/nonexistent/path/report.tmp');
                self::fail($name . ' must not publish an artifact it cannot read');
            } catch (ConfigurationException $failure) {
                self::assertSame('reports/missing.xlsx', $failure->context()['key']);
            }
        }
    }

    public function testEveryStoreDiscardsWhatAnInterruptedExportLeft(): void
    {
        foreach ($this->stores() as $name => $store) {
            $store->discard('reports/partial.csv');

            self::assertSame(['reports/partial.csv'], $store->discarded, $name . ' must record the discard');
        }
    }

    public function testAnUnopenedKeyHasNoContents(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Nothing was ever opened under this key.');

        (new InMemoryFileStore())->contents('reports/never.csv');
    }

    /**
     * @return array<string, InMemoryFileStore&FileStore>
     */
    private function stores(): array
    {
        return ['InMemoryFileStore' => new InMemoryFileStore()];
    }
}
