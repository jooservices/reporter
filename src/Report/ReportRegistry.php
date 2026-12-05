<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * The report definitions an application has registered, resolved by id. Adding a report never
 * touches the export service.
 */
final class ReportRegistry
{
    /** @var array<string, ReportDefinition> */
    private array $definitions = [];

    /**
     * @param iterable<ReportDefinition> $definitions
     */
    public function __construct(iterable $definitions = [])
    {
        foreach ($definitions as $definition) {
            $this->register($definition);
        }
    }

    public function register(ReportDefinition $definition): void
    {
        $id = $definition->id();

        if ($id === '') {
            throw new ConfigurationException('A report definition needs a non-empty id.');
        }

        if (isset($this->definitions[$id])) {
            throw new ConfigurationException('A report with this id is already registered.', ['report' => $id]);
        }

        $this->definitions[$id] = $definition;
    }

    public function get(string $reportId): ReportDefinition
    {
        if (!isset($this->definitions[$reportId])) {
            throw new ConfigurationException('No report is registered under this id.', [
                'report' => $reportId,
                'registered' => implode(', ', array_keys($this->definitions)),
            ]);
        }

        return $this->definitions[$reportId];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->definitions);
    }
}
