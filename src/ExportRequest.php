<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Report\ReportInput;

/**
 * One asked-for export. Options carry scalars only, so the same request can be stored and replayed
 * by a queue without a closure or a cursor travelling with it.
 */
final readonly class ExportRequest
{
    /** @var array<string, scalar|null> */
    public array $options;

    /**
     * @param array<string, mixed> $options accepted as mixed because a request may arrive from a
     *                                      queue payload or an HTTP request that no static analysis saw
     */
    public function __construct(
        public string $reportId,
        public ReportInput $input,
        public string $formatId,
        public ?string $templateId = null,
        public ?string $engineId = null,
        array $options = [],
    ) {
        if ($reportId === '') {
            throw new ConfigurationException('An export request needs a report id.');
        }

        if ($formatId === '') {
            throw new ConfigurationException('An export request needs a format id.', ['report' => $reportId]);
        }

        $validated = [];

        foreach ($options as $name => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new ConfigurationException('Export options accept scalars only.', [
                    'report' => $reportId,
                    'option' => $name,
                    'given' => get_debug_type($value),
                ]);
            }

            $validated[$name] = $value;
        }

        $this->options = $validated;
    }

    /**
     * The request as a value a queue can carry: ids, the parameters the report needs, and nothing
     * that cannot survive being written down. Rows and objects are deliberately not here - a
     * payload that carried a million rows would be a worse queue message than the query that
     * produced them, and an object cannot be trusted to come back the same.
     *
     * @return array{report: string, format: string, template: ?string, engine: ?string,
     *     parameters: array<string, scalar|null>, options: array<string, scalar|null>}
     */
    public function toArray(): array
    {
        if (!$this->input->isParametersOnly()) {
            throw new ConfigurationException(
                'Only a request whose input is its parameters can be written down.',
                ['report' => $this->reportId, 'carries' => $this->input->hasRows() ? 'rows' : 'an object'],
            );
        }

        return [
            'report' => $this->reportId,
            'format' => $this->formatId,
            'template' => $this->templateId,
            'engine' => $this->engineId,
            'parameters' => $this->input->parameters,
            'options' => $this->options,
        ];
    }

    /**
     * The request a queue carried, read back. Every field is checked here rather than trusted,
     * because what comes out of a queue was written by a process nobody can see any more.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            self::text($payload, 'report'),
            ReportInput::ofParameters(self::scalars($payload, 'parameters')),
            self::text($payload, 'format'),
            self::optionalText($payload, 'template'),
            self::optionalText($payload, 'engine'),
            self::scalars($payload, 'options'),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function text(array $payload, string $field): string
    {
        $value = $payload[$field] ?? null;

        return is_string($value) ? $value : throw new ConfigurationException(
            'This export request payload is missing a field it cannot do without.',
            ['field' => $field, 'given' => get_debug_type($value)],
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function optionalText(array $payload, string $field): ?string
    {
        $value = $payload[$field] ?? null;

        if ($value === null || is_string($value)) {
            return $value;
        }

        throw new ConfigurationException('This export request payload carries a field of the wrong type.', [
            'field' => $field,
            'given' => get_debug_type($value),
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, scalar|null>
     */
    private static function scalars(array $payload, string $field): array
    {
        $value = $payload[$field] ?? [];

        if (!is_array($value)) {
            throw new ConfigurationException('This export request payload carries a field of the wrong type.', [
                'field' => $field,
                'given' => get_debug_type($value),
            ]);
        }

        $scalars = [];

        foreach ($value as $name => $item) {
            // A parameter is named, so a payload whose keys are numbers is malformed rather than
            // something to be renamed on its behalf.
            if (!is_string($name)) {
                throw new ConfigurationException('An export request names every entry it carries.', [
                    'field' => $field,
                    'entry' => $name,
                ]);
            }

            if ($item !== null && !is_scalar($item)) {
                throw new ConfigurationException('An export request carries scalars only.', [
                    'field' => $field,
                    'entry' => $name,
                    'given' => get_debug_type($item),
                ]);
            }

            $scalars[$name] = $item;
        }

        return $scalars;
    }
}
