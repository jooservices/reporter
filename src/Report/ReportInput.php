<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use JOOservices\Reporter\Exception\MappingException;

/**
 * The data a caller hands to a report: either rows it already has, or one object (a DTO) the report
 * knows how to read. Asking for the shape that was not supplied is a mapping failure, not a silent
 * empty report.
 */
final readonly class ReportInput
{
    /**
     * @param list<array<string, mixed>>|null $rows
     * @param array<string, scalar|null> $parameters
     */
    private function __construct(
        private ?array $rows,
        private ?object $object,
        public array $parameters,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, scalar|null> $parameters
     */
    public static function ofRows(array $rows, array $parameters = []): self
    {
        return new self($rows, null, $parameters);
    }

    /**
     * @param array<string, scalar|null> $parameters
     */
    public static function ofObject(object $object, array $parameters = []): self
    {
        return new self(null, $object, $parameters);
    }

    public function hasRows(): bool
    {
        return $this->rows !== null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        if ($this->rows === null) {
            throw new MappingException(
                'This report input carries an object, not rows.',
                ['given' => get_debug_type($this->object)],
            );
        }

        return $this->rows;
    }

    public function object(): object
    {
        if ($this->object === null) {
            throw new MappingException('This report input carries rows, not an object.', [
                'rows' => count($this->rows ?? []),
            ]);
        }

        return $this->object;
    }
}
