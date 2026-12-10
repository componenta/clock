<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

use Componenta\Clock\MonotonicClockInterface;
use LogicException;
use Componenta\Clock\MonotonicReading;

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
            return $this->lastReading = MonotonicReading::validate(
                $this->clock->nowNanoseconds(),
                $this->lastReading ?? null,
            );
        } finally {
            $this->reading = false;
        }
    }
}
