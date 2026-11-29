<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeParser;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateTimeParserTest extends TestCase
{
    #[DataProvider('invalidAbsolute')]
    public function testRejectsInvalidAndAmbiguousAbsoluteInput(string $value): void
    {
        self::assertNull(DateTimeParser::tryParseAbsolute($value, new DateTimeZone('Europe/Stockholm')));
    }

    public static function invalidAbsolute(): iterable
    {
        foreach ([
            '', ' 2024-01-01', '0000-01-01', '2025-02-29',
            '2024-02-30 12:00:00', '2024-01-01T24:00:00Z',
            '2024-01-01T12:60:00Z', '2024-01-01T12:00:60Z',
            '2024-01-01T12:00:00+24:00', '2024-01-01T12:00:00.1234567Z',
            '2026-03-29T02:30:00', '2026-10-25T02:30:00',
            '2024-01-01 tomorrow', 'next monday', '12345', "2024-01-01\0",
        ] as $value) {
            yield [$value];
        }
    }

    public function testExplicitOffsetDisambiguatesAndFractionsAreNotDiscarded(): void
    {
        $zone = new DateTimeZone('Europe/Stockholm');
        $early = DateTimeParser::tryParseAbsolute('2026-10-25T02:30:00.123456+02:00', $zone);
        $late = DateTimeParser::tryParseAbsolute('2026-10-25T02:30:00.123457+01:00', $zone);
        self::assertInstanceOf(DateTimeImmutable::class, $early);
        self::assertInstanceOf(DateTimeImmutable::class, $late);
        self::assertSame('123456', $early->format('u'));
        self::assertSame('123457', $late->format('u'));
        self::assertLessThan($late, $early);
        self::assertSame('2024-02-29 00:00:00', DateTimeParser::tryParseAbsolute('2024-02-29', $zone)?->format('Y-m-d H:i:s'));
        self::assertSame(-1, DateTimeParser::tryParseAbsolute(-1, $zone)?->getTimestamp());
    }

    public function testRelativeReferenceIsExplicitAndInvalidAbsoluteDoesNotFallThrough(): void
    {
        $now = new DateTimeImmutable('2030-01-02T13:14:15.123456Z');
        self::assertSame('2030-01-03 00:00:00', DateTimeParser::tryParseRelative('tomorrow', $now)?->format('Y-m-d H:i:s'));
        self::assertSame('2030-01-03 13:14:15.123456', DateTimeParser::tryParseRelative('+1 day', $now)?->format('Y-m-d H:i:s.u'));
        self::assertNull(DateTimeParser::tryParseRelative('2024-02-30', $now));
        self::assertNull(DateTimeParser::tryParseRelative('2024-01-01 +1 day', $now));
        self::assertNull(DateTimeParser::tryParseRelative('tomorrow UTC', $now));
    }

    public function testNativeTimestampAndExplicitOffsetsDoNotRequireTransitionQueries(): void
    {
        $utc = new DateTimeZone('UTC');
        $stockholm = new DateTimeZone('Europe/Stockholm');
        foreach ([PHP_INT_MIN, PHP_INT_MAX] as $timestamp) {
            self::assertSame($timestamp, DateTimeParser::tryParseAbsolute($timestamp, $stockholm)?->getTimestamp());
            self::assertSame($timestamp, DateTimeParser::tryParseFormat('U', (string) $timestamp, $utc)?->getTimestamp());
        }

        self::assertSame('0001-01-01 00:00:00', DateTimeParser::tryParseAbsolute('0001-01-01', $utc)?->format('Y-m-d H:i:s'));
        self::assertSame('9999-12-31 23:59:59+02:00', DateTimeParser::tryParseAbsolute('9999-12-31T23:59:59+02:00', $stockholm)?->format('Y-m-d H:i:sP'));
        self::assertSame('0001-01-01', DateTimeParser::tryParseFormat('Y-m-d', '0001-01-01', new DateTimeZone('+01:00'))?->format('Y-m-d'));

        if (PHP_INT_SIZE === 4) {
            self::assertNull(DateTimeParser::tryParseAbsolute('0001-01-01', $stockholm));
            self::assertNull(DateTimeParser::tryParseFormat('Y-m-d', '9999-12-31', $stockholm));
        } else {
            self::assertNotNull(DateTimeParser::tryParseAbsolute('0001-01-01', $stockholm));
            self::assertNotNull(DateTimeParser::tryParseFormat('Y-m-d', '9999-12-31', $stockholm));
        }
    }

    public function testNamedZoneParsingRejectsUnboundedFutureTransitionQueries(): void
    {
        $format = 'X-m-d H:i:s e';
        $input = '+1000000000-10-25 12:00:00 Europe/Stockholm';
        self::assertNull(DateTimeParser::tryParseFormat($format, $input, new DateTimeZone('UTC')));

        $format = 'X-m-d H:i:s P';
        $input = '+1000000000-10-25 12:00:00 +02:00';
        self::assertSame($input, DateTimeParser::tryParseFormat($format, $input, new DateTimeZone('UTC'))?->format($format));
    }

    public function testFormattedParsingHasDeterministicDefaultsAndRejectsNormalization(): void
    {
        $zone = new DateTimeZone('Europe/Stockholm');
        self::assertSame('1970-01-01 12:34:00', DateTimeParser::tryParseFormat('H:i', '12:34', $zone)?->format('Y-m-d H:i:s'));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d', '2025-02-29', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i', '2026-03-29 02:30', $zone));
        self::assertNull(DateTimeParser::tryParseFormat('Y-m-d H:i', '2026-10-25 02:30', $zone));
        self::assertNotNull(DateTimeParser::tryParseFormat('Y-m-d H:i P', '2026-10-25 02:30 +01:00', $zone));
        $this->expectException(InvalidArgumentException::class);
        DateTimeParser::tryParseFormat('!Y-m-d', '2024-01-01', $zone);
    }
}
