<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

use Componenta\Clock\MonotonicClockInterface;
use LogicException;
use RuntimeException;

/** @internal Shared validated sampling state for an elapsed interval. */
final class MonotonicInterval
{
    private readonly int|float $startedAt;
    private int|float $lastReading;
    private int|float|null $markedAt = null;
    private bool $reading = false;

    public function __construct(private readonly MonotonicClockInterface $clock)
    {
        $this->startedAt = $this->sample();
    }

    public function elapsedNanoseconds(): int|float
    {
        return NanosecondArithmetic::subtract($this->sample(), $this->startedAt);
    }

    public function remainingNanoseconds(int|float $duration): int|float
    {
        return NanosecondArithmetic::remaining($this->startedAt, $this->sample(), $duration);
    }

    /** Mark only the last committed sample; do not read the source. */
    public function markLastSample(): void
    {
        if ($this->reading) {
            throw new LogicException('A monotonic reading is already in progress.');
        }

        $this->markedAt = $this->lastReading;
    }

    /** The marked duration at the last committed sample, without a new read. */
    public function elapsedSinceMarkNanoseconds(): int|float
    {
        if ($this->reading) {
            throw new LogicException('A monotonic reading is already in progress.');
        }

        return NanosecondArithmetic::subtract($this->lastReading, $this->markedAt ?? $this->startedAt);
    }

    public function __clone()
    {
        if ($this->reading) {
            throw new LogicException('Cannot clone an interval during a reading.');
        }
    }

    /** Read, validate and commit one sample under the same reentrancy guard. */
    private function sample(): int|float
    {
        if ($this->reading) {
            throw new LogicException('A monotonic reading is already in progress.');
        }

        $this->reading = true;
        try {
            $reading = $this->clock->nowNanoseconds();
            if ($reading < 0 || (is_float($reading) && !is_finite($reading))) {
                throw new RuntimeException('Invalid monotonic clock reading.');
            }

            if (isset($this->lastReading) && NanosecondArithmetic::compare($reading, $this->lastReading) < 0) {
                throw new RuntimeException('The monotonic clock moved backwards.');
            }

            return $this->lastReading = $reading;
        } finally {
            $this->reading = false;
        }
    }
}
