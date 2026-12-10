<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\Deadline;
use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\MonotonicClockInterface;
use Componenta\Clock\Stopwatch;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ElapsedTimeTest extends TestCase
{
    public function testStopwatchCapturesStartAndStopsExactlyOnce(): void
    {
        $clock = new ManualMonotonicClock(100);
        $watch = new Stopwatch($clock);
        self::assertTrue($watch->isRunning);
        self::assertSame(0, $watch->elapsedNanoseconds());
        $clock->advance(17);
        self::assertSame(17, $watch->elapsedNanoseconds());
        $clock->advance(3);
        self::assertSame(20, $watch->stop());
        self::assertFalse($watch->isRunning);
        $clock->advance(100);
        self::assertSame(20, $watch->stop());
        self::assertSame(20, $watch->elapsedNanoseconds());

        try {
            $watch->__construct($clock);
            self::fail('Stopped stopwatch was reinitialized.');
        } catch (LogicException) {
            self::assertSame(20, $watch->elapsedNanoseconds());
            self::assertFalse($watch->isRunning);
        }
    }

    public function testIndependentStopwatchesShareClockButNotStartOrStopState(): void
    {
        $clock = new ManualMonotonicClock();
        $first = new Stopwatch($clock);
        $clock->advance(10);
        $second = new Stopwatch($clock);
        $clock->advance(3);
        self::assertSame(13, $first->stop());
        self::assertSame(3, $second->elapsedNanoseconds());
        $clock->advance(7);
        self::assertSame(13, $first->elapsedNanoseconds());
        self::assertSame(10, $second->elapsedNanoseconds());
    }

    public function testFailedReadOrStopPreservesLastValidState(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $reading = 100;
            public ?RuntimeException $error = null;
            public int $reads = 0;
            public function nowNanoseconds(): int|float
            {
                ++$this->reads;
                if ($this->error !== null) {
                    throw $this->error;
                }
                return $this->reading;
            }
        };
        $watch = new Stopwatch($source);
        self::assertSame(1, $source->reads);
        $source->reading = 110;
        self::assertSame(10, $watch->elapsedNanoseconds());
        foreach ([109, 99, -1, INF, NAN] as $reading) {
            $source->reading = $reading;
            $caught = null;
            try {
                $watch->stop();
            } catch (RuntimeException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(RuntimeException::class, $caught);
            self::assertTrue($watch->isRunning);
        }
        $source->error = new RuntimeException('clock unavailable');
        try {
            $watch->stop();
            self::fail('Expected a source error.');
        } catch (RuntimeException $failure) {
            self::assertSame($source->error, $failure);
        }
        self::assertTrue($watch->isRunning);
        $source->error = null;
        $source->reading = 120;
        self::assertSame(20, $watch->stop());
        $reads = $source->reads;
        $source->error = new RuntimeException('do not read after stop');
        self::assertSame(20, $watch->stop());
        self::assertSame(20, $watch->elapsedNanoseconds());
        self::assertSame($reads, $source->reads);
    }

    public function testDeadlineIsOneSharedBudgetAndExpiresAtExactBoundary(): void
    {
        $source = new ManualMonotonicClock(500);
        $deadline = Deadline::after(100, $source);
        self::assertSame(100, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
        $source->advance(20);
        self::assertSame(80, $deadline->remainingNanoseconds());
        $source->advance(79);
        self::assertSame(1, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
        $source->advance(1);
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
        $source->advance(500);
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
        self::assertTrue(Deadline::after(0, $source)->isExpired());
    }

    public function testDeadlineDoesNotOverflowAbsoluteTimestamp(): void
    {
        $source = new ManualMonotonicClock(PHP_INT_MAX - 3);
        $deadline = Deadline::after(PHP_INT_MAX, $source);
        self::assertSame(PHP_INT_MAX, $deadline->remainingNanoseconds());
        $source->advance(3);
        self::assertSame(PHP_INT_MAX - 3, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());

        $watch = new Stopwatch(new ManualMonotonicClock(PHP_INT_MAX));
        self::assertSame(0, $watch->stop());
    }

    public function testFloatReadingsRetainFractionalPrecision(): void
    {
        $source = new class implements MonotonicClockInterface {
            public float $reading = 100.25;
            public function nowNanoseconds(): float { return $this->reading; }
        };
        $watch = new Stopwatch($source);
        $deadline = Deadline::after(2, $source);
        $source->reading = 101.75;
        self::assertSame(1.5, $watch->elapsedNanoseconds());
        self::assertSame(0.5, $deadline->remainingNanoseconds());
        $source->reading = 102.25;
        self::assertTrue($deadline->isExpired());
        self::assertSame(0, $deadline->remainingNanoseconds());
    }

    public function testLargeFloatBudgetSupportsDurationsOutside32BitIntegerRange(): void
    {
        $source = new class implements MonotonicClockInterface {
            public float $reading = 1_000_000_000.0;
            public function nowNanoseconds(): float
            {
                return $this->reading;
            }
        };
        $deadline = Deadline::after(60_000_000_000.0, $source);
        self::assertSame(60_000_000_000.0, $deadline->remainingNanoseconds());
        $source->reading = 31_000_000_000.0;
        self::assertSame(30_000_000_000.0, $deadline->remainingNanoseconds());
        $source->reading = 61_000_000_000.0;
        self::assertSame(0, $deadline->remainingNanoseconds());
        self::assertTrue($deadline->isExpired());
    }

    public function testNonFiniteBudgetIsRejectedBeforeClockRead(): void
    {
        $source = new class implements MonotonicClockInterface {
            public function nowNanoseconds(): int
            {
                throw new LogicException('The clock must not be read.');
            }
        };
        foreach ([NAN, INF, -INF] as $duration) {
            $caught = null;
            try {
                Deadline::after($duration, $source);
            } catch (InvalidArgumentException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(InvalidArgumentException::class, $caught);
        }
    }

    public function testNegativeBudgetRejectedBeforeClockRead(): void
    {
        $source = new class implements MonotonicClockInterface {
            public function nowNanoseconds(): int
            {
                throw new LogicException('The clock must not be read.');
            }
        };
        $this->expectException(InvalidArgumentException::class);
        Deadline::after(-1, $source);
    }

    public function testInvalidInitialReadingIsRejected(): void
    {
        $source = new class implements MonotonicClockInterface {
            public function nowNanoseconds(): float { return NAN; }
        };
        $this->expectException(RuntimeException::class);
        new Stopwatch($source);
    }

    public function testStopwatchAndDeadlineShareTheSameValidatedSamplingContract(): void
    {
        foreach ([false, true] as $deadline) {
            $source = new class implements MonotonicClockInterface {
                public int|float $tick = 100;
                public int $reads = 0;
                public function nowNanoseconds(): int|float
                {
                    ++$this->reads;
                    return $this->tick;
                }
            };
            $interval = $deadline ? Deadline::after(20, $source) : new Stopwatch($source);
            $read = $deadline ? $interval->remainingNanoseconds(...) : $interval->elapsedNanoseconds(...);
            self::assertSame(1, $source->reads);
            $source->tick = 110;
            self::assertSame(10, $read());
            foreach ([109, -1, -0.5, INF, -INF, NAN, 109.75] as $invalid) {
                $source->tick = $invalid;
                try {
                    $read();
                    self::fail('An invalid or regressing sample was accepted.');
                } catch (RuntimeException) {
                    // A rejected read cannot replace the last valid sample.
                    $source->tick = 109.875;
                    try {
                        $read();
                        self::fail('A failed reading changed the monotonic high-water mark.');
                    } catch (RuntimeException) {
                        $source->tick = 110.0;
                        self::assertSame(10, $read());
                    }
                }
            }
            $source->tick = 110.25;
            self::assertSame($deadline ? 9.75 : 10.25, $read());
            $source->tick = 120;
            self::assertSame($deadline ? 0 : 20, $read());
            self::assertSame(25, $source->reads);
        }
    }


    public function testMarksMeasureBetweenLastAcceptedSamplesWithoutReadingTheClock(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int|float $tick = 100;
            public int $reads = 0;
            public function nowNanoseconds(): int|float
            {
                ++$this->reads;
                return $this->tick;
            }
        };
        $watch = new Stopwatch($source);
        self::assertSame(0, $watch->elapsedSinceMarkNanoseconds());
        $source->tick = 110;
        self::assertSame(0, $watch->elapsedSinceMarkNanoseconds());
        self::assertSame(10, $watch->elapsedNanoseconds());
        self::assertSame(10, $watch->elapsedSinceMarkNanoseconds());
        $watch->markLastSample();
        self::assertSame(0, $watch->elapsedSinceMarkNanoseconds());
        self::assertSame(2, $source->reads);

        $source->tick = 115;
        self::assertSame(15, $watch->elapsedNanoseconds());
        self::assertSame(5, $watch->elapsedSinceMarkNanoseconds());
        $source->tick = 114;
        try {
            $watch->elapsedNanoseconds();
            self::fail('A regressing clock reading was accepted.');
        } catch (RuntimeException) {
            self::assertSame(5, $watch->elapsedSinceMarkNanoseconds());
        }

        $copy = clone $watch;
        $copy->markLastSample();
        $source->tick = 120;
        self::assertSame(20, $watch->stop());
        self::assertSame(20, $copy->elapsedNanoseconds());
        self::assertSame(10, $watch->elapsedSinceMarkNanoseconds());
        self::assertSame(5, $copy->elapsedSinceMarkNanoseconds());
        self::assertSame(6, $source->reads);

        $source->tick = 130;
        self::assertSame(20, $watch->elapsedNanoseconds());
        self::assertSame(10, $watch->elapsedSinceMarkNanoseconds());
        $watch->markLastSample();
        self::assertSame(0, $watch->elapsedSinceMarkNanoseconds());
        self::assertSame(6, $source->reads);
    }

    public function testMarksUseOriginalReadingsAcrossTheNativeIntegerBoundary(): void
    {
        foreach ([0, 0.25] as $origin) {
            $source = new class($origin) implements MonotonicClockInterface {
                public int $reads = 0;
                public function __construct(public int|float $tick) {}
                public function nowNanoseconds(): int|float
                {
                    ++$this->reads;
                    return $this->tick;
                }
            };
            $watch = new Stopwatch($source);
            $source->tick = PHP_INT_MAX - 999_998;
            $watch->elapsedNanoseconds();
            $watch->markLastSample();
            $source->tick = PHP_INT_MAX + 1.0;
            $watch->elapsedNanoseconds();
            self::assertSame(999_999, $watch->elapsedSinceMarkNanoseconds());
            $source->tick += 2048.0;
            $watch->elapsedNanoseconds();
            self::assertSame(1_002_047, $watch->elapsedSinceMarkNanoseconds());
            self::assertSame(4, $source->reads);
        }
    }

}
