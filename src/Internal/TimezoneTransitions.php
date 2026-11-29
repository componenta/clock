<?php

declare(strict_types=1);

namespace Componenta\Clock\Internal;

use DateRangeError;
use DateTimeImmutable;

/** @internal Bounded timezone transition queries. */
final class TimezoneTransitions
{
    private function __construct() {}

    /**
     * Return transitions for the requested window; [] for fixed offsets or UTC.
     * Null means that the transition window cannot safely be inspected.
     *
     * PHP can extrapolate an arbitrarily large number of future DST transitions
     * even for a short query window. Bound named-zone queries to civil years
     * 1..9999 and avoid clipping the window at the native integer boundary.
     *
     * @return list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|null
     */
    public static function around(DateTimeImmutable $date, int $before, int $after): ?array
    {
        $timezone = $date->getTimezone();
        if ($timezone->getLocation() === false || $timezone->getName() === 'UTC') {
            return [];
        }

        $year = (int) $date->format('Y');
        if ($year < 1 || $year > 9999) {
            return null;
        }

        try {
            $timestamp = $date->getTimestamp();
        } catch (DateRangeError) {
            return null;
        }

        if ($timestamp < PHP_INT_MIN + $before || $timestamp > PHP_INT_MAX - $after) {
            return null;
        }

        $transitions = $timezone->getTransitions($timestamp - $before, $timestamp + $after);

        return $transitions === false ? [] : $transitions;
    }
}
