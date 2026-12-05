<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Tests\Support\FakeExporter;
use PHPUnit\Framework\TestCase;

final class ExporterRegistryTest extends TestCase
{
    public function testResolvesEveryRegisteredFormat(): void
    {
        $registry = new ExporterRegistry([new FakeExporter(Format::CSV), new FakeExporter(Format::JSONL)]);

        self::assertSame(['csv', 'jsonl'], $registry->formats());
        self::assertSame(Format::CSV, $registry->get(Format::CSV)->formatId());
    }

    public function testRefusesAnEmptyFormatId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('An exporter needs a non-empty format id.');

        (new ExporterRegistry())->register(new FakeExporter(''));
    }

    public function testRefusesTwoExportersForTheSameFormat(): void
    {
        $registry = new ExporterRegistry([new FakeExporter(Format::CSV)]);

        try {
            $registry->register(new FakeExporter(Format::CSV));
            self::fail('two exporters cannot claim one format');
        } catch (ConfigurationException $failure) {
            self::assertSame('An exporter for this format is already registered.', $failure->getMessage());
            self::assertSame(['format' => 'csv'], $failure->context());
        }
    }

    public function testAnUnknownFormatNamesWhatIsRegistered(): void
    {
        $registry = new ExporterRegistry([new FakeExporter(Format::CSV)]);

        try {
            $registry->get(Format::PDF);
            self::fail('an unregistered format must not resolve');
        } catch (ConfigurationException $failure) {
            self::assertSame(['format' => 'pdf', 'registered' => 'csv'], $failure->context());
        }
    }
}
