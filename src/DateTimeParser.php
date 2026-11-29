<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateMalformedStringException;
use DateRangeError;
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
        ) !== 1 || (int) substr($parts['date'], 0, 4) === 0) {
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
        if ($parts['offset'] === null && self::isAmbiguous($date)) {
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

    /** Formats must be reversible output formats, without parser-only controls. */
    public static function assertFormat(string $format): void
    {
        if ($format === '' || str_contains($format, "\0")) {
            throw new InvalidArgumentException('A non-empty date format is required.');
        }
        $escaped = false;
        foreach (str_split($format) as $char) {
            if (!$escaped && str_contains('!|+?*#', $char)) {
                throw new InvalidArgumentException('Date format contains a parsing-only control.');
            }
            $escaped = !$escaped && $char === '\\';
        }
        if ($escaped) {
            throw new InvalidArgumentException('Date format ends with an incomplete escape.');
        }
    }

    /** Exact format round trip with deterministic defaults for unspecified components. */
    public static function tryParseFormat(string $format, #[\SensitiveParameter] string $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        self::assertFormat($format);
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
        try {
            return self::isAmbiguous($date) ? null : $date;
        } catch (DateRangeError) {
            return null;
        }
    }

    private static function hasParseErrors(): bool
    {
        $errors = DateTimeImmutable::getLastErrors();
        return $errors !== false && ($errors['warning_count'] !== 0 || $errors['error_count'] !== 0);
    }

    private static function isAmbiguous(DateTimeImmutable $date): bool
    {
        $timestamp = $date->getTimestamp();
        $start = $timestamp < PHP_INT_MIN + 172800 ? PHP_INT_MIN : $timestamp - 172800;
        $end = $timestamp > PHP_INT_MAX - 172800 ? PHP_INT_MAX : $timestamp + 172800;
        $transitions = $date->getTimezone()->getTransitions($start, $end);
        if ($transitions === false || count($transitions) < 2) {
            return false;
        }

        $offset = $date->getOffset();
        $previous = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $next = $transition['offset'];
            $delta = $previous - $next;
            if ($delta > 0) {
                $distance = $timestamp - $transition['ts'];
                if (($offset === $previous && $distance >= -$delta && $distance < 0)
                    || ($offset === $next && $distance >= 0 && $distance < $delta)) {
                    return true;
                }
            }
            $previous = $next;
        }
        return false;
    }
}
