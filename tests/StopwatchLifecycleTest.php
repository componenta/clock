<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\Deadline;
use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\MonotonicClockInterface;
use Componenta\Clock\Stopwatch;
use Fiber;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StopwatchLifecycleTest extends TestCase
{
    public function testReentrantStopCannotOverwriteAnAlreadyStoppedResult(): void
    {
        $source = new class implements MonotonicClockInterface {
            public ?Stopwatch $watch = null;
            public int $reads = 0;
            public function nowNanoseconds(): int
            {
                return match (++$this->reads) {
                    1 => 100,
                    2 => $this->reenter(),
                    default => 110,
                };
            }
            private function reenter(): int
            {
                $this->watch->stop();
                return 120;
            }
        };
        $watch = $source->watch = new Stopwatch($source);
        try {
            $watch->stop();
            self::fail('Overlapping stop was accepted.');
        } catch (LogicException) {
            self::assertTrue($watch->isRunning);
            self::assertSame(2, $source->reads);
        }
        self::assertSame(10, $watch->stop());
        self::assertFalse($watch->isRunning);
        self::assertSame(10, $watch->elapsedNanoseconds());
        self::assertSame(3, $source->reads);
    }

    public function testSuspendedReadCannotBeOverlappedOrCloned(): void
    {
        $source = new class implements MonotonicClockInterface {
            public int $reads = 0;
            public function nowNanoseconds(): int
            {
                if (++$this->reads === 2) {
                    Fiber::suspend('sampling');
                }
                return $this->reads === 1 ? 100 : 120;
            }
        };
        $watch = new Stopwatch($source);
        $fiber = new Fiber($watch->stop(...));
        self::assertSame('sampling', $fiber->start());
        try {
            foreach ([fn () => $watch->stop(), fn () => $watch->elapsedNanoseconds(), fn () => clone $watch] as $call) {
                $caught = null;
                try {
                    $call();
                } catch (LogicException $error) {
                    $caught = $error;
                }
                self::assertInstanceOf(LogicException::class, $caught);
            }
            self::assertTrue($watch->isRunning);
            self::assertSame(2, $source->reads);
        } finally {
            $fiber->resume();
        }
        self::assertSame(20, $fiber->getReturn());
        self::assertSame(20, $watch->stop());
        self::assertFalse($watch->isRunning);
        self::assertSame(2, $source->reads);
    }

    public function testOrdinaryClonesHaveIndependentStopState(): void
    {
        $source = new ManualMonotonicClock(100);
        $first = new Stopwatch($source);
        $copy = clone $first;
        $source->advance(5);
        self::assertSame(5, $first->stop());
        self::assertTrue($copy->isRunning);
        $source->advance(10);
        self::assertSame(15, $copy->stop());
        self::assertSame(5, $first->elapsedNanoseconds());
    }

    public function testDeadlineRejectsNestedReadAndRecovers(): void
    {
        $source = new class implements MonotonicClockInterface {
            public ?Deadline $deadline = null;
            public int $reads = 0;
            public function nowNanoseconds(): int
            {
                ++$this->reads;
                if ($this->reads === 2) {
                    $this->deadline->isExpired();
                }
                return $this->reads === 1 ? 100 : 110;
            }
        };
        $deadline = $source->deadline = Deadline::after(20, $source);
        try {
            $deadline->remainingNanoseconds();
            self::fail('Overlapping deadline read was accepted.');
        } catch (LogicException) {
            self::assertSame(2, $source->reads);
        }
        self::assertSame(10, $deadline->remainingNanoseconds());
        self::assertFalse($deadline->isExpired());
    }
}
