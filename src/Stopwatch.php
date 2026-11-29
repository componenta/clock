<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Internal\MonotonicInterval;
use LogicException;
use RuntimeException;

/** Measures elapsed time since construction, with an optional irreversible stop. */
final class Stopwatch
{
    private readonly MonotonicInterval $interval;
    private int|float|null $stoppedElapsed = null;
    private bool $initializing = false;

    /**
     * Capture one monotonic reading. The clock is retained as a live dependency.
     * @throws RuntimeException If the clock cannot produce a valid reading.
     */
    public function __construct(MonotonicClockInterface $clock = new MonotonicClock())
    {
        if (isset($this->interval) || $this->initializing) {
            throw new LogicException('The stopwatch is already initialized.');
        }

        $this->initializing = true;
        try {
            $this->interval = new MonotonicInterval($clock);
        } finally {
            $this->initializing = false;
        }
    }

    /** True until a successful stop; reading this property does not read the clock. */
    public bool $isRunning {
        get => $this->stoppedElapsed === null;
    }

    /**
     * Read the elapsed nanoseconds, or the frozen result after stop.
     * A failed or regressing clock reading leaves the last valid reading unchanged.
     * @throws RuntimeException If the source returns an invalid or backward reading.
     * @throws LogicException If another read of this stopwatch is already in progress.
     */
    public function elapsedNanoseconds(): int|float
    {
        if ($this->initializing) {
            throw new LogicException('The stopwatch is being initialized.');
        }

        return $this->stoppedElapsed ?? $this->interval->elapsedNanoseconds();
    }

    /**
     * Freeze and return elapsed time. Subsequent calls do not consult the source.
     * If the final read fails, the stopwatch remains running.
     * @throws LogicException If another read is already in progress.
     */
    public function stop(): int|float
    {
        return $this->stoppedElapsed ??= $this->elapsedNanoseconds();
    }

    /** Cloning is permitted only between readings, not during a suspended read. */
    public function __clone()
    {
        if ($this->initializing) {
            throw new LogicException('Cannot clone a stopwatch during initialization.');
        }

        $this->interval = clone $this->interval;
    }
}
