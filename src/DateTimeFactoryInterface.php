<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Factory interface for creating DateTimeImmutable instances.
 *
 * Extends the calendar contract to provide comprehensive datetime creation
 * capabilities while maintaining testability through clock abstraction.
 *
 * All implementations MUST behave consistently:
 * - Invalid input MUST throw DateTimeParseException
 * - Timezone MUST be applied to all created instances
 * - Creation methods must not mutate the factory's configuration or input values.
 * Clock reads may consult the retained source. Parsing and formats without complete
 * dates retain PHP's native parsing reference, not the injected clock.
 * NUL bytes in date strings, formats or modifiers are invalid input.
 */
interface DateTimeFactoryInterface extends CalendarInterface
{
    /**
     * Creates a new factory instance with the specified timezone.
     *
     * MUST return the same instance if timezone matches current.
     *
     * @throws Exception\InvalidTimezoneException When timezone string is invalid
     */
    public function withTimezone(DateTimeZone|string $timezone): self;

    /**
     * Creates a datetime from a Unix timestamp.
     *
     * @param int $timestamp Unix timestamp (seconds since epoch), may be negative
     */
    public function fromTimestamp(int $timestamp): DateTimeImmutable;

    /**
     * Creates a datetime from a Unix timestamp with microsecond precision.
     *
     * Accepts a float where the integer part is seconds and the fractional
     * part represents microseconds (e.g., 1234567890.123456).
     *
     * The integral Unix second after rounding must fit the native integer range.
     * Round the nonnegative fractional field to microseconds using PHP round();
     * a carry advances the second. The input retains normal float precision limits.
     *
     * @param float $timestamp Unix timestamp with microsecond precision, may be negative
     * @throws Exception\DateTimeParseException If non-finite or outside the supported range.
     */
    public function fromMicroTimestamp(float $timestamp): DateTimeImmutable;

    /**
     * Creates a datetime from a formatted string.
     *
     * @param string $format DateTime format string (must not be empty)
     * @param string $datetime The datetime string to parse
     *
     * @throws Exception\DateTimeParseException When parsing fails
     */
    public function fromFormat(string $format, string $datetime): DateTimeImmutable;

    /**
     * Parses a datetime string using automatic format detection.
     *
     * Supports ISO 8601, RFC 2822, RFC 3339, and common datetime formats.
     *
     * @param string $datetime The datetime string to parse
     *
     * @throws Exception\DateTimeParseException When parsing fails
     */
    public function parse(string $datetime): DateTimeImmutable;

    /**
     * Creates a datetime from individual components.
     *
     * PHP's datetime handling normalizes overflow values (e.g., month 13
     * becomes January of next year, day 32 becomes next month).
     * The PHPDoc ranges are recommendations for valid dates, not enforced constraints.
     *
     * Note: Due to PHP's normalization behavior, this method rarely throws.
     * Use validation before calling if strict date checking is required.
     *
     * @param int<1, 9999> $year
     * @param int<1, 12> $month
     * @param int<1, 31> $day
     * @param int<0, 23> $hour
     * @param int<0, 59> $minute
     * @param int<0, 59> $second
     * @param int<0, 999999> $microsecond
     *
     * @throws Exception\DateTimeParseException On catastrophic failure (extremely rare)
     */
    public function create(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        int $microsecond = 0,
    ): DateTimeImmutable;

    /**
     * Create an exact local calendar date/time without component normalization.
     *
     * Year 1..9999, valid Gregorian date, hour 0..23, minute/second 0..59,
     * microsecond 0..999999. Reject nonexistent local times (DST gaps).
     * Ambiguous repeated local times use PHP's native timezone resolution.
     *
     * @throws Exception\DateTimeParseException If a component or local time is invalid.
     */
    public function createStrict(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        int $microsecond = 0,
    ): DateTimeImmutable;

    /**
     * Converts any DateTimeInterface to DateTimeImmutable in factory's timezone.
     */
    public function fromInterface(DateTimeInterface $datetime): DateTimeImmutable;

    /**
     * Creates a datetime relative to now using a modifier string.
     *
     * Uses PHP's relative date grammar and rejects parser warnings/errors.
     * Calendar arithmetic follows PHP normalization (e.g. '+1 month').
     * The result is always converted to the configured timezone.
     *
     * @param string $modifier A relative datetime modifier (e.g., '+1 day', 'next monday')
     *
     * @throws Exception\DateTimeParseException When modifier is invalid
     *
     * @see https://www.php.net/manual/en/datetime.formats.relative.php
     */
    public function relative(string $modifier): DateTimeImmutable;
}