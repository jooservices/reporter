<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

use DateTimeImmutable;

/**
 * What one export cost. `engineIsRemote` says whether the PHP memory figure describes the renderer:
 * for a remote engine it does not.
 */
final readonly class ExportDiagnostics
{
    /**
     * @param array<string, float> $stages
     */
    public function __construct(
        public array $stages,
        public int $peakMemoryBytes,
        public string $formatId,
        public ?string $engineId,
        public bool $engineIsRemote,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $finishedAt,
        public int $sanitizedCells = 0,
    ) {
    }

    public function totalSeconds(): float
    {
        return array_sum($this->stages);
    }
}
