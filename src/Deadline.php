<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Internal\NanosecondArithmetic;
use InvalidArgumentException;

/** A non-resettable monotonic time budget starting at creation. */
final readonly class Deadline
{
    private function __construct(private int|float $durationNanoseconds, private Stopwatch $stopwatch)
    {
    }

    /**
     * Capture the starting reading after validating the duration.
     * A zero duration is already expired. Integer budgets are exact;
     * float budgets allow large durations on 32-bit platforms, with native precision.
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

        return new self($durationNanoseconds, new Stopwatch($clock));
    }

    /**
     * Remaining nanoseconds, never negative. Exactly zero at or after expiry.
     * Uses differences rather than adding the duration to an absolute reading,
     * so an integer clock near PHP_INT_MAX does not overflow at construction.
     *
     * @throws \RuntimeException If the source produces an invalid reading.
     */
    public function remainingNanoseconds(): int|float
    {
        $elapsed = $this->stopwatch->elapsedNanoseconds();

        if (NanosecondArithmetic::compare($elapsed, $this->durationNanoseconds) >= 0) {
            return 0;
        }

        $remaining = NanosecondArithmetic::subtract($this->durationNanoseconds, $elapsed);
        return is_float($this->durationNanoseconds) ? (float) $remaining : $remaining;
    }

    /** Read the same budget; true at the inclusive expiration boundary. */
    public function isExpired(): bool
    {
        return $this->remainingNanoseconds() <= 0;
    }
}
