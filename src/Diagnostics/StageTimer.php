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

        $this->started[$stage] = hrtime(true) / 1_000_000_000;
    }

    public function stop(string $stage): void
    {
        if (!isset($this->started[$stage])) {
            throw new ConfigurationException('This stage was never started.', ['stage' => $stage]);
        }

        $this->durations[$stage] = (hrtime(true) / 1_000_000_000) - $this->started[$stage];
        unset($this->started[$stage]);
    }

    /**
     * @return array<string, float>
     */
    public function durations(): array
    {
        return $this->durations;
    }
}
