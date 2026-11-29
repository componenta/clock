<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\FrozenClock;
use Componenta\Clock\OffsetClock;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;

final class OffsetClockTest extends TestCase
{
    public function testOffsetUsesSourceTimezoneAndRetainsTheLiveSource(): void
    {
        $source = new FrozenClock('2026-03-28 12:00:00', 'Europe/Stockholm');
        $offset = new DateInterval('P1D');
        $clock = new OffsetClock($source, $offset);
        $offset->d = 30;
        $offset->invert = 1;

        $actual = $clock->now();
        self::assertSame('2026-03-29 12:00:00+02:00', $actual->format('Y-m-d H:i:sP'));
        self::assertSame(23 * 3600, $actual->getTimestamp() - $source->now()->getTimestamp());
        self::assertSame('Europe/Stockholm', $actual->getTimezone()->getName());

        $source->advance('+1 day');
        self::assertSame('2026-03-30 12:00:00+02:00', $clock->now()->format('Y-m-d H:i:sP'));
        self::assertSame('2026-03-29 12:00:00+02:00', $source->now()->format('Y-m-d H:i:sP'));
    }

    public function testNegativeAndZeroOffsetsPreserveSourceOwnership(): void
    {
        $source = new class implements ClockInterface {
            public int $reads = 0;
            public DateTimeImmutable $instant;
            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-01-01T00:00:00.123456+00:00');
            }
            public function now(): DateTimeImmutable
            {
                ++$this->reads;
                return $this->instant;
            }
        };
        $offset = new DateInterval('PT1S');
        $offset->invert = 1;
        $negative = new OffsetClock($source, $offset);
        $zero = new OffsetClock($source, new DateInterval('PT0S'));
        self::assertSame(0, $source->reads);
        self::assertSame('2025-12-31 23:59:59.123456', $negative->now()->format('Y-m-d H:i:s.u'));

        $actual = $zero->now();
        self::assertEquals($source->instant, $actual);
        self::assertNotSame($source->instant, $actual);
        $actual->__construct('2040-01-01');
        self::assertSame('2026-01-01 00:00:00.123456', $source->instant->format('Y-m-d H:i:s.u'));
        self::assertSame(2, $source->reads);
    }

    public function testSourceFailurePropagatesUnchanged(): void
    {
        $error = new RuntimeException('source unavailable');
        $source = new class($error) implements ClockInterface {
            public function __construct(private RuntimeException $error) {}
            public function now(): DateTimeImmutable
            {
                throw $this->error;
            }
        };
        try {
            (new OffsetClock($source, new DateInterval('PT1S')))->now();
            self::fail('Expected source failure.');
        } catch (RuntimeException $failure) {
            self::assertSame($error, $failure);
        }
    }
}
