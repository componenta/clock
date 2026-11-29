<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeParser;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateTimeParserContractTest extends TestCase
{
    /**
     * Independent transition fixtures: the UTC instant of the change and the
     * offsets immediately before/after it. The expected local gap/overlap
     * is derived from these values, not the parser or its transition helper.
     */
    public static function transitions(): iterable
    {
        yield 'Stockholm one-hour gap' => ['Europe/Stockholm', 1774746000, 3600, 7200];
        yield 'Stockholm one-hour overlap' => ['Europe/Stockholm', 1792890000, 7200, 3600];
        yield 'Lord Howe half-hour overlap' => ['Australia/Lord_Howe', 1775314800, 39600, 37800];
        yield 'Lord Howe half-hour gap' => ['Australia/Lord_Howe', 1791041400, 37800, 39600];
        yield 'Kathmandu quarter-hour gap' => ['Asia/Kathmandu', 504901800, 19800, 20700];
        yield 'Monrovia seconds-level gap' => ['Africa/Monrovia', 63593070, -2670, 0];
        yield 'Apia skipped date' => ['Pacific/Apia', 1325239200, -36000, 50400];
        // Historical transition, not the cancelled November 2026 change (IANA tzdb 2026f).
        yield 'Havana repeated midnight' => ['America/Havana', 1762059600, -14400, -18000];
    }

    #[DataProvider('transitions')]
    public function testTransitionIntervalsAreHalfOpenAndExplicitOffsetsIdentifyInstants(
        string $zone,
        int $transition,
        int $before,
        int $after,
    ): void {
        $timezone = new DateTimeZone($zone);
        $lower = $transition + min($before, $after);
        $upper = $transition + max($before, $after);

        foreach ([$lower - 1, $lower, $lower + 1, $lower + intdiv($upper - $lower, 2), $upper - 1, $upper, $upper + 1] as $wall) {
            $text = gmdate('Y-m-d H:i:s', $wall) . '.654321';
            $absolute = DateTimeParser::tryParseAbsolute($text, $timezone);
            $formatted = DateTimeParser::tryParseFormat('Y-m-d H:i:s.u', $text, $timezone);

            if ($wall >= $lower && $wall < $upper) {
                self::assertNull($absolute, "$zone $text");
                self::assertNull($formatted, "$zone $text");
            } else {
                $expected = $wall - ($wall < $lower ? $before : $after);
                foreach ([$absolute, $formatted] as $parsed) {
                    self::assertInstanceOf(DateTimeImmutable::class, $parsed, "$zone $text");
                    self::assertSame($expected, $parsed->getTimestamp(), "$zone $text");
                    self::assertSame('654321', $parsed->format('u'));
                    self::assertSame($zone, $parsed->getTimezone()->getName());
                }
            }

            // Explicit offsets are absolute instants, independent of the
            // supplied fallback zone. The wire grammar has minute precision.
            foreach ([$before, $after] as $offset) {
                if ($offset % 60 !== 0) {
                    continue;
                }
                $suffix = sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60));
                $explicit = DateTimeParser::tryParseAbsolute($text . $suffix, $timezone);
                self::assertInstanceOf(DateTimeImmutable::class, $explicit);
                self::assertSame($wall - $offset, $explicit->getTimestamp());
                self::assertSame($offset, $explicit->getOffset());
                self::assertSame('654321', $explicit->format('u'));
            }
        }
    }

    public function testAbsoluteFractionsAndExplicitOffsetAndObjectOwnership(): void
    {
        $fallback = new DateTimeZone('Asia/Tokyo');
        foreach (['1', '12', '123', '1234', '12345', '123456'] as $fraction) {
            $value = '2024-02-29T12:34:56.' . $fraction . '+02:30';
            $result = DateTimeParser::tryParseAbsolute($value, $fallback);
            self::assertInstanceOf(DateTimeImmutable::class, $result);
            self::assertSame('2024-02-29 12:34:56+02:30', $result->format('Y-m-d H:i:sP'));
            self::assertSame(str_pad($fraction, 6, '0'), $result->format('u'));
            self::assertSame(9000, $result->getOffset());
        }

        foreach (['0001-01-01', '9999-12-31'] as $date) {
            self::assertSame($date, DateTimeParser::tryParseAbsolute($date, new DateTimeZone('UTC'))?->format('Y-m-d'));
        }

        $mutable = new DateTime('2024-02-29T12:34:56.123456+02:30');
        $copy = DateTimeParser::tryParseAbsolute($mutable, $fallback);
        self::assertInstanceOf(DateTimeImmutable::class, $copy);
        $mutable->modify('+1 day');
        self::assertSame('2024-02-29 12:34:56.123456+02:30', $copy->format('Y-m-d H:i:s.uP'));
        self::assertSame('Asia/Tokyo', DateTimeParser::tryParseAbsolute(0, $fallback)?->getTimezone()->getName());
    }

    public function testRelativeGrammarRejectsAbsoluteComponentsAndRetainsReferenceTimezone(): void
    {
        $reference = new DateTime('2026-03-28 12:34:56.123456', new DateTimeZone('Europe/Stockholm'));
        foreach (['', ' ', "\t", "\0", "tomorrow\0", '12', '1e3', '2026-03-29', 'March 29', '2026', '@0', '+1 day UTC', '24:00', 'not-a-date'] as $value) {
            self::assertNull(DateTimeParser::tryParseRelative($value, $reference), $value);
        }
        $actual = DateTimeParser::tryParseRelative('+1 day', $reference);
        self::assertInstanceOf(DateTimeImmutable::class, $actual);
        self::assertSame('2026-03-29 12:34:56.123456+02:00', $actual->format('Y-m-d H:i:s.uP'));
        self::assertSame(23 * 3600, $actual->getTimestamp() - $reference->getTimestamp());
        self::assertSame('Europe/Stockholm', $actual->getTimezone()->getName());
        self::assertSame('2026-03-28 12:34:56.123456+01:00', $reference->format('Y-m-d H:i:s.uP'));
        self::assertSame('2026-03-28 12:30:00', DateTimeParser::tryParseRelative('12:30', $reference)?->format('Y-m-d H:i:s'));
    }

    public static function invalidFormats(): iterable
    {
        foreach (['', "Y-m-d\0", 'Y-m-d\\', 'Y-m-d!', 'Y-m-d|', 'Y-m-d+', 'Y-m-d?', 'Y-m-d*', 'Y-m-d#', 'Y-m-d\\\\!'] as $format) {
            yield [$format];
        }
    }

    #[DataProvider('invalidFormats')]
    public function testInvalidFormatControlsAreConfigurationErrors(string $format): void
    {
        $this->expectException(InvalidArgumentException::class);
        DateTimeParser::assertFormat($format);
    }

    public function testEscapedFormatControlsRoundTripAsLiterals(): void
    {
        $zone = new DateTimeZone('UTC');
        foreach (['!', '|', '+', '?', '*', '#', '\\'] as $literal) {
            $format = 'Y-m-d\\' . $literal;
            $value = '2024-02-29' . $literal;
            DateTimeParser::assertFormat($format);
            $actual = DateTimeParser::tryParseFormat($format, $value, $zone);
            self::assertInstanceOf(DateTimeImmutable::class, $actual);
            self::assertSame($value, $actual->format($format));
            self::assertSame('2024-02-29 00:00:00.000000', $actual->format('Y-m-d H:i:s.u'));
            self::assertNull(DateTimeParser::tryParseFormat($format, $value . 'x', $zone));
        }
        foreach (['', '2024-2-29', "2024-02-29\0", '2024-02-29 ', '2024-02-29x'] as $invalid) {
            self::assertNull(DateTimeParser::tryParseFormat('Y-m-d', $invalid, $zone));
        }
    }

    public function testIncompleteFormatUsesEpochDefaultsRegardlessOfProcessTimezone(): void
    {
        $original = date_default_timezone_get();
        try {
            foreach (['America/New_York', 'Asia/Tokyo'] as $default) {
                date_default_timezone_set($default);
                $result = DateTimeParser::tryParseFormat('H:i:s.u', '12:34:56.123456', new DateTimeZone('Europe/Stockholm'));
                self::assertInstanceOf(DateTimeImmutable::class, $result);
                self::assertSame('1970-01-01 12:34:56.123456+01:00', $result->format('Y-m-d H:i:s.uP'));
            }
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testLeapCenturyRulesAndRecoveryAfterInvalidInput(): void
    {
        $zone = new DateTimeZone('UTC');
        foreach (['0000-01-01', '1900-02-29', '2100-02-29', '2026-04-31'] as $invalid) {
            self::assertNull(DateTimeParser::tryParseAbsolute($invalid, $zone));
            self::assertSame('2000-02-29', DateTimeParser::tryParseAbsolute('2000-02-29', $zone)?->format('Y-m-d'));
        }
        self::assertSame('1000-01-01', DateTimeParser::tryParseAbsolute('1000-01-01', $zone)?->format('Y-m-d'));
        self::assertSame('1000-01-01', DateTimeParser::tryParseAbsolute('1000-01-01T00:00:00Z', $zone)?->format('Y-m-d'));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d', '1900-02-29', $zone));
        self::assertSame('2000-02-29', DateTimeParser::tryParseFormat('Y-m-d', '2000-02-29', $zone)?->format('Y-m-d'));
        $reference = new DateTimeImmutable('2030-01-01T12:34:56.123456Z');
        self::assertNull(DateTimeParser::tryParseRelative('24:00', $reference));
        self::assertSame('2030-01-02 12:34:56.123456', DateTimeParser::tryParseRelative('+1 day', $reference)?->format('Y-m-d H:i:s.u'));
    }

    public function testRepeatedWholeCalendarDateIsAmbiguousForLocalInputs(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('Historical date is outside the 32-bit timestamp range.');
        }

        // Apia repeated the whole of July 4, 1892. The clock offsets were
        // +12:33:04 and -11:26:56; no offset-less time on that date is unique.
        $zone = new DateTimeZone('Pacific/Apia');
        foreach (['00:00:00', '00:00:01', '12:34:56', '23:59:59'] as $time) {
            $text = '1892-07-04 ' . $time;
            self::assertNull(DateTimeParser::tryParseAbsolute($text, $zone));
            self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s', $text, $zone));
        }

        foreach (['1892-07-03 23:59:59', '1892-07-05 00:00:00'] as $text) {
            $actual = DateTimeParser::tryParseAbsolute($text, $zone);
            self::assertInstanceOf(DateTimeImmutable::class, $actual);
            self::assertSame($text, $actual->format('Y-m-d H:i:s'));
        }
    }


    public function testExplicitUnixTimestampInFormatDisambiguatesNamedZoneOverlap(): void
    {
        $zone = new DateTimeZone('UTC');
        // London's second 01:30 during the overlap is at 01:30 UTC.
        // This combination round-trips in native PHP.
        $actual = DateTimeParser::tryParseFormat('U e', '1792891800 Europe/London', $zone);
        self::assertInstanceOf(DateTimeImmutable::class, $actual);
        self::assertSame(1792891800, $actual->getTimestamp());
        self::assertSame('2026-10-25 01:30:00+00:00', $actual->format('Y-m-d H:i:sP'));
        self::assertSame('Europe/London', $actual->getTimezone()->getName());

        // A non-round-tripping combination remains invalid. A literal U
        // does not identify an instant, and offset-less local input is ambiguous.
        self::assertNull(DateTimeParser::tryParseFormat('U e', '1792888200 Europe/London', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s \U e', '2026-10-25 01:30:00 U Europe/London', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s e', '2026-10-25 01:30:00 Europe/London', $zone));
        self::assertSame(1792891800, DateTimeParser::tryParseFormat('U', '1792891800', $zone)?->getTimestamp());
        self::assertSame(1792895400, DateTimeParser::tryParseFormat('Y-m-d H:i:s e', '2026-10-25 02:30:00 Europe/London', $zone)?->getTimestamp());
    }


    public function testFormattedOverlapCanBeDisambiguatedByActualOffsetOrAbbreviation(): void
    {
        $zone = new DateTimeZone('UTC');
        // Native parsing chooses the later occurrence in London and the
        // earlier occurrence in New York when EDT is parsed.
        $cases = [
            ['Y-m-d H:i:s.u P e', '2026-10-25 01:30:00.654321 +00:00 Europe/London', 1792891800, 0, 'Europe/London'],
            ['Y-m-d H:i:s.u O e', '2026-10-25 01:30:00.654321 +0000 Europe/London', 1792891800, 0, 'Europe/London'],
            ['Y-m-d H:i:s.u T e', '2026-10-25 01:30:00.654321 GMT Europe/London', 1792891800, 0, 'Europe/London'],
            ['Y-m-d H:i:s.u T e', '2025-11-02 01:30:00.654321 EDT America/New_York', 1762061400, -14400, 'America/New_York'],
            ['Y-m-d H:i:s.u P e', '2026-04-05 01:45:00.654321 +10:30 Australia/Lord_Howe', 1775315700, 37800, 'Australia/Lord_Howe'],
        ];
        foreach ($cases as [$format, $value, $timestamp, $offset, $timezone]) {
            $actual = DateTimeParser::tryParseFormat($format, $value, $zone);
            self::assertInstanceOf(DateTimeImmutable::class, $actual);
            self::assertSame($timestamp, $actual->getTimestamp());
            self::assertSame('654321', $actual->format('u'));
            self::assertSame($offset, $actual->getOffset());
            self::assertSame($timezone, $actual->getTimezone()->getName());
        }

        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s.u e', '2026-10-25 01:30:00.654321 Europe/London', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s.u \P e', '2026-10-25 01:30:00.654321 P Europe/London', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s.u P e', '2026-10-25 01:30:00.654321 +03:00 Europe/London', $zone));
    }

    public function testMinuteOffsetCannotDisambiguateHistoricalSecondsLevelOverlap(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::markTestSkipped('Historical date is outside the 32-bit timestamp range.');
        }

        // Stockholm moved from +01:00:14 to +01:00 on 1899-12-31.
        // P cannot distinguish the two occurrences of 23:59:50.
        $zone = new DateTimeZone('UTC');
        $format = 'Y-m-d H:i:s.u P e';
        $value = '1899-12-31 23:59:50.654321 +01:00 Europe/Stockholm';
        self::assertNull(DateTimeParser::tryParseFormat($format, $value, $zone));
    }


    public function testExplicitTimestampDoesNotRequireAnInspectableNamedZoneWindow(): void
    {
        $zone = new DateTimeZone('Europe/London');
        // Named-zone local parsing cannot inspect years beyond 9999 or
        // incomplete transition windows at the 32-bit timestamp boundary.
        $timestamps = PHP_INT_SIZE === 8 ? [253402300800] : [PHP_INT_MIN, PHP_INT_MAX];
        foreach ($timestamps as $timestamp) {
            $value = $timestamp . ' Europe/London';
            $actual = DateTimeParser::tryParseFormat('U e', $value, $zone);
            self::assertInstanceOf(DateTimeImmutable::class, $actual);
            self::assertSame($timestamp, $actual->getTimestamp());
            self::assertSame('Europe/London', $actual->getTimezone()->getName());
            self::assertSame($value, $actual->format('U e'));
        }
    }

    public function testNamedZoneWindowAtNativeIntegerLimits(): void
    {
        if (PHP_INT_SIZE !== 4) {
            self::markTestSkipped('Civil years 1–9999 fit in the 64-bit timestamp range.');
        }

        $zone = new DateTimeZone('Europe/London');
        foreach ([PHP_INT_MIN + 172800, PHP_INT_MAX - 172800] as $timestamp) {
            $date = DateTimeImmutable::createFromTimestamp($timestamp)->setTimezone($zone);
            $value = $date->format('Y-m-d H:i:s');
            self::assertSame($timestamp, DateTimeParser::tryParseAbsolute($value, $zone)?->getTimestamp());
            self::assertSame($timestamp, DateTimeParser::tryParseFormat('Y-m-d H:i:s', $value, $zone)?->getTimestamp());
        }

        foreach ([PHP_INT_MIN + 172799, PHP_INT_MAX - 172799] as $timestamp) {
            $date = DateTimeImmutable::createFromTimestamp($timestamp)->setTimezone($zone);
            $value = $date->format('Y-m-d H:i:s');
            self::assertNull(DateTimeParser::tryParseAbsolute($value, $zone));
            self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i:s', $value, $zone));
            // The same absolute instant can still be parsed with an explicit
            // fixed offset, which needs no named-zone transition inspection.
            self::assertSame($timestamp, DateTimeParser::tryParseAbsolute($date->format('Y-m-d H:i:sP'), $zone)?->getTimestamp());
        }
    }
}
