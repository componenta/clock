<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\UtcDateTimeCodec;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UtcDateTimeCodecTest extends TestCase
{
    public function testFormatConvertsTheInstantToUtcAndKeepsMicroseconds(): void
    {
        $instant = new DateTimeImmutable('2032-03-01T04:05:06.123456+05:30');

        self::assertSame('Y-m-d H:i:s.u', UtcDateTimeCodec::FORMAT);
        self::assertSame('2032-02-29 22:35:06.123456', UtcDateTimeCodec::format($instant));
    }

    /** @return iterable<string, array{string, string}> */
    public static function expandedDates(): iterable
    {
        yield 'five-digit year' => ['+10000-01-01T00:00:00.123456+00:00', '10000-01-01 00:00:00.123456'];
        yield 'negative year' => ['-0001-01-01T00:00:00.123456+00:00', '-0001-01-01 00:00:00.123456'];
        yield 'UTC crosses into a five-digit year' => ['9999-12-31T23:59:59.999999-01:00', '10000-01-01 00:59:59.999999'];
    }

    #[DataProvider('expandedDates')]
    public function testExpandedYearsRoundTrip(string $input, string $stored): void
    {
        $instant = new DateTimeImmutable($input);
        self::assertSame($stored, UtcDateTimeCodec::format($instant));

        $decoded = UtcDateTimeCodec::parse($stored);
        self::assertInstanceOf(DateTimeImmutable::class, $decoded);
        self::assertSame($instant->format('U.u'), $decoded->format('U.u'));
        self::assertSame('UTC', $decoded->getTimezone()->getName());
    }

    /** @return iterable<string, array{string, string}> */
    public static function persistedDates(): iterable
    {
        yield 'microseconds' => ['2032-02-29 10:11:12.123456', '2032-02-29 10:11:12.123456 UTC'];
        yield 'short fraction' => ['2032-02-29 10:11:12.12', '2032-02-29 10:11:12.120000 UTC'];
        yield 'whole seconds' => ['2032-02-29 10:11:12', '2032-02-29 10:11:12.000000 UTC'];
    }

    #[DataProvider('persistedDates')]
    public function testParseUsesUtcAndAcceptsStoredFractionalAndWholeSeconds(string $input, string $expected): void
    {
        $defaultTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $date = UtcDateTimeCodec::parse($input);
        } finally {
            date_default_timezone_set($defaultTimezone);
        }

        self::assertInstanceOf(DateTimeImmutable::class, $date);
        self::assertSame($expected, $date->format('Y-m-d H:i:s.u e'));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidDates(): iterable
    {
        yield 'invalid calendar date' => ['2031-02-29 10:11:12'];
        yield 'overflowing hour with microseconds' => ['2032-02-29 24:00:00.000000'];
        yield 'unexpected timezone suffix' => ['2032-02-29 10:11:12 UTC'];
    }

    #[DataProvider('invalidDates')]
    public function testParseReturnsNullForInvalidPersistedDates(string $input): void
    {
        self::assertNull(UtcDateTimeCodec::parse($input));
    }

    public function testParsePreservesValueErrorForANullByte(): void
    {
        $this->expectException(\ValueError::class);

        UtcDateTimeCodec::parse("2032-02-29 10:11:12\0");
    }
}
