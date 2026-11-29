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
    private bool $reading = false;

    public function __construct(private readonly MonotonicClockInterface $clock)
    {
        $this->startedAt = $this->read();
        $this->lastReading = $this->startedAt;
    }

    public function elapsedNanoseconds(): int|float
    {
        return NanosecondArithmetic::subtract($this->sample(), $this->startedAt);
    }

    public function remainingNanoseconds(int|float $duration): int|float
    {
        return NanosecondArithmetic::remaining($this->startedAt, $this->sample(), $duration);
    }

    public function __clone()
    {
        if ($this->reading) {
            throw new LogicException('Cannot clone an interval during a reading.');
        }
    }

    private function sample(): int|float
    {
        $reading = $this->read();
        if (NanosecondArithmetic::compare($reading, $this->lastReading) < 0) {
            throw new RuntimeException('The monotonic clock moved backwards.');
        }

        return $this->lastReading = $reading;
    }

    private function read(): int|float
    {
        if ($this->reading) {
            throw new LogicException('A monotonic reading is already in progress.');
        }

        $this->reading = true;
        try {
            $reading = $this->clock->nowNanoseconds();
            if ($reading < 0 || !is_finite($reading)) {
                throw new RuntimeException('Invalid monotonic clock reading.');
            }

            return $reading;
        } finally {
            $this->reading = false;
        }
    }
}
