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
        // Native 64-bit hrtime and manual clocks normally return integers.
        if (is_int($left) && is_int($right)) {
            return $left <=> $right;
        }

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
        if (is_int($later) && is_int($earlier)) {
            return $later - $earlier;
        }

        $later = self::normalize($later);
        $earlier = self::normalize($earlier);

        if (is_float($later) && is_int($earlier)) {
            if ($later >= self::INT_LIMIT) {
                // Split the out-of-range tick at the integer boundary. This
                // avoids cancellation when the earlier tick is near INT_MAX.
                $excess = $later - self::INT_LIMIT;
                $headroom = PHP_INT_MAX - $earlier;
                if ($excess < self::INT_LIMIT && (int) floor($excess) < $earlier) {
                    $whole = (int) floor($excess);
                    $difference = $headroom + 1 + $whole;
                    $fraction = $excess - $whole;

                    return $fraction === 0.0 ? $difference : $difference + $fraction;
                }

                return $excess + ($headroom + 1.0);
            }

            // PHP 8.5 warns when the original fractional float is above
            // PHP_INT_MAX, even if truncation would produce a valid integer.
            $whole = (int) floor($later);
            return ($whole - $earlier) + ($later - $whole);
        }

        if (is_int($later) && is_float($earlier)) {
            // The ordered earlier reading necessarily fits the integer range.
            $whole = (int) floor($earlier);
            return ($later - $whole) - ($earlier - $whole);
        }

        return $later - $earlier;
    }

    /** Remaining budget for ordered ticks, without an intermediate rounded elapsed duration. */
    public static function remaining(int|float $start, int|float $now, int|float $duration): int|float
    {
        if (is_int($start) && is_int($now) && is_int($duration)) {
            return max(0, $duration - ($now - $start));
        }

        $start = self::normalize($start);
        $now = self::normalize($now);
        $duration = self::normalize($duration);

        // Exactly representable integral floats can use integer arithmetic
        // too, after normalization. Preserve exact mixed-representation results.
        if (is_int($start) && is_int($now) && is_int($duration)) {
            return max(0, $duration - ($now - $start));
        }

        if (self::compare($now, $start) === 0) {
            return $duration;
        }

        // Subtract the two largest operands first. Close operands cancel
        // exactly, preserving a small remainder even when the full elapsed
        // duration could not represent it.
        if (self::compare($duration, $now) > 0) {
            // Away from expiry subtract the elapsed duration first: this
            // preserves exact small differences between nearby readings.
            if ($now <= $duration / 2 || $start >= $now / 2) {
                $remaining = self::subtract($duration, self::subtract($now, $start));
            } else {
                $remaining = self::subtract($duration, $now) + $start;
            }

            return !is_finite($remaining) || self::compare($remaining, $duration) > 0
                ? $duration
                : $remaining;
        }

        if (self::compare($duration, $start) > 0) {
            $difference = self::subtract($now, $duration);
            $budget = $start;
        } else {
            $difference = self::subtract($now, $start);
            $budget = $duration;
        }

        return self::compare($difference, $budget) >= 0 ? 0 : self::subtract($budget, $difference);
    }

    private static function normalize(int|float $value): int|float
    {
        if (is_float($value) && $value < self::INT_LIMIT && floor($value) === $value) {
            return (int) $value;
        }

        return $value;
    }
}
