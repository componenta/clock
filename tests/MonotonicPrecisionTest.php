<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\Deadline;
use Componenta\Clock\MonotonicClockInterface;
use Componenta\Clock\Stopwatch;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MonotonicPrecisionTest extends TestCase
{
    public function testChangingNumericRepresentationCannotExpireAndReviveTheSameDeadline(): void
    {
        // On 64-bit PHP, the odd starting tick cannot be represented as a float.
        // The adjacent even tick can be represented exactly in either type.
        $start = PHP_INT_SIZE === 8 ? 9007199254740993 : 1001;
        $source = new class($start) implements MonotonicClockInterface {
            public function __construct(public int|float $tick) {}
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(2, $source);

        foreach ([$start + 1, (float) ($start + 1), $start + 1] as $tick) {
            $source->tick = $tick;
            self::assertSame(1, $watch->elapsedNanoseconds());
            self::assertSame(1, $deadline->remainingNanoseconds());
            self::assertFalse($deadline->isExpired());
        }

        $source->tick = $start + 2;
        self::assertSame(2, $watch->stop());
        self::assertTrue($deadline->isExpired());
    }

    public function testBoundaryBetweenIntegerAndFloatingPointReadingsDoesNotLoseElapsedNanoseconds(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = PHP_INT_MAX;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(2, $source);
        $limit = PHP_INT_MAX + 1.0;

        $source->tick = $limit;
        self::assertSame(1, $watch->elapsedNanoseconds());
        self::assertSame(1, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = PHP_INT_MAX;
        foreach ([fn () => $watch->elapsedNanoseconds(), fn () => $deadline->remainingNanoseconds()] as $call) {
            $caught = null;
            try {
                $call();
            } catch (RuntimeException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(RuntimeException::class, $caught);
        }

        $source->tick = $limit + 2048.0;
        self::assertSame(2049, $watch->stop());
        self::assertTrue($deadline->isExpired());
    }

    public function testFloatingBudgetAtTheIntegerBoundaryIsNotPrematurelyExpired(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 0;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $limit = PHP_INT_MAX + 1.0;
        $deadline = Deadline::after($limit, $source);

        $source->tick = PHP_INT_MAX;
        self::assertSame(1.0, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
        $source->tick = $limit;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
    }

    public function testMixedFractionalReadingsPreserveElapsedDurationAndBudget(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 99.25;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(2, $source);

        foreach ([100, 100.0] as $tick) {
            $source->tick = $tick;
            self::assertSame(0.75, $watch->elapsedNanoseconds());
            self::assertSame(1.25, $deadline->remainingNanoseconds());
        }

        $source->tick = 100.5;
        self::assertSame(1.25, $watch->elapsedNanoseconds());
        self::assertSame(0.75, $deadline->remainingNanoseconds());
        $source->tick = 102;
        self::assertSame(2.75, $watch->stop());
        self::assertTrue($deadline->isExpired());
    }

    public function testIntegerOriginAndFractionalReadingRetainFraction(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 100;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(1.25, $source);
        $source->tick = 100.75;
        self::assertSame(0.75, $watch->elapsedNanoseconds());
        self::assertSame(0.5, $deadline->remainingNanoseconds());
        $source->tick = 101.25;
        self::assertSame(1.25, $watch->stop());
        self::assertTrue($deadline->isExpired());
    }

    public function testIntegerDeadlineExpiresOnReadingsOutsideIntegerRange(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 0;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after(PHP_INT_MAX, $source);
        $watch = new Stopwatch($source);
        $source->tick = PHP_INT_MAX - 1;
        self::assertSame(1, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
        $source->tick = PHP_INT_MAX + 1.0;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
        self::assertEquals(PHP_INT_MAX + 1.0, $watch->elapsedNanoseconds());
        $source->tick = PHP_FLOAT_MAX;
        self::assertTrue($deadline->isExpired());
        self::assertSame(PHP_FLOAT_MAX, $watch->stop());
    }

    public function testIntegerBoundaryComparisonRejectsRealBackwardReading(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = PHP_INT_MAX + 1.0;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $source->tick = PHP_INT_MAX;
        $caught = null;
        try {
            $watch->elapsedNanoseconds();
        } catch (RuntimeException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(RuntimeException::class, $caught);
        $source->tick = PHP_INT_MAX + 1.0;
        self::assertEquals(0, $watch->elapsedNanoseconds());
        $source->tick += 4096.0;
        self::assertEquals(4096, $watch->stop());
    }

    public function testOutOfRangeReadingsDoNotOverflowOrBecomeNegative(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 0;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $source->tick = PHP_FLOAT_MAX;
        self::assertSame(PHP_FLOAT_MAX, $watch->stop());

        $watch = new Stopwatch($source);
        self::assertEquals(0, $watch->stop());
    }

    public function testExactElapsedNearIntegerLimitSurvivesMixedRepresentation(): void
    {
        // A float tick outside the integer range can have an exact integer
        // difference from its origin. The odd integer origin must not be
        // rounded before subtraction.
        $excess = PHP_INT_SIZE === 8 ? 9007199254740992 : 2048;
        $limit = PHP_INT_MAX + 1.0;
        $source = new class($excess + 3) implements MonotonicClockInterface {
            public function __construct(public int|float $tick) {}
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(PHP_INT_MAX, $source);
        $source->tick = $limit + $excess;
        self::assertSame(PHP_INT_MAX - 2, $watch->elapsedNanoseconds());
        self::assertSame(2, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = $limit + $excess + 2048.0;
        self::assertTrue($deadline->isExpired());
        self::assertSame(0, $deadline->remainingNanoseconds());

        $source->tick = $excess + 1;
        $watch = new Stopwatch($source);
        $source->tick = $limit + $excess;
        self::assertSame(PHP_INT_MAX, $watch->stop());
    }

    public function testDeadlineDoesNotRoundExactSmallFractionalDifferencesAtLargeTicks(): void
    {
        // All operands and expected differences are exact binary fractions.
        // The 32-bit boundary is representable as a float on both platforms.
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 2147483647.25;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(1.5, $source);
        $source->tick = 2147483647;
        try {
            $watch->elapsedNanoseconds();
        } catch (RuntimeException $failure) {
            self::assertTrue($watch->isRunning);
            $source->tick = 2147483648.0;
            self::assertSame(0.75, $watch->elapsedNanoseconds());
            self::assertSame(0.75, $deadline->remainingNanoseconds());
            $source->tick = 2147483648.5;
            self::assertSame(1.25, $watch->elapsedNanoseconds());
            self::assertSame(0.25, $deadline->remainingNanoseconds());
            $source->tick = 2147483648.75;
            self::assertSame(1.5, $watch->stop());
            self::assertTrue($deadline->isExpired());
            return;
        }
        self::fail('A backwards fractional reading was accepted.');
    }


    public function testFractionalOriginDoesNotExpireLargeIntegerBudgetPrematurely(): void
    {
        $origin = PHP_INT_SIZE === 8 ? 0.25 : 0.000000001;
        $source = new class($origin) implements MonotonicClockInterface {
            public function __construct(public int|float $tick) {}
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after(PHP_INT_MAX, $source);

        $source->tick = PHP_INT_MAX;
        self::assertSame($origin, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = PHP_INT_MAX + 1.0;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
    }

    public function testSmallRemainderSurvivesLargeFloatingBudgetAndMixedReadings(): void
    {
        $duration = 2.0 ** 53;
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 0.25;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after($duration, $source);
        $source->tick = PHP_INT_SIZE === 8 ? 9007199254740991 : $duration - 1.0;
        self::assertSame(1.25, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = $duration;
        self::assertSame(0.25, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
        $source->tick = PHP_INT_SIZE === 8 ? 9007199254740993 : $duration + 2.0;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
    }

    public function testApproximateRemainderCannotIncreaseAfterMoreTimeElapses(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('Mixed integer precision regression requires 64-bit integers.');
        }
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 1;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after(PHP_INT_MAX, $source);
        $source->tick = 2;
        self::assertSame(PHP_INT_MAX - 1, $deadline->remainingNanoseconds());
        $source->tick = 2.0000000000000004;
        self::assertSame(PHP_INT_MAX - 1, $deadline->remainingNanoseconds());
        $source->tick = PHP_INT_MAX;
        self::assertSame(1, $deadline->remainingNanoseconds());
        $source->tick = PHP_INT_MAX + 1.0;
        self::assertSame(0, $deadline->remainingNanoseconds());
    }

    public function testBudgetWithTinyElapsedTimeRetainsBoundedRemainder(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 0;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after(PHP_INT_MAX, $source);
        $source->tick = 0.25;
        $remaining = $deadline->remainingNanoseconds();
        // A rounded float must not cross the exact native integer limit.
        self::assertTrue(is_int($remaining) || $remaining < PHP_INT_MAX + 1.0);
        self::assertFalse($deadline->isExpired());
        $source->tick = PHP_INT_MAX;
        self::assertSame(0, $deadline->remainingNanoseconds());
    }

    public function testBudgetAtSameTickRetainsItsExactInitialValue(): void
    {
        $source = new class implements MonotonicClockInterface {
            public function nowNanoseconds(): float { return 1.25; }
        };
        self::assertSame(PHP_INT_MAX, Deadline::after(PHP_INT_MAX, $source)->remainingNanoseconds());
        self::assertSame(4503599627370495.5, Deadline::after(4503599627370495.5, $source)->remainingNanoseconds());
        self::assertSame(0, Deadline::after(0.0, $source)->remainingNanoseconds());
    }

    public function testFractionalReadingJustBelowExclusiveIntegerLimitDoesNotTriggerCastWarning(): void
    {
        if (PHP_INT_SIZE !== 4) {
            self::markTestSkipped('Only 32-bit integers have a fractional float immediately above PHP_INT_MAX.');
        }

        $source = new class implements MonotonicClockInterface {
            public int|float $tick = PHP_INT_MAX;
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(1, $source);

        // Largest binary64 value below 2^31. Its floor is PHP_INT_MAX.
        $source->tick = 2147483647.9999998;
        self::assertSame(1.0 - 2.0 ** -22, $watch->elapsedNanoseconds());
        self::assertSame(2.0 ** -22, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = 2147483648.0;
        self::assertTrue($deadline->isExpired());
        $source->tick = 4294967295.5;
        self::assertSame(2147483648.5, $watch->stop());
    }

    public function testDeadlineClampsIntegralFloatOvershootToZero(): void
    {
        foreach ([100, 100.0] as $origin) {
            foreach ([5, 5.0] as $budget) {
                foreach ([106, 106.0] as $overshoot) {
                    $source = new class($origin) implements MonotonicClockInterface {
                        public function __construct(public int|float $tick) {}
                        public function nowNanoseconds(): int|float { return $this->tick; }
                    };
                    $deadline = Deadline::after($budget, $source);
                    $source->tick = 104;
                    self::assertSame(is_float($budget) ? 1.0 : 1, $deadline->remainingNanoseconds());
                    self::assertFalse($deadline->isExpired());

                    // The first observation at or after the boundary may skip it.
                    $source->tick = $overshoot;
                    self::assertSame(0, $deadline->remainingNanoseconds());
                    self::assertTrue($deadline->isExpired());
                    $source->tick = 107.0;
                    self::assertSame(0, $deadline->remainingNanoseconds());
                }
            }
        }
    }

    public function testIntegralFloatSamplesCanHaveAnExactOddIntegerDifference(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('An exact odd integer above 2^53 requires 64-bit PHP.');
        }

        $source = new class implements MonotonicClockInterface {
            public float $tick = 1.0;
            public function nowNanoseconds(): float { return $this->tick; }
        };
        $watch = new Stopwatch($source);
        // Both ticks are exactly represented; their difference is 2^53 + 1.
        $source->tick = 9007199254740994.0;
        self::assertSame(9007199254740993, $watch->elapsedNanoseconds());
        self::assertSame(9007199254740993, $watch->stop());
    }

    public function testRepresentableFractionalRemainderIsNotRoundedThroughAnElapsedDuration(): void
    {
        $source = new class implements MonotonicClockInterface {
            public float $tick = 0.3333333333333334;
            public function nowNanoseconds(): float { return $this->tick; }
        };
        $deadline = Deadline::after(1.0000000000000004, $source);

        $source->tick = 1.0000000000000002;
        // Exact represented result: 6004799503160667 / 2^54.
        self::assertSame(0.33333333333333365, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $source->tick = 1.5;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
    }
}
