<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use JOOservices\Reporter\Exception\MappingException;

/**
 * The data a caller hands to a report: rows it already has, one object (a DTO) the report knows how
 * to read, or neither - only the parameters a report needs in order to fetch its own rows. Asking
 * for a shape that was not supplied is a mapping failure, not a silent empty report.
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

    /**
     * Only the parameters: the report opens its own source - a cursor, a query, an API - from them.
     * This is the input a queued export carries, because it holds no rows and no object and so
     * survives being written down and read back.
     *
     * @param array<string, scalar|null> $parameters
     */
    public static function ofParameters(array $parameters = []): self
    {
        return new self(null, null, $parameters);
    }

    /**
     * Whether this input carries nothing but its parameters.
     */
    public function isParametersOnly(): bool
    {
        return $this->rows === null && $this->object === null;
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
                'This report input carries no rows.',
                ['carries' => $this->describe()],
            );
        }

        return $this->rows;
    }

    public function object(): object
    {
        if ($this->object === null) {
            throw new MappingException('This report input carries no object.', [
                'carries' => $this->describe(),
            ]);
        }

        return $this->object;
    }

    /**
     * What this input does carry, for the failure of asking it for what it does not.
     */
    private function describe(): string
    {
        return match (true) {
            $this->rows !== null => count($this->rows) . ' rows',
            $this->object !== null => get_debug_type($this->object),
            default => 'parameters only',
        };
    }
}
