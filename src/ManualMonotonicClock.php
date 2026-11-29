<?php

declare(strict_types=1);

namespace Componenta\Clock;

use InvalidArgumentException;
use LogicException;
use OverflowException;

/** Explicitly advanced, deterministic monotonic clock for tests and simulations. */
final class ManualMonotonicClock implements MonotonicClockInterface
{
    private int $nanoseconds;

    public function __construct(int $nanoseconds = 0)
    {
        if (isset($this->nanoseconds)) {
            throw new LogicException('The monotonic clock is already initialized.');
        }

        if ($nanoseconds < 0) {
            throw new InvalidArgumentException('A monotonic reading must be non-negative.');
        }
        $this->nanoseconds = $nanoseconds;
    }

    public function nowNanoseconds(): int
    {
        return $this->nanoseconds;
    }

    /**
     * Advance by a non-negative duration. Failure leaves the reading unchanged.
     *
     * @throws InvalidArgumentException If the duration is negative.
     * @throws OverflowException If the new reading is outside the integer range.
     */
    public function advance(int $nanoseconds): void
    {
        if ($nanoseconds < 0) {
            throw new InvalidArgumentException('A monotonic duration must be non-negative.');
        }

        if ($nanoseconds > PHP_INT_MAX - $this->nanoseconds) {
            throw new OverflowException('Monotonic reading exceeds the integer range.');
        }

        $this->nanoseconds += $nanoseconds;
    }
}
