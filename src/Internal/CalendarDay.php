<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

use DateRangeError;
use DateTimeImmutable;

/** @internal Resolves a native calendar-day candidate to the first instant of its local date. */
final class CalendarDay
{
    private const int LOOKBACK_SECONDS = 172800;
    private const int TIMESTAMP_MARGIN = 259200;

    private function __construct() {}

    public static function start(DateTimeImmutable $candidate): DateTimeImmutable
    {
        $timezone = $candidate->getTimezone();
        try {
            $timestamp = $candidate->getTimestamp();
        } catch (DateRangeError) {
            // DateTime supports dates outside the native integer timestamp range.
            return $candidate;
        }

        if ($timestamp < PHP_INT_MIN + self::TIMESTAMP_MARGIN || $timestamp > PHP_INT_MAX - self::TIMESTAMP_MARGIN) {
            return $candidate;
        }

        // Each interval returned by getTransitions has a constant UTC offset.
        // The window covers repeated dates (including historical date-line changes)
        // and midnight gaps; fixed-offset/abbreviation zones have no transitions.
        $transitions = TimezoneTransitions::around($candidate, self::LOOKBACK_SECONDS, 1);
        if ($transitions === null || count($transitions) < 2) {
            return $candidate;
        }

        // Translate the instant to nominal local seconds. Floor modulo also
        // handles pre-epoch dates, unlike PHP's signed remainder alone.
        $local = $timestamp + $candidate->getOffset();
        $midnight = $local - (($local % 86400 + 86400) % 86400);
        foreach ($transitions as $index => $transition) {
            $start = max($transition['ts'], $midnight - $transition['offset']);
            $end = $transitions[$index + 1]['ts'] ?? $timestamp + 1;
            if ($start < $end && $start < $midnight + 86400 - $transition['offset']) {
                return DateTimeImmutable::createFromTimestamp($start)->setTimezone($timezone);
            }
        }

        return $candidate;
    }
}
