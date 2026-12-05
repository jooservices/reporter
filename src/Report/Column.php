<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * One declared column of a report: where its value comes from, how it is labelled, what it means and
 * which registered formatter presents it.
 */
final readonly class Column
{
    public function __construct(
        public string $key,
        public string $header,
        public ColumnType $type = ColumnType::Text,
        public ?string $formatterId = null,
    ) {
        if ($key === '') {
            throw new ConfigurationException('A column key cannot be empty.', ['header' => $header]);
        }

        if ($header === '') {
            throw new ConfigurationException('A column header cannot be empty.', ['key' => $key]);
        }

        if ($formatterId === '') {
            throw new ConfigurationException('A column formatter id cannot be empty.', ['key' => $key]);
        }
    }
}
