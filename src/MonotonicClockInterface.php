<?php

declare(strict_types=1);

namespace Componenta\Clock;

/**
 * A monotonic elapsed-time source, independent of wall-clock time.
 *
 * Readings are non-negative, finite and non-decreasing for one clock source.
 * Their origin is unspecified: use differences from the same source, not
 * Unix timestamps or comparisons between unrelated clock instances/processes.
 */
interface MonotonicClockInterface
{
    /**
     * Return a monotonic reading in nanoseconds.
     *
     * Integers are exact; floating-point readings may lose precision (e.g.
     * native hrtime on 32-bit PHP). Equal successive readings are allowed.
     *
     * @throws \RuntimeException If the source cannot produce a valid reading.
     */
    public function nowNanoseconds(): int|float;
}
