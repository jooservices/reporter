<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Control;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * What an export may consume before it is stopped. Every limit is optional; a limit that is set must
 * be positive, because a limit of zero would refuse every export and is always a mistake.
 */
final readonly class Limits
{
    public function __construct(
        public ?int $maxRows = null,
        public ?int $maxBytes = null,
        public ?float $maxSeconds = null,
    ) {
        $this->refuseNonPositive('maxRows', $maxRows);
        $this->refuseNonPositive('maxBytes', $maxBytes);
        $this->refuseNonPositive('maxSeconds', $maxSeconds);
    }

    private function refuseNonPositive(string $name, int|float|null $value): void
    {
        if ($value === null) {
            return;
        }

        if ($value > 0) {
            return;
        }

        throw new ConfigurationException('A limit that is set must be positive.', [
            'limit' => $name,
            'given' => $value,
        ]);
    }
}
