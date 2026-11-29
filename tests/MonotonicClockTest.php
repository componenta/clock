<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\MonotonicClock;
use Componenta\Clock\MonotonicClockInterface;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class MonotonicClockTest extends TestCase
{
    public function testNativeReadingsAreBoundedByTheSamePlatformSource(): void
    {
        $clock = new MonotonicClock();
        self::assertInstanceOf(MonotonicClockInterface::class, $clock);
        self::assertNotInstanceOf(ClockInterface::class, $clock);

        $previous = hrtime(true);
        self::assertNotFalse($previous);
        for ($i = 0; $i < 32; ++$i) {
            $value = $clock->nowNanoseconds();
            $after = hrtime(true);
            self::assertNotFalse($after);
            self::assertTrue(is_finite($value));
            self::assertGreaterThanOrEqual(0, $value);
            self::assertGreaterThanOrEqual($previous, $value);
            self::assertLessThanOrEqual($after, $value);
            if (PHP_INT_SIZE === 8) {
                self::assertIsInt($value);
            }
            $previous = $after;
        }
    }

    public function testManualClockIsDeterministicAndIndependentOfOtherInstances(): void
    {
        $clock = new ManualMonotonicClock();
        $other = new ManualMonotonicClock(17);
        self::assertSame(0, $clock->nowNanoseconds());
        $clock->advance(0);
        self::assertSame(0, $clock->nowNanoseconds());
        $clock->advance(25);
        self::assertSame(25, $clock->nowNanoseconds());
        self::assertSame(25, $clock->nowNanoseconds());
        self::assertSame(17, $other->nowNanoseconds());
    }

    public function testExplicitConstructorRecallCannotResetOrCorruptAClock(): void
    {
        $clock = new ManualMonotonicClock(10);
        $clock->advance(5);
        foreach ([0, -1, 100] as $reading) {
            try {
                $clock->__construct($reading);
                self::fail('Reinitialization was accepted.');
            } catch (\LogicException) {
                self::assertSame(15, $clock->nowNanoseconds());
            }
        }
        $clock->advance(2);
        self::assertSame(17, $clock->nowNanoseconds());
    }

    public function testNegativeInitialReadingIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ManualMonotonicClock(-1);
    }

    public function testRejectedAdvanceDoesNotChangeTheReading(): void
    {
        $clock = new ManualMonotonicClock(17);
        try {
            $clock->advance(-1);
            self::fail('A negative advance was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(17, $clock->nowNanoseconds());
        }
        $clock->advance(1);
        self::assertSame(18, $clock->nowNanoseconds());
    }

    public function testAdvanceReachesIntegerMaximumWithoutOverflow(): void
    {
        $clock = new ManualMonotonicClock(PHP_INT_MAX - 1);
        $clock->advance(1);
        self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());
        $clock->advance(0);
        self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());

        try {
            $clock->advance(1);
            self::fail('An overflowing advance was accepted.');
        } catch (OverflowException) {
            self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());
        }
    }
}
