<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use DateTimeZone;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Exception\MappingException;

/**
 * One validated, immutable export: its columns, its metadata, the timezone every moment is rendered
 * in, and the factory that opens its rows. Nothing here changes while the export runs.
 */
final readonly class ReportPlan
{
    /** @var non-empty-list<Column> */
    public array $columns;

    /**
     * @param list<Column> $columns
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        public string $reportId,
        array $columns,
        public RowSourceFactory $rowSource,
        private ?DateTimeZone $timezone = null,
        public array $metadata = [],
    ) {
        if ($reportId === '') {
            throw new ConfigurationException('A plan needs the id of the report it belongs to.');
        }

        if ($columns === []) {
            throw new ConfigurationException('A plan needs at least one column.', ['report' => $reportId]);
        }

        $keys = array_map(static fn (Column $column): string => $column->key, $columns);
        $duplicates = array_keys(array_filter(array_count_values($keys), static fn (int $n): bool => $n > 1));

        if ($duplicates !== []) {
            throw new ConfigurationException('Column keys must be unique within a report.', [
                'report' => $reportId,
                'keys' => implode(', ', $duplicates),
            ]);
        }

        $this->columns = $columns;
    }

    /**
     * The same plan with the template and engine the request asked for recorded in its metadata, so
     * an exporter that needs them reads them from the plan and never from the request.
     */
    /**
     * The timezone every moment in this report is rendered in. A report that names one keeps it; a
     * report that does not is placed in the application's timezone by the planner, so an
     * application states it once instead of in every report.
     */
    public function timezone(): DateTimeZone
    {
        return $this->timezone ?? throw new ConfigurationException(
            'This plan has not been placed in a timezone.',
            ['report' => $this->reportId],
        );
    }

    /**
     * The same plan in the given timezone, unless the report already named one.
     */
    public function inTimezone(DateTimeZone $timezone): self
    {
        if ($this->timezone instanceof DateTimeZone) {
            return $this;
        }

        return new self($this->reportId, $this->columns, $this->rowSource, $timezone, $this->metadata);
    }

    public function selecting(?string $templateId, ?string $engineId): self
    {
        $metadata = $this->metadata;

        if ($templateId !== null) {
            $metadata['template'] = $templateId;
        }

        if ($engineId !== null) {
            $metadata['engine'] = $engineId;
        }

        if ($metadata === $this->metadata) {
            return $this;
        }

        return new self($this->reportId, $this->columns, $this->rowSource, $this->timezone, $metadata);
    }

    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return array_map(static fn (Column $column): string => $column->header, $this->columns);
    }

    /**
     * Turns one raw row into the values an exporter writes: normalized by column type, then passed
     * through the formatter the column named. Every exporter uses this one path, so two formats of
     * the same report cannot disagree.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string|int|bool|null>
     */
    public function presentRow(array $row, FormatterRegistry $formatters): array
    {
        $presented = [];

        foreach ($this->normalizeRow($row) as $index => $value) {
            $formatterId = $this->columns[$index]->formatterId;

            if ($formatterId === null) {
                $presented[] = $value;

                continue;
            }

            $presented[] = $formatters->get($formatterId)->format($value);
        }

        return $presented;
    }

    /**
     * Turns one raw row into the values of this plan's columns, in column order.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string|int|bool|null>
     */
    public function normalizeRow(array $row): array
    {
        $values = [];

        foreach ($this->columns as $column) {
            if (!array_key_exists($column->key, $row)) {
                throw new MappingException('A row is missing a declared column.', [
                    'report' => $this->reportId,
                    'key' => $column->key,
                ]);
            }

            $values[] = $column->type->normalize($row[$column->key], $column->key, $this->timezone());
        }

        return $values;
    }
}
