<?php

declare(strict_types=1);

namespace Componenta\Clock;

/** Separate waiting capability; does not read or expose calendar time. */
interface SleeperInterface
{
    /**
     * Wait for a non-negative number of microseconds; zero is a no-op.
     * A native wait can return early when interrupted. Callers enforcing a
     * deadline must remeasure elapsed monotonic time rather than count sleeps.
     *
     * @throws \InvalidArgumentException For a negative duration.
     * @throws \RuntimeException On failure to perform the wait.
     */
    public function sleepMicroseconds(int $microseconds): void;
}
