<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * The exporters available, resolved by format id. A new format is registered here; no switch inside
 * the service grows.
 */
final class ExporterRegistry
{
    /** @var array<string, Exporter> */
    private array $exporters = [];

    /**
     * @param iterable<Exporter> $exporters
     */
    public function __construct(iterable $exporters = [])
    {
        foreach ($exporters as $exporter) {
            $this->register($exporter);
        }
    }

    public function register(Exporter $exporter): void
    {
        $formatId = $exporter->formatId();

        if ($formatId === '') {
            throw new ConfigurationException('An exporter needs a non-empty format id.');
        }

        if (isset($this->exporters[$formatId])) {
            throw new ConfigurationException('An exporter for this format is already registered.', [
                'format' => $formatId,
            ]);
        }

        $this->exporters[$formatId] = $exporter;
    }

    public function get(string $formatId): Exporter
    {
        if (!isset($this->exporters[$formatId])) {
            throw new ConfigurationException('No exporter is registered for this format.', [
                'format' => $formatId,
                'registered' => implode(', ', array_keys($this->exporters)),
            ]);
        }

        return $this->exporters[$formatId];
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return array_keys($this->exporters);
    }
}
