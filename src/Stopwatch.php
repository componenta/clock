<?php

declare(strict_types=1);

namespace Componenta\Clock;

use LogicException;
use RuntimeException;

/** Measures elapsed time since construction, with an optional irreversible stop. */
final class Stopwatch
{
    private readonly MonotonicClockInterface $clock;
    private readonly int|float $startedAt;
    private int|float $lastReading;
    private int|float|null $stoppedElapsed = null;

    /**
     * Capture one monotonic reading. The clock is retained as a live dependency.
     * @throws RuntimeException If the clock cannot produce a valid reading.
     */
    public function __construct(MonotonicClockInterface $clock = new MonotonicClock())
    {
        if (isset($this->startedAt)) {
            throw new LogicException('The stopwatch is already initialized.');
        }

        $reading = self::read($clock);
        $this->clock = $clock;
        $this->startedAt = $reading;
        $this->lastReading = $reading;
    }

    /** True until a successful stop; reading this property does not read the clock. */
    public bool $isRunning {
        get => $this->stoppedElapsed === null;
    }

    /**
     * Read the elapsed nanoseconds, or the frozen result after stop.
     * A failed or regressing clock reading leaves the last valid reading unchanged.
     * @throws RuntimeException If the source returns an invalid or backward reading.
     */
    public function elapsedNanoseconds(): int|float
    {
        if ($this->stoppedElapsed !== null) {
            return $this->stoppedElapsed;
        }

        $reading = self::read($this->clock);
        if ($reading < $this->lastReading) {
            throw new RuntimeException('The monotonic clock moved backwards.');
        }

        $this->lastReading = $reading;

        return $reading - $this->startedAt;
    }

    /**
     * Freeze and return elapsed time. Subsequent calls do not consult the source.
     * If the final read fails, the stopwatch remains running.
     */
    public function stop(): int|float
    {
        return $this->stoppedElapsed ??= $this->elapsedNanoseconds();
    }

    private static function read(MonotonicClockInterface $clock): int|float
    {
        $reading = $clock->nowNanoseconds();
        if ($reading < 0 || !is_finite($reading)) {
            throw new RuntimeException('Invalid monotonic clock reading.');
        }

        return $reading;
    }
}
