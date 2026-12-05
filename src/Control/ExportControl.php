<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Control;

use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\Diagnostics\NullObserver;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\ExportCancelledException;
use JOOservices\Reporter\Exception\LimitExceededException;

/**
 * How far an export may go and how it learns it should stop. The checks run every `checkEvery` rows
 * so that watching costs nothing noticeable on a long export.
 */
final class ExportControl
{
    private float $startedAt;

    private ExportObserver $observer;

    private string $reportId = '';

    public function __construct(
        public readonly Limits $limits = new Limits(),
        public readonly Cancellation $cancellation = new NeverCancelled(),
        public readonly int $checkEvery = 500,
    ) {
        if ($checkEvery < 1) {
            throw new ConfigurationException('An export is checked at least every row.', [
                'checkEvery' => $checkEvery,
            ]);
        }

        $this->startedAt = hrtime(true) / 1e9;
        $this->observer = new NullObserver();
    }

    /**
     * The service tells the control who is watching, so progress is reported from the one place that
     * already counts rows and bytes.
     */
    public function watch(ExportObserver $observer, string $reportId): void
    {
        $this->observer = $observer;
        $this->reportId = $reportId;
    }

    /**
     * Stops the export when a limit is reached or the caller cancelled it. Called once per row; the
     * real checks run on every `checkEvery`-th row.
     */
    public function guard(int $rowsRead, int $bytesWritten): void
    {
        if ($rowsRead % $this->checkEvery !== 0) {
            return;
        }

        $this->observer->exportProgress($this->reportId, $rowsRead, $bytesWritten);

        if ($this->cancellation->isCancelled()) {
            throw new ExportCancelledException('The caller cancelled this export.', [
                'rows' => $rowsRead,
                'bytes' => $bytesWritten,
            ]);
        }

        $this->refuse('maxRows', $this->limits->maxRows, $rowsRead, $rowsRead, $bytesWritten);
        $this->refuse('maxBytes', $this->limits->maxBytes, $bytesWritten, $rowsRead, $bytesWritten);
        $this->refuse('maxSeconds', $this->limits->maxSeconds, $this->elapsed(), $rowsRead, $bytesWritten);
    }

    public function elapsed(): float
    {
        return (hrtime(true) / 1e9) - $this->startedAt;
    }

    private function refuse(
        string $name,
        int|float|null $limit,
        int|float $reached,
        int $rowsRead,
        int $bytesWritten,
    ): void {
        if ($limit === null) {
            return;
        }

        if ($reached <= $limit) {
            return;
        }

        throw new LimitExceededException('This export reached the limit it was given.', [
            'limit' => $name,
            'allowed' => $limit,
            'reached' => $reached,
            'rows' => $rowsRead,
            'bytes' => $bytesWritten,
        ]);
    }
}
