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
}
