<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\DateTimeFactoryInterface;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\FrozenClock;
use DateMalformedStringException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalendarBoundaryTest extends TestCase
{
    public function testAdjacentDaysDoNotInheritShiftedMidnight(): void
    {
        $clock = new FrozenClock('2018-11-04 12:00:00.123456', 'America/Sao_Paulo');

        self::assertSame('2018-11-04 01:00:00.000000-02:00', $clock->today()->format('Y-m-d H:i:s.uP'));
        self::assertSame('2018-11-05 00:00:00.000000-02:00', $clock->tomorrow()->format('Y-m-d H:i:s.uP'));
        self::assertSame('2018-11-03 00:00:00.000000-03:00', $clock->yesterday()->format('Y-m-d H:i:s.uP'));

        $clock->freeze('2018-11-03 12:00:00');
        self::assertSame('2018-11-04 01:00:00-02:00', $clock->tomorrow()->format('Y-m-d H:i:sP'));

        $clock->freeze('2018-11-05 12:00:00');
        self::assertSame('2018-11-04 01:00:00-02:00', $clock->yesterday()->format('Y-m-d H:i:sP'));
    }

    public function testCalendarDaysFollowTimezoneRulesNotFixed24HourDurations(): void
    {
        $clock = new FrozenClock('2026-03-29 12:00:00', 'Europe/Stockholm');
        self::assertSame(23 * 3600, $clock->tomorrow()->getTimestamp() - $clock->today()->getTimestamp());

        $clock->freeze('2026-10-25 12:00:00');
        self::assertSame(25 * 3600, $clock->tomorrow()->getTimestamp() - $clock->today()->getTimestamp());
    }

    public function testSkippedCalendarDateUsesNativeTimezoneNormalization(): void
    {
        $clock = new FrozenClock('2011-12-29 12:00:00', 'Pacific/Apia');
        self::assertSame('2011-12-31 00:00:00+14:00', $clock->tomorrow()->format('Y-m-d H:i:sP'));
    }

    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    private function factory(bool $frozen): DateTimeFactoryInterface
    {
        return $frozen ? new FrozenClock('2026-01-01 12:00:00', 'Europe/Stockholm') : new DateTimeFactory('Europe/Stockholm');
    }

    #[DataProvider('factories')]
    public function testAbsoluteTimestampModifierPreservesTimezoneAndInstant(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        $result = $factory->relative('@0');
        self::assertSame(0, $result->getTimestamp());
        self::assertSame('Europe/Stockholm', $result->getTimezone()->getName());
        self::assertSame('1970-01-01 01:00:00+01:00', $result->format('Y-m-d H:i:sP'));
    }

    #[DataProvider('factories')]
    public function testRelativeRejectsInvalidDatesAndPreservesNativeFailureCause(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        foreach (['2026-02-30', '2026-01-01 24:01:01'] as $input) {
            try {
                $factory->relative($input);
                self::fail('Invalid date or time was normalized instead of rejected.');
            } catch (DateTimeParseException $failure) {
                self::assertSame($input, $failure->input);
            }
        }

        try {
            $factory->relative('not-a-date');
            self::fail('Invalid modifier was accepted.');
        } catch (DateTimeParseException $failure) {
            self::assertInstanceOf(DateMalformedStringException::class, $failure->getPrevious());
        }
    }

    public function testRejectedAdvanceIsAtomicAndAbsoluteAdvanceKeepsTimezone(): void
    {
        $clock = new FrozenClock('2026-01-31 12:00:00', 'Europe/Stockholm');
        $original = $clock->now();
        foreach (['2026-02-30', 'not-a-date'] as $input) {
            try {
                $clock->advance($input);
                self::fail('Invalid modifier was accepted.');
            } catch (DateTimeParseException) {
                self::assertEquals($original, $clock->now());
            }
        }

        // Valid calendar arithmetic may overflow the month by design.
        $clock->advance('+1 month');
        self::assertSame('2026-03-03 12:00:00', $clock->now()->format('Y-m-d H:i:s'));

        $clock->advance('@0');
        self::assertSame('Europe/Stockholm', $clock->now()->getTimezone()->getName());
        self::assertSame(0, $clock->now()->getTimestamp());
        self::assertSame('1970-01-01 00:00:00+01:00', $clock->today()->format('Y-m-d H:i:sP'));
        $clock->advance('+1 day');
        self::assertSame('1970-01-02 01:00:00+01:00', $clock->now()->format('Y-m-d H:i:sP'));
    }
}
