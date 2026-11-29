<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\CalendarInterface;
use Componenta\Clock\Clock;
use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\FrozenClock;
use Componenta\Clock\TimezoneAwareInterface;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;

final class CalendarFactoriesTest extends TestCase
{
    public function testNativeClockFactoriesAndTimezoneOwnership(): void
    {
        $zone = new DateTimeZone('Europe/Stockholm');
        $clock = Clock::inTimezone($zone);
        $zone->__construct('Asia/Tokyo');
        $clock->timezone->__construct('America/New_York');
        self::assertInstanceOf(TimezoneAwareInterface::class, $clock);
        self::assertSame('Europe/Stockholm', $clock->now()->getTimezone()->getName());
        self::assertSame($clock, $clock->withTimezone('Europe/Stockholm'));
        self::assertSame('UTC', $clock->withTimezone('UTC')->now()->getTimezone()->getName());
        self::assertSame('Europe/Stockholm', $clock->timezone->getName());
        self::assertSame('UTC', (new Clock())->timezone->getName());
        self::assertSame('UTC', Clock::utc()->timezone->getName());
    }

    public function testLocalFactoriesCaptureDefaultAtConstruction(): void
    {
        $original = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $clock = Clock::local();
            $factory = DateTimeFactory::local();
            date_default_timezone_set('Europe/Stockholm');

            self::assertSame('Asia/Tokyo', $clock->now()->getTimezone()->getName());
            self::assertSame('Asia/Tokyo', $factory->timezone->getName());
            self::assertSame('Europe/Stockholm', (new DateTimeFactory())->timezone->getName());
            self::assertSame('UTC', DateTimeFactory::utc()->timezone->getName());
            self::assertSame('UTC', (new Clock())->timezone->getName());
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testInvalidTimezoneUsesDomainException(): void
    {
        $this->expectException(InvalidTimezoneException::class);
        Clock::inTimezone('Not/A_Timezone');
    }

    public function testFactoryUsesLiveInjectedSourceAndReadsOncePerCalendarOperation(): void
    {
        $source = new class implements ClockInterface {
            public int $reads = 0;
            public DateTimeImmutable $instant;
            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-03-29T01:30:00Z');
            }
            public function now(): DateTimeImmutable
            {
                ++$this->reads;
                return $this->instant;
            }
        };
        $factory = DateTimeFactory::inTimezone('Europe/Stockholm', $source);
        self::assertInstanceOf(CalendarInterface::class, $factory);
        self::assertSame(0, $source->reads);
        $now = $factory->now();
        self::assertSame('2026-03-29 03:30:00+02:00', $now->format('Y-m-d H:i:sP'));
        $now->__construct('2040-01-01');
        self::assertSame('2026-03-29', $source->instant->format('Y-m-d'));
        self::assertSame(1, $source->reads);
        self::assertSame('2026-03-29 00:00:00.000000+01:00', $factory->today()->format('Y-m-d H:i:s.uP'));
        self::assertSame('2026-03-30 00:00:00+02:00', $factory->tomorrow()->format('Y-m-d H:i:sP'));
        self::assertSame('2026-03-28 00:00:00+01:00', $factory->yesterday()->format('Y-m-d H:i:sP'));
        self::assertSame(4, $source->reads);
        self::assertSame('2026-03-30 03:30:00+02:00', $factory->relative('+1 day')->format('Y-m-d H:i:sP'));
        self::assertSame(5, $source->reads);

        $utc = $factory->withTimezone('UTC');
        self::assertSame($factory, $factory->withTimezone('Europe/Stockholm'));
        self::assertSame(5, $source->reads);
        $source->instant = new DateTimeImmutable('2030-01-01T00:00:00Z');
        self::assertSame('2030-01-01 00:00:00+00:00', $utc->now()->format('Y-m-d H:i:sP'));
        self::assertSame('2030-01-01 01:00:00+01:00', $factory->now()->format('Y-m-d H:i:sP'));
        self::assertSame(7, $source->reads);
        self::assertSame(0, $factory->fromTimestamp(0)->getTimestamp());
        self::assertSame(7, $source->reads);
    }

    public function testFrozenClockCapturesExactlyOneReadingAndSupportsIntervals(): void
    {
        $source = new class implements ClockInterface {
            public int $reads = 0;
            public DateTimeImmutable $instant;
            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-03-28 12:00:00', new DateTimeZone('Europe/Stockholm'));
            }
            public function now(): DateTimeImmutable
            {
                ++$this->reads;
                return $this->instant;
            }
        };
        $frozen = FrozenClock::fromClock($source);
        $utc = FrozenClock::fromClock($source, 'UTC');
        self::assertSame(2, $source->reads);
        self::assertSame('Europe/Stockholm', $frozen->timezone->getName());
        self::assertSame('UTC', $utc->timezone->getName());
        self::assertSame($frozen->now()->getTimestamp(), $utc->now()->getTimestamp());
        $source->instant->__construct('2040-01-01');
        $start = $frozen->now()->getTimestamp();
        $frozen->advance(new DateInterval('P1D'));
        self::assertSame('2026-03-29 12:00:00+02:00', $frozen->now()->format('Y-m-d H:i:sP'));
        self::assertSame(23 * 3600, $frozen->now()->getTimestamp() - $start);
        $back = new DateInterval('P1D');
        $back->invert = 1;
        $frozen->advance($back);
        self::assertSame($start, $frozen->now()->getTimestamp());
        self::assertSame(2, $source->reads);
    }

    public function testClockSourceFailuresAreNotConvertedToParsingFailures(): void
    {
        $failure = new RuntimeException('clock source unavailable');
        $source = new class($failure) implements ClockInterface {
            public function __construct(private RuntimeException $failure) {}
            public function now(): DateTimeImmutable
            {
                throw $this->failure;
            }
        };
        foreach ([fn () => DateTimeFactory::utc($source)->today(), fn () => FrozenClock::fromClock($source)] as $call) {
            try {
                $call();
                self::fail('Expected a source failure.');
            } catch (RuntimeException $error) {
                self::assertSame($failure, $error);
            }
        }
    }

    public function testNativeIntegerTimestampCreationPreservesExtremeValues(): void
    {
        $factory = DateTimeFactory::utc();
        foreach ([PHP_INT_MIN, -1, 0, 1, PHP_INT_MAX] as $timestamp) {
            self::assertSame($timestamp, $factory->fromTimestamp($timestamp)->getTimestamp());
            self::assertSame($timestamp, (new FrozenClock($timestamp, 'UTC'))->now()->getTimestamp());
        }
    }
}
