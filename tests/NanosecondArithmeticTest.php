<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\Internal\NanosecondArithmetic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Compact exact reference vectors complement the larger independent oracle.
 * These exercise the numeric contract during PHPUnit mutation analysis too.
 */
final class NanosecondArithmeticTest extends TestCase
{
    public static function orderedPairs(): iterable
    {
        $limit = PHP_INT_MAX + 1.0;

        yield 'zero' => [0, 0.0, 0];
        yield 'same maximum' => [PHP_INT_MAX, PHP_INT_MAX, 0];
        yield 'native boundary' => [PHP_INT_MAX, $limit, 1];
        yield 'cross native boundary' => [PHP_INT_MAX, $limit + 2048.0, 2049];
        yield 'two large floats' => [$limit, $limit + 2048.0, 2048.0];
        yield 'twice native boundary' => [0, $limit * 2, $limit * 2];
        yield 'fraction beyond the 32-bit range' => [1, 2147483651.25, 2147483650.25];
        yield 'smallest positive float' => [0, 5e-324, 5e-324];
        yield 'fractional earlier' => [1.25, 2, 0.75];
        yield 'fractional later' => [1, 1.75, 0.75];
        yield 'two fractions' => [0.25, 1.75, 1.5];
        yield 'adjacent to integer' => [1.9999999999999998, 2, 2.0 ** -52];
        yield 'half at 52 bits' => [2.0 ** 52 - 0.5, 2.0 ** 52, 0.5];
        yield 'largest finite neighboring floats' => [PHP_FLOAT_MAX - 2.0 ** 971, PHP_FLOAT_MAX, 2.0 ** 971];

        if (PHP_INT_SIZE === 8) {
            yield 'exact odd integer tick' => [9007199254740993, 9007199254740994.0, 1];
            yield 'exact maximum difference' => [9007199254740993, $limit + 9007199254740992.0, PHP_INT_MAX];
        } else {
            yield 'fraction between integer maximum and limit' => [PHP_INT_MAX, 2147483647.9999998, 1.0 - 2.0 ** -22];
            yield 'fraction beyond limit with small exact difference' => [PHP_INT_MAX, 2147483648.75, 1.75];
        }
    }

    #[DataProvider('orderedPairs')]
    public function testOrderingAndExactDifferenceAreConsistentAcrossRepresentations(
        int|float $earlier,
        int|float $later,
        int|float $expected,
    ): void {
        $sign = $expected == 0 ? 0 : 1;
        self::assertSame(-$sign, NanosecondArithmetic::compare($earlier, $later));
        self::assertSame($sign, NanosecondArithmetic::compare($later, $earlier));
        self::assertExactNumber($expected, NanosecondArithmetic::subtract($later, $earlier));
        self::assertExactNumber(0, NanosecondArithmetic::subtract($earlier, $earlier));
        self::assertExactNumber(0, NanosecondArithmetic::subtract($later, $later));
    }

    public static function budgets(): iterable
    {
        $limit = PHP_INT_MAX + 1.0;
        yield 'integer exact' => [100, 102, 5, 3];
        yield 'integer boundary' => [PHP_INT_MAX - 2, PHP_INT_MAX, 3, 1];
        // The exact dyadic remainder is 6004799503160667 / 2^54.
        // Rounding the elapsed duration first changes it by one ULP.
        yield 'representable fractional remainder after a close subtraction' => [
            0.3333333333333334, 1.0000000000000002, 1.0000000000000004, 0.33333333333333365,
        ];
        yield 'normalized float origin after deadline' => [100.0, 106, 5, 0];
        yield 'normalized float tick after deadline' => [100, 106.0, 5, 0];
        yield 'normalized float budget after deadline' => [100, 106, 5.0, 0];

        if (PHP_INT_SIZE === 8) {
            // With D = now, the exact remaining budget is the integer origin.
            // The odd origin cannot be represented in binary64.
            yield 'floating boundary budget preserves odd integer origin' => [
                9007199254740995, $limit, $limit, 9007199254740995,
            ];
            // D - (now - origin) = origin + 2048, exactly in native integers.
            // Evaluating the sum in binary64 first can lose the low bits.
            $origin = (1 << 62) + 3;
            yield 'large close readings preserve integer remainder' => [
                $origin, $limit, $limit + 2048.0, $origin + 2048,
            ];
        }
        yield 'small fraction at expiration' => [0.25, $limit, $limit, 0.25];
        yield 'nearby readings' => [1.25, 2147483647.25, 4503599627370495.5, 4503597479886849.5];
        yield 'large fraction sum' => [2.5, 4503599627370495.5, 9007199254740992.0, 4503599627370499];
        yield 'small elapsed duration' => [0.25, 1.25, 4503599627370495.5, 4503599627370494.5];
        yield 'same tick' => [1.25, 1.25, 4503599627370495.5, 4503599627370495.5];
        yield 'smallest positive remaining' => [5e-324, 1, 1, 5e-324];
        yield 'duration greater than origin' => [1.25, 2, 1.5, 0.75];
        yield 'origin greater than duration' => [2.5, 3, 1.5, 1.0];
        yield 'at deadline' => [1.25, 2.75, 1.5, 0];
        yield 'after deadline' => [1.25, 3, 1.5, 0];
        yield 'extreme finite budget' => [0, 0.25, PHP_FLOAT_MAX, PHP_FLOAT_MAX];

        // A representable integer budget must not be increased by rounding
        // a fractional elapsed time to the next, out-of-range binary64 value.
        yield 'remaining never exceeds integer budget' => [
            0,
            0.25,
            PHP_INT_MAX,
            PHP_INT_SIZE === 8 ? PHP_INT_MAX : PHP_INT_MAX - 0.25,
        ];
    }

    #[DataProvider('budgets')]
    public function testExactBudgetReferences(
        int|float $origin,
        int|float $now,
        int|float $duration,
        int|float $expected,
    ): void {
        self::assertExactNumber($expected, NanosecondArithmetic::remaining($origin, $now, $duration));
    }

    /** Exact numeric equality without PHP's lossy mixed int/float comparison. */
    private static function assertExactNumber(int|float $expected, int|float $actual): void
    {
        if (is_int($expected) && is_float($actual)) {
            self::assertTrue(is_finite($actual) && $actual >= 0 && $actual < PHP_INT_MAX + 1.0);
            self::assertSame($actual, floor($actual));
            self::assertSame($expected, (int) $actual);
        } elseif (is_float($expected) && is_int($actual)) {
            self::assertTrue(is_finite($expected) && $expected >= 0 && $expected < PHP_INT_MAX + 1.0);
            self::assertSame($expected, floor($expected));
            self::assertSame((int) $expected, $actual);
        } else {
            self::assertSame($expected, $actual);
        }
    }


    public function testMixedSubtractionDoesNotRoundAwayAnOddIntegerBeforeSubtracting(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('An odd integer above 2^53 requires 64-bit PHP.');
        }

        // (2^53 + 3) - (2^51 + 1/2) = 3 * 2^51 + 5/2.
        // The nearest binary64 is 6755399441055746 (ties to even).
        // Native mixed subtraction rounds the first operand before
        // subtracting and produces 6755399441055748, two ULPs away.
        $actual = NanosecondArithmetic::subtract(9007199254740995, 2251799813685248.5);
        self::assertLessThanOrEqual(1.0, abs($actual - 6755399441055746.0));
    }


    public function testNativeIntegerOperationsPreserveTypeAndExactnessAtBoundaries(): void
    {
        foreach ([0, 1, PHP_INT_MAX - 1, PHP_INT_MAX] as $start) {
            $now = PHP_INT_MAX;
            $distance = PHP_INT_MAX - $start;
            self::assertSame($start === $now ? 0 : -1, NanosecondArithmetic::compare($start, $now));
            self::assertSame($start === $now ? 0 : 1, NanosecondArithmetic::compare($now, $start));
            self::assertSame($distance, NanosecondArithmetic::subtract($now, $start));
            self::assertSame(0, NanosecondArithmetic::remaining($start, $now, $distance));
            self::assertSame($start, NanosecondArithmetic::remaining($start, $now, PHP_INT_MAX));
            if ($distance > 0) {
                self::assertSame(0, NanosecondArithmetic::remaining($start, $now, $distance - 1));
            }
        }
    }
}
