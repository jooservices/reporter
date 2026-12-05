<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * Measures each stage of an export on a monotonic clock.
 */
final class StageTimer
{
    /** @var array<string, float> */
    private array $started = [];

    /** @var array<string, float> */
    private array $durations = [];

    public function start(string $stage): void
    {
        if ($stage === '') {
            throw new ConfigurationException('A stage needs a name.');
        }

        $this->started[$stage] = self::seconds();
    }

    public function stop(string $stage): void
    {
        if (!isset($this->started[$stage])) {
            throw new ConfigurationException('This stage was never started.', ['stage' => $stage]);
        }

        $this->durations[$stage] = self::seconds() - $this->started[$stage];
        unset($this->started[$stage]);
    }

    /**
     * The monotonic clock in seconds. Nanoseconds are divided by a float so the conversion is not a
     * magic integer sitting in two places.
     */
    private static function seconds(): float
    {
        return hrtime(true) / 1e9;
    }

    /**
     * @return array<string, float>
     */
    public function durations(): array
    {
        return $this->durations;
    }
}
