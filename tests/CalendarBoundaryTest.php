<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\DateTimeFactoryInterface;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\FrozenClock;
use DateMalformedStringException;
use DateTimeImmutable;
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

    public static function repeatedMidnights(): iterable
    {
        foreach ([false, true] as $live) {
            yield [$live, 'America/Havana', '2025-11-01', '2025-11-02', '2025-11-03', '-04:00', '-05:00'];
            yield [$live, 'Africa/Tunis', '1990-09-29', '1990-09-30', '1990-10-01', '+02:00', '+01:00'];
            yield [$live, 'America/Goose_Bay', '1987-10-24', '1987-10-25', '1987-10-26', '-03:00', '-04:00'];
        }
    }

    #[DataProvider('repeatedMidnights')]
    public function testCalendarBoundaryChoosesFirstOccurrenceOfRepeatedMidnight(
        bool $live,
        string $timezone,
        string $before,
        string $date,
        string $after,
        string $firstOffset,
        string $secondOffset,
    ): void {
        $source = new FrozenClock($date . 'T00:00:00' . $secondOffset, $timezone);
        $factory = $live ? DateTimeFactory::inTimezone($timezone, $source) : $source;
        $expected = $date . ' 00:00:00.000000' . $firstOffset;

        self::assertSame($expected, $factory->today()->format('Y-m-d H:i:s.uP'));
        self::assertSame($timezone, $factory->today()->getTimezone()->getName());
        self::assertSame($date . ' 00:00:00' . $secondOffset, $source->now()->format('Y-m-d H:i:sP'));
        $source->freeze($date . 'T00:00:00' . $firstOffset);
        self::assertSame($expected, $factory->today()->format('Y-m-d H:i:s.uP'));

        $source->freeze($before . ' 12:00:00');
        self::assertSame($expected, $factory->tomorrow()->format('Y-m-d H:i:s.uP'));
        $source->freeze($after . ' 12:00:00');
        self::assertSame($expected, $factory->yesterday()->format('Y-m-d H:i:s.uP'));

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        self::assertSame($expected, FrozenClock::atDate($year, $month, $day, $timezone)->now()->format('Y-m-d H:i:s.uP'));
    }

    public function testOrdinaryFixedOffsetCalendarBoundariesAreUnchanged(): void
    {
        $clock = new FrozenClock('2026-07-01 12:34:56.123456', '+05:30');
        self::assertSame('2026-07-01 00:00:00.000000+05:30', $clock->today()->format('Y-m-d H:i:s.uP'));
        self::assertSame('2026-07-02 00:00:00.000000+05:30', $clock->tomorrow()->format('Y-m-d H:i:s.uP'));
        self::assertSame('2026-06-30 00:00:00.000000+05:30', $clock->yesterday()->format('Y-m-d H:i:s.uP'));
    }

    public static function subhourMidnightGaps(): iterable
    {
        foreach ([false, true] as $live) {
            yield [$live, 'Asia/Kathmandu', '1985-12-31', '1986-01-01', '1986-01-02', '00:15:00', 20700];
            yield [$live, 'Africa/Monrovia', '1972-01-06', '1972-01-07', '1972-01-08', '00:44:30', 0];
        }
    }

    #[DataProvider('subhourMidnightGaps')]
    public function testCalendarBoundarySupportsMinuteAndSecondPrecisionTransitions(
        bool $live,
        string $timezone,
        string $before,
        string $date,
        string $after,
        string $firstTime,
        int $firstOffset,
    ): void {
        $source = new FrozenClock($date . ' 12:34:56.123456', $timezone);
        $calendar = $live ? DateTimeFactory::inTimezone($timezone, $source) : $source;
        $expected = $date . ' ' . $firstTime . '.000000';

        $first = $calendar->today();
        self::assertSame($expected, $first->format('Y-m-d H:i:s.u'));
        self::assertSame($firstOffset, $first->getOffset());
        // Compare adjacent instants, not wall-clock modifier arithmetic across a gap.
        $previous = DateTimeImmutable::createFromTimestamp($first->getTimestamp() - 1)
            ->setTimezone($first->getTimezone());
        self::assertSame($before, $previous->format('Y-m-d'));

        $source->freeze($before . ' 12:34:56');
        self::assertSame($first->getTimestamp(), $calendar->tomorrow()->getTimestamp());
        $source->freeze($after . ' 12:34:56');
        self::assertSame($first->getTimestamp(), $calendar->yesterday()->getTimestamp());

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        self::assertSame($expected, FrozenClock::atDate($year, $month, $day, $timezone)->now()->format('Y-m-d H:i:s.u'));
    }

    public function testEntireRepeatedDateRetainsFirstOccurrence(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('The historical timestamp predates the 32-bit Unix range.');
        }
        // Apia crossed the date line west-to-east in July 1892, repeating July 4.
        // Offsets include historical seconds, so use offset seconds, not format P.
        $clock = new FrozenClock('1892-07-04 12:00:00', 'Pacific/Apia');
        $today = $clock->today();
        self::assertSame('1892-07-04 00:00:00.000000', $today->format('Y-m-d H:i:s.u'));
        self::assertSame(45184, $today->getOffset());
        self::assertSame(172800, $clock->tomorrow()->getTimestamp() - $today->getTimestamp());

        $clock->freeze('1892-07-05 12:00:00');
        self::assertSame($today->getTimestamp(), $clock->yesterday()->getTimestamp());
    }

    public function testExtremelyLargeCalendarDatesUseNativeFallbackWithoutExtrapolatingTransitions(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('This regression requires a timestamp beyond the 32-bit range.');
        }

        $source = new FrozenClock('+1000000000-10-25 12:34:56', 'Europe/Stockholm');
        $live = DateTimeFactory::inTimezone('Europe/Stockholm', $source);
        foreach ([$source, $live] as $calendar) {
            self::assertSame('+1000000000-10-25 00:00:00', $calendar->today()->format('X-m-d H:i:s'));
            self::assertSame('+1000000000-10-26 00:00:00', $calendar->tomorrow()->format('X-m-d H:i:s'));
            self::assertSame('+1000000000-10-24 00:00:00', $calendar->yesterday()->format('X-m-d H:i:s'));
        }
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


    public function testPreEpochGapCrossingMidnightUsesFirstInstantRatherThanNativeNormalization(): void
    {
        // Toronto skipped 23:30 to 00:30 across March 30/31, 1919.
        // Native setTime(00:00) normalizes by one hour to 01:00, but
        // the date actually began at 00:30 local time.
        $zone = 'America/Toronto';
        $source = new FrozenClock('1919-03-31 12:00:00', $zone);
        $live = DateTimeFactory::inTimezone($zone, $source);
        $expected = -1601753400;
        foreach ([$source, $live] as $calendar) {
            $source->freeze('1919-03-31 12:00:00');
            $actual = $calendar->today();
            self::assertSame($expected, $actual->getTimestamp());
            self::assertSame('1919-03-31 00:30:00.000000-04:00', $actual->format('Y-m-d H:i:s.uP'));
            $previous = DateTimeImmutable::createFromTimestamp($expected - 1)->setTimezone($actual->getTimezone());
            self::assertSame('1919-03-30 23:29:59-05:00', $previous->format('Y-m-d H:i:sP'));

            $source->freeze('1919-03-30 12:00:00');
            self::assertSame($expected, $calendar->tomorrow()->getTimestamp());
            $source->freeze('1919-04-01 12:00:00');
            self::assertSame($expected, $calendar->yesterday()->getTimestamp());
        }
        self::assertSame($expected, FrozenClock::atDate(1919, 3, 31, $zone)->now()->getTimestamp());
    }

    public function testRollbackAtMidnightCannotReturnAnInstantInThePreviousDate(): void
    {
        // Nuuk's 2024-10-27 transition at 01:00 UTC rolled the local
        // clock from the nominal midnight back to the previous day.
        // The first actual October 27 instant was 02:00 UTC.
        $zone = 'America/Nuuk';
        $expected = 1729994400;
        $source = new FrozenClock('2024-10-27 12:00:00', $zone);
        $live = DateTimeFactory::inTimezone($zone, $source);

        foreach ([$source, $live] as $calendar) {
            $source->freeze('2024-10-27 12:00:00');
            $first = $calendar->today();
            self::assertSame($expected, $first->getTimestamp());
            self::assertSame('2024-10-27 00:00:00.000000-02:00', $first->format('Y-m-d H:i:s.uP'));
            $previous = DateTimeImmutable::createFromTimestamp($expected - 1)->setTimezone($first->getTimezone());
            self::assertSame('2024-10-26 23:59:59-02:00', $previous->format('Y-m-d H:i:sP'));

            $source->freeze('2024-10-26 12:00:00');
            self::assertSame($expected, $calendar->tomorrow()->getTimestamp());
            $source->freeze('2024-10-28 12:00:00');
            self::assertSame($expected, $calendar->yesterday()->getTimestamp());
        }
        self::assertSame($expected, FrozenClock::atDate(2024, 10, 27, $zone)->now()->getTimestamp());
    }
}
