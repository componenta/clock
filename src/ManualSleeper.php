<?php

declare(strict_types=1);

namespace Componenta\Clock;

use InvalidArgumentException;
use OverflowException;

/** Test sleeper advancing an explicitly shared manual clock without blocking. */
final readonly class ManualSleeper implements SleeperInterface
{
    public function __construct(private ManualMonotonicClock $clock)
    {
    }

    /**
     * Advance by exactly the requested duration; no actual wait.
     * @throws OverflowException If the nanosecond duration or reading would overflow.
     */
    public function sleepMicroseconds(int $microseconds): void
    {
        if ($microseconds < 0) {
            throw new InvalidArgumentException('Sleep duration must be non-negative.');
        }

        if ($microseconds > intdiv(PHP_INT_MAX, 1_000)) {
            throw new OverflowException('Sleep duration exceeds the integer nanosecond range.');
        }

        $this->clock->advance($microseconds * 1_000);
    }
}
