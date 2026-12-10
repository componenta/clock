<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Internal\NanosecondArithmetic;
use RuntimeException;

/** Validation of a raw reading against an optional previously accepted sample. */
final class MonotonicReading
{
    private function __construct() {}

    /**
     * Preserve the original numeric representation without narrowing.
     * The previous reading, if supplied, must be an accepted sample of the same source.
     * Callers own their sampling state and commit only a successfully validated reading.
     *
     * @return ($integerOnly is true ? int : int|float)
     * @throws RuntimeException For invalid, regressing or disallowed floating readings.
     */
    public static function validate(
        int|float $reading,
        int|float|null $previous = null,
        bool $integerOnly = false,
    ): int|float {
        if ($reading < 0) {
            throw new RuntimeException('Invalid monotonic clock reading.');
        }

        // Native 64-bit and integer-only consumers need no mixed-number
        // normalization or floating-point validity checks for integer samples.
        if (is_int($reading)) {
            if ($previous === null) {
                return $reading;
            }
            if (is_int($previous)) {
                if ($reading < $previous) {
                    throw new RuntimeException('The monotonic clock moved backwards.');
                }
                return $reading;
            }
        } elseif ($integerOnly || !is_finite($reading)) {
            throw new RuntimeException('Invalid monotonic clock reading.');
        }

        if ($previous !== null && NanosecondArithmetic::compare($reading, $previous) < 0) {
            throw new RuntimeException('The monotonic clock moved backwards.');
        }

        return $reading;
    }
}
