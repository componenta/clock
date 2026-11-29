<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Internal\MonotonicInterval;
use Componenta\Clock\Internal\NanosecondArithmetic;
use InvalidArgumentException;

/** A non-resettable monotonic time budget starting at creation. */
final class Deadline
{
    private int|float $lastRemaining;

    private function __construct(
        private readonly int|float $durationNanoseconds,
        private readonly MonotonicInterval $interval,
    ) {
        $this->lastRemaining = $durationNanoseconds;
    }

    /**
     * Capture the starting reading after validating the duration.
     * A zero duration is already expired. Integer budgets are exact with
     * integer ticks; float values retain the native precision limits.
     *
     * @throws InvalidArgumentException For a negative or non-finite duration.
     * @throws \RuntimeException If the clock cannot produce a valid reading.
     */
    public static function after(
        int|float $durationNanoseconds,
        MonotonicClockInterface $clock = new MonotonicClock(),
    ): self {
        if ($durationNanoseconds < 0 || !is_finite($durationNanoseconds)) {
            throw new InvalidArgumentException('Deadline duration must be finite and non-negative.');
        }

        return new self($durationNanoseconds, new MonotonicInterval($clock));
    }

    /**
     * Remaining nanoseconds, never negative or increasing. Exactly zero at
     * or after expiry. A rounded floating remainder is conservatively bounded
     * by the previous reported value; integer-only arithmetic remains exact.
     *
     * @throws \RuntimeException If the source produces an invalid reading.
     * @throws \LogicException If another read is already in progress.
     */
    public function remainingNanoseconds(): int|float
    {
        $remaining = $this->interval->remainingNanoseconds($this->durationNanoseconds);
        if ($remaining == 0) {
            return $this->lastRemaining = 0;
        }

        if (NanosecondArithmetic::compare($remaining, $this->lastRemaining) > 0) {
            return $this->lastRemaining;
        }

        return $this->lastRemaining = is_float($this->durationNanoseconds) ? (float) $remaining : $remaining;
    }

    /** Clone the sampling state, retaining the live source and current budget. */
    public function __clone()
    {
        $this->interval = clone $this->interval;
    }

    /** Read the same budget; true at the inclusive expiration boundary. */
    public function isExpired(): bool
    {
        return $this->remainingNanoseconds() <= 0;
    }
}
