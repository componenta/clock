<?php

declare(strict_types=1);

namespace Componenta\Clock;

use RuntimeException;

/** Native monotonic clock; never falls back to a wall-clock source. */
final readonly class MonotonicClock implements MonotonicClockInterface
{
    public function nowNanoseconds(): int|float
    {
        return self::validateNativeReading(hrtime(true));
    }

    private static function validateNativeReading(int|float|false $reading): int|float
    {
        if ($reading === false) {
            throw new RuntimeException('The monotonic clock could not produce a valid reading.');
        }

        return MonotonicReading::validate($reading);
    }
}
