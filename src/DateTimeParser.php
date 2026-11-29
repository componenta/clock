<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateMalformedStringException;
use Componenta\Clock\Internal\TimezoneTransitions;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use ValueError;

/**
 * Strict input parsing, separate from the permissive calendar factory.
 * Absolute strings use YYYY-MM-DD and ISO date/time with seconds and
 * optional 1..6 fractional digits and Z or an explicit +/-HH:MM offset.
 * Offset-less wall times are rejected in both DST gaps and overlaps.
 * Named-zone local times require a safely inspectable transition window;
 * fixed offsets and UTC do not require transition queries.
 */
final class DateTimeParser
{
    private function __construct() {}

    public static function tryParseAbsolute(#[\SensitiveParameter] string|DateTimeInterface|int $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }
        if (is_int($value)) {
            return DateTimeImmutable::createFromTimestamp($value)->setTimezone($timezone);
        }

        // Fixed grammar, at most 32 bytes. No implicit trimming or current date.
        if (strlen($value) > 32 || preg_match(
            '/\A(?<date>[0-9]{4}-[0-9]{2}-[0-9]{2})(?:[T ](?<time>[0-9]{2}:[0-9]{2}:[0-9]{2})(?:\.(?<fraction>[0-9]{1,6}))?(?<offset>Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])?)?\z/',
            $value,
            $parts,
            PREG_UNMATCHED_AS_NULL,
        ) !== 1 || str_starts_with($parts['date'], '0000-')) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value, $timezone);
        } catch (DateMalformedStringException|ValueError) {
            return null;
        }
        if (self::hasParseErrors()) {
            return null;
        }

        $wall = $parts['date'] . ' ' . ($parts['time'] ?? '00:00:00') . '.'
            . str_pad($parts['fraction'] ?? '', 6, '0');
        if ($date->format('Y-m-d H:i:s.u') !== $wall) {
            return null;
        }
        if ($parts['offset'] === null && !self::isUnambiguous($date)) {
            return null;
        }

        return $date;
    }

    /**
     * Parse a relative/time-only expression against an explicit reference.
     * Absolute or timezone-changing components are rejected. Calendar
     * arithmetic retains PHP's normalization (e.g. "+1 month").
     */
    public static function tryParseRelative(#[\SensitiveParameter] string $value, DateTimeInterface $reference): ?DateTimeImmutable
    {
        if ($value === '' || trim($value) === '' || str_contains($value, "\0") || is_numeric($value)) {
            return null;
        }
        $parts = date_parse($value);
        if ($parts['warning_count'] !== 0 || $parts['error_count'] !== 0
            || $parts['year'] !== false || $parts['month'] !== false || $parts['day'] !== false
            || $parts['is_localtime']) {
            return null;
        }

        try {
            $date = DateTimeImmutable::createFromInterface($reference)->modify($value);
        } catch (DateMalformedStringException|ValueError) {
            return null;
        }
        return self::hasParseErrors() ? null : $date;
    }

    /** Validate format controls; actual reversibility is checked per input by tryParseFormat(). */
    public static function assertFormat(string $format): void
    {
        self::containsTimestampToken($format);
    }

    /** Validate controls and identify an unescaped absolute Unix timestamp token. */
    private static function containsTimestampToken(string $format): bool
    {
        if ($format === '' || str_contains($format, "\0")) {
            throw new InvalidArgumentException('A non-empty date format is required.');
        }
        $escaped = false;
        $hasTimestamp = false;
        foreach (str_split($format) as $char) {
            if (!$escaped && str_contains('!|+?*#', $char)) {
                throw new InvalidArgumentException('Date format contains a parsing-only control.');
            }
            if (!$escaped && $char === 'U') {
                $hasTimestamp = true;
            }
            $escaped = !$escaped && $char === '\\';
        }
        if ($escaped) {
            throw new InvalidArgumentException('Date format ends with an incomplete escape.');
        }

        return $hasTimestamp;
    }

    /** Exact format round trip with deterministic defaults for unspecified components. */
    public static function tryParseFormat(string $format, #[\SensitiveParameter] string $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        $hasTimestamp = self::containsTimestampToken($format);
        if ($value === '' || str_contains($value, "\0")) {
            return null;
        }
        try {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
        } catch (ValueError) {
            return null;
        }
        if ($date === false || self::hasParseErrors() || $date->format($format) !== $value) {
            return null;
        }
        // Exact round-trip includes the absolute timestamp when U is present.
        // The local representation alone need not identify a unique instant.
        return $hasTimestamp || self::isUnambiguous($date, $format) ? $date : null;
    }

    private static function hasParseErrors(): bool
    {
        // Since PHP 8.2, false means no warnings or errors.
        return DateTimeImmutable::getLastErrors() !== false;
    }

    private static function isUnambiguous(DateTimeImmutable $date, ?string $format = null): bool
    {
        $transitions = TimezoneTransitions::around($date, 172800, 172800);
        if ($transitions === null) {
            return false;
        }
        if (count($transitions) < 2) {
            return true;
        }

        $timestamp = $date->getTimestamp();
        $offset = $date->getOffset();
        $previous = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $next = $transition['offset'];
            $delta = $previous - $next;
            if ($delta > 0) {
                $distance = $timestamp - $transition['ts'];
                if (($offset === $previous && $distance >= -$delta && $distance < 0)
                    || ($offset === $next && $distance >= 0 && $distance < $delta)) {
                    if ($format === null) {
                        return false;
                    }

                    // A named-zone format may also identify the offset or
                    // abbreviation. Compare the other occurrence, including
                    // its microseconds: historical offsets can differ by
                    // seconds yet have the same formatted minute offset.
                    $alternateTimestamp = $offset === $previous ? $timestamp + $delta : $timestamp - $delta;
                    $alternate = DateTimeImmutable::createFromFormat(
                        'U u',
                        sprintf('%d %s', $alternateTimestamp, $date->format('u')),
                    );
                    if ($alternate === false
                        || $alternate->setTimezone($date->getTimezone())->format($format) === $date->format($format)) {
                        return false;
                    }
                }
            }
            $previous = $next;
        }
        return true;
    }
}
