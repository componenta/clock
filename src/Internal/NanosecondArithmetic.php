<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

/** @internal Arithmetic on finite, non-negative monotonic readings and durations. */
final class NanosecondArithmetic
{
    // Unlike (float) PHP_INT_MAX, this is an exclusive, exactly representable
    // bound on both 32-bit and 64-bit PHP.
    private const float INT_LIMIT = PHP_INT_MAX + 1.0;

    private function __construct() {}

    public static function compare(int|float $left, int|float $right): int
    {
        $left = self::normalize($left);
        $right = self::normalize($right);

        // PHP's mixed comparison can round PHP_INT_MAX to 2^63.
        if (is_int($left) && is_float($right) && $right >= self::INT_LIMIT) {
            return -1;
        }
        if (is_float($left) && is_int($right) && $left >= self::INT_LIMIT) {
            return 1;
        }

        return $left <=> $right;
    }

    /** Subtract ordered values (later >= earlier), without rounding integer ticks first. */
    public static function subtract(int|float $later, int|float $earlier): int|float
    {
        $later = self::normalize($later);
        $earlier = self::normalize($earlier);

        if (is_float($later) && is_int($earlier)) {
            if ($later >= self::INT_LIMIT) {
                // Split the out-of-range tick at the integer boundary. This
                // avoids cancellation when the earlier tick is near INT_MAX.
                $excess = $later - self::INT_LIMIT;
                $headroom = PHP_INT_MAX - $earlier;
                if ($excess < self::INT_LIMIT && (int) $excess < $earlier) {
                    $whole = (int) $excess;
                    $difference = $headroom + 1 + $whole;
                    $fraction = $excess - $whole;

                    return $fraction === 0.0 ? $difference : $difference + $fraction;
                }

                return $excess + ($headroom + 1.0);
            }

            $whole = (int) $later;
            return ($whole - $earlier) + ($later - $whole);
        }

        if (is_int($later) && is_float($earlier)) {
            // The ordered earlier reading necessarily fits the integer range.
            $whole = (int) $earlier;
            return ($later - $whole) - ($earlier - $whole);
        }

        return $later - $earlier;
    }

    private static function normalize(int|float $value): int|float
    {
        if (is_float($value) && $value < self::INT_LIMIT && floor($value) === $value) {
            return (int) $value;
        }

        return $value;
    }
}
