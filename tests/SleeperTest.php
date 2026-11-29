<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\Deadline;
use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\ManualSleeper;
use Componenta\Clock\NativeSleeper;
use Componenta\Clock\SleeperInterface;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SleeperTest extends TestCase
{
    public function testManualSleepAdvancesSharedBudgetExactlyWithoutWaiting(): void
    {
        $clock = new ManualMonotonicClock(50);
        $sleeper = new ManualSleeper($clock);
        $deadline = Deadline::after(3_000, $clock);
        $sleeper->sleepMicroseconds(0);
        self::assertSame(50, $clock->nowNanoseconds());
        self::assertSame(3_000, $deadline->remainingNanoseconds());
        $sleeper->sleepMicroseconds(1);
        self::assertSame(1_050, $clock->nowNanoseconds());
        self::assertSame(2_000, $deadline->remainingNanoseconds());
        $sleeper->sleepMicroseconds(2);
        self::assertSame(3_050, $clock->nowNanoseconds());
        self::assertTrue($deadline->isExpired());
    }

    public static function sleepers(): iterable
    {
        yield 'native' => [false];
        yield 'manual' => [true];
    }

    #[DataProvider('sleepers')]
    public function testNegativeDurationIsRejected(bool $manual): void
    {
        $sleeper = $manual ? new ManualSleeper(new ManualMonotonicClock()) : new NativeSleeper();
        self::assertInstanceOf(SleeperInterface::class, $sleeper);
        $this->expectException(InvalidArgumentException::class);
        $sleeper->sleepMicroseconds(-1);
    }

    public function testOverflowDoesNotChangeManualClock(): void
    {
        $clock = new ManualMonotonicClock(PHP_INT_MAX - 1_000);
        $sleeper = new ManualSleeper($clock);
        try {
            $sleeper->sleepMicroseconds(intdiv(PHP_INT_MAX, 1_000) + 1);
            self::fail('Overflowing duration was accepted.');
        } catch (OverflowException) {
            self::assertSame(PHP_INT_MAX - 1_000, $clock->nowNanoseconds());
        }

        $sleeper->sleepMicroseconds(1);
        self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());
        try {
            $sleeper->sleepMicroseconds(1);
            self::fail('Overflowing reading was accepted.');
        } catch (OverflowException) {
            self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());
        }
        $sleeper->sleepMicroseconds(0);
        self::assertSame(PHP_INT_MAX, $clock->nowNanoseconds());
    }

    public function testLargestRepresentableManualSleepAndNegativeIntegerBoundary(): void
    {
        $clock = new ManualMonotonicClock();
        $sleeper = new ManualSleeper($clock);
        $caught = null;
        try {
            $sleeper->sleepMicroseconds(PHP_INT_MIN);
        } catch (InvalidArgumentException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(InvalidArgumentException::class, $caught);
        self::assertSame(0, $clock->nowNanoseconds());

        $maximum = intdiv(PHP_INT_MAX, 1000);
        $sleeper->sleepMicroseconds($maximum);
        self::assertSame($maximum * 1000, $clock->nowNanoseconds());

        $caught = null;
        try {
            $sleeper->sleepMicroseconds(1);
        } catch (OverflowException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(OverflowException::class, $caught);
        self::assertSame($maximum * 1000, $clock->nowNanoseconds());
    }

    public function testNativeSleeperAcceptsZeroAndAShortWait(): void
    {
        $sleeper = new NativeSleeper();
        $sleeper->sleepMicroseconds(0);
        $sleeper->sleepMicroseconds(1);
        // No timing threshold: an interruptible wait is allowed to return early.
        self::assertInstanceOf(SleeperInterface::class, $sleeper);
    }
}
