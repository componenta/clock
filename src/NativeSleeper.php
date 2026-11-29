<?php

declare(strict_types=1);

namespace Componenta\Clock;

use InvalidArgumentException;
use RuntimeException;

/** A single interruptible native wait, independent of wall-clock time. */
final readonly class NativeSleeper implements SleeperInterface
{
    public function sleepMicroseconds(int $microseconds): void
    {
        if ($microseconds < 0) {
            throw new InvalidArgumentException('Sleep duration must be non-negative.');
        }

        if ($microseconds === 0) {
            return;
        }

        // Splitting into seconds and subsecond nanoseconds avoids integer
        // multiplication overflow and usleep's platform-dependent long limit.
        $result = time_nanosleep(intdiv($microseconds, 1_000_000), ($microseconds % 1_000_000) * 1_000);
        if ($result === false) {
            throw new RuntimeException('Native sleep failed.');
        }
        // An array denotes interruption. Preserve that early return so a
        // worker can observe cancellation instead of silently sleeping again.
    }
}
