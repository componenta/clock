<?php

declare(strict_types=1);

namespace Componenta\Clock;

use RuntimeException;

/** Native monotonic clock; never falls back to a wall-clock source. */
final readonly class MonotonicClock implements MonotonicClockInterface
{
    public function nowNanoseconds(): int|float
    {
        $reading = hrtime(true);
        if ($reading === false) {
            throw new RuntimeException('The monotonic clock could not produce a valid reading.');
        }

        return MonotonicReading::validate($reading);
    }
}
