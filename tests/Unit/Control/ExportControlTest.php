<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Control;

use JOOservices\Reporter\Control\Cancellation;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\ExportCancelledException;
use JOOservices\Reporter\Exception\LimitExceededException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExportControlTest extends TestCase
{
    public function testTheDefaultsAreNoLimitsNoCancellationAndACheckEveryFiveHundredRows(): void
    {
        $control = new ExportControl();

        self::assertSame(500, $control->checkEvery);
        self::assertNull($control->limits->maxRows);
        self::assertNull($control->limits->maxBytes);
        self::assertNull($control->limits->maxSeconds);
        self::assertInstanceOf(NeverCancelled::class, $control->cancellation);
    }

    public function testAnUnlimitedExportIsNeverStopped(): void
    {
        $control = new ExportControl();

        $control->guard(500, 1_000_000);
        $control->guard(1_000_000, 10_000_000_000);

        self::assertFalse($control->cancellation->isCancelled());
        self::assertNull($control->limits->maxRows);
        self::assertGreaterThanOrEqual(0.0, $control->elapsed());
    }

    public function testReportsElapsedTimeInSeconds(): void
    {
        $control = new ExportControl();
        usleep(20_000);
        $elapsed = $control->elapsed();

        self::assertGreaterThan(0.015, $elapsed, 'twenty milliseconds must be visible');
        self::assertLessThan(5.0, $elapsed, 'the clock must report seconds, not another unit');
    }

    public function testChecksOnlyEveryNthRowSoWatchingCostsNothing(): void
    {
        $counting = new class implements Cancellation {
            public int $asked = 0;

            public function isCancelled(): bool
            {
                ++$this->asked;

                return false;
            }
        };

        $control = new ExportControl(new Limits(), $counting, 100);

        for ($row = 1; $row <= 1000; ++$row) {
            $control->guard($row, $row * 10);
        }

        self::assertSame(10, $counting->asked);
    }

    public function testStopsAnExportTheCallerCancelled(): void
    {
        $control = new ExportControl(new Limits(), new class implements Cancellation {
            public function isCancelled(): bool
            {
                return true;
            }
        }, 1);

        try {
            $control->guard(7, 140);
            self::fail('a cancelled export must not continue');
        } catch (ExportCancelledException $failure) {
            self::assertSame(['rows' => 7, 'bytes' => 140], $failure->context());
        }
    }

    public function testStopsAnExportThatPassesItsRowLimit(): void
    {
        $control = new ExportControl(new Limits(maxRows: 5), new NeverCancelled(), 1);

        $control->guard(5, 100);

        try {
            $control->guard(6, 120);
            self::fail('an export past its row limit must not continue');
        } catch (LimitExceededException $failure) {
            self::assertSame(
                ['limit' => 'maxRows', 'allowed' => 5, 'reached' => 6, 'rows' => 6, 'bytes' => 120],
                $failure->context(),
            );
        }
    }

    public function testStopsAnExportThatPassesItsByteLimit(): void
    {
        $control = new ExportControl(new Limits(maxBytes: 1000), new NeverCancelled(), 1);

        $control->guard(1, 1000);

        try {
            $control->guard(2, 1001);
            self::fail('an export past its byte limit must not continue');
        } catch (LimitExceededException $failure) {
            self::assertSame('maxBytes', $failure->context()['limit']);
            self::assertSame(1001, $failure->context()['reached']);
        }
    }

    public function testStopsAnExportThatPassesItsTimeLimit(): void
    {
        $control = new ExportControl(new Limits(maxSeconds: 0.01), new NeverCancelled(), 1);
        usleep(30_000);

        try {
            $control->guard(1, 10);
            self::fail('an export past its time limit must not continue');
        } catch (LimitExceededException $failure) {
            self::assertSame('maxSeconds', $failure->context()['limit']);
            self::assertSame(0.01, $failure->context()['allowed']);
        }
    }

    public function testRefusesACheckIntervalBelowOneRow(): void
    {
        try {
            new ExportControl(new Limits(), new NeverCancelled(), 0);
            self::fail('an export must be checked at least once per row');
        } catch (ConfigurationException $failure) {
            self::assertSame(['checkEvery' => 0], $failure->context());
        }
    }

    #[DataProvider('nonPositiveLimits')]
    public function testRefusesALimitThatCanNeverBeMet(string $name, int|float $value): void
    {
        try {
            match ($name) {
                'maxRows' => new Limits(maxRows: (int) $value),
                'maxBytes' => new Limits(maxBytes: (int) $value),
                default => new Limits(maxSeconds: (float) $value),
            };
            self::fail('a limit of zero or less refuses every export');
        } catch (ConfigurationException $failure) {
            self::assertSame($name, $failure->context()['limit']);
        }
    }

    /**
     * @return iterable<string, array{string, int|float}>
     */
    public static function nonPositiveLimits(): iterable
    {
        yield 'no rows' => ['maxRows', 0];
        yield 'negative rows' => ['maxRows', -1];
        yield 'no bytes' => ['maxBytes', 0];
        yield 'no seconds' => ['maxSeconds', 0.0];
    }
}
