<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\MonotonicClock;
use Componenta\Clock\NativeSleeper;
use Componenta\Clock\Tests\Fixture\NativeTimeFunctions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NativeTimeAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/Fixture/NativeTimeFunctions.php';
    }

    public function testClockPassesThroughNativeReadingsWithoutUnitConversion(): void
    {
        $clock = new MonotonicClock();
        foreach ([0, 123, PHP_INT_MAX, 100.25, 1_000_000_000.0] as $reading) {
            NativeTimeFunctions::$reading = $reading;
            self::assertSame($reading, $clock->nowNanoseconds());
        }
        self::assertSame(array_fill(0, 5, true), NativeTimeFunctions::$clockCalls);
    }

    public function testClockRejectsFailureAndInvalidNativeReadings(): void
    {
        $clock = new MonotonicClock();
        foreach ([false, -1, -0.5, INF, -INF, NAN] as $reading) {
            NativeTimeFunctions::$reading = $reading;
            $caught = null;
            try {
                $clock->nowNanoseconds();
            } catch (RuntimeException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(RuntimeException::class, $caught);
        }

        NativeTimeFunctions::$reading = 7;
        self::assertSame(7, $clock->nowNanoseconds());
        self::assertSame(array_fill(0, 7, true), NativeTimeFunctions::$clockCalls);
    }

    public function testSleeperConvertsMicrosecondsExactlyIncludingNativeIntegerMaximum(): void
    {
        $sleeper = new NativeSleeper();
        $vectors = [
            [1, 0, 1000],
            [999999, 0, 999999000],
            [1000000, 1, 0],
            [1000001, 1, 1000],
            [1234567, 1, 234567000],
            [PHP_INT_MAX, PHP_INT_SIZE === 8 ? 9223372036854 : 2147, PHP_INT_SIZE === 8 ? 775807000 : 483647000],
        ];
        $expected = [];
        foreach ($vectors as [$microseconds, $seconds, $nanoseconds]) {
            $sleeper->sleepMicroseconds($microseconds);
            $expected[] = [$seconds, $nanoseconds];
            self::assertSame($expected, NativeTimeFunctions::$sleepCalls);
        }
    }

    public function testZeroAndNegativeWaitsDoNotCallNativeSource(): void
    {
        $sleeper = new NativeSleeper();
        $sleeper->sleepMicroseconds(0);
        self::assertSame([], NativeTimeFunctions::$sleepCalls);
        try {
            $sleeper->sleepMicroseconds(-1);
            self::fail('Negative duration accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame([], NativeTimeFunctions::$sleepCalls);
        }
    }

    public function testInterruptionIsNotRetriedAndFailureIsNotReportedAsSuccess(): void
    {
        $sleeper = new NativeSleeper();
        NativeTimeFunctions::$sleepResult = ['seconds' => 1, 'nanoseconds' => 500000000];
        $sleeper->sleepMicroseconds(2000000);
        self::assertSame([[2, 0]], NativeTimeFunctions::$sleepCalls);

        NativeTimeFunctions::$sleepResult = false;
        $caught = null;
        try {
            $sleeper->sleepMicroseconds(500000);
        } catch (RuntimeException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(RuntimeException::class, $caught);
        self::assertSame([[2, 0], [0, 500000000]], NativeTimeFunctions::$sleepCalls);

        NativeTimeFunctions::$sleepResult = true;
        $sleeper->sleepMicroseconds(1);
        self::assertSame([[2, 0], [0, 500000000], [0, 1000]], NativeTimeFunctions::$sleepCalls);
    }
}
