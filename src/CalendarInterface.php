<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Local calendar-day operations using one reading from a clock per call.
 *
 * The beginning of a day is its earliest representable instant, including
 * repeated midnight. A fully skipped date follows native PHP normalization.
 * Outside civil years 1..9999 or the safe native integer timestamp range,
 * native resolution applies.
 */
interface CalendarInterface extends ClockInterface, TimezoneAwareInterface
{
    public function withTimezone(DateTimeZone|string $timezone): self;

    /** Beginning of the current local day, normalized by PHP if midnight is skipped. */
    public function today(): DateTimeImmutable;

    /** Beginning of the next local day, normalized if that midnight or date is skipped. */
    public function tomorrow(): DateTimeImmutable;

    /** Beginning of the preceding local day, normalized under PHP's timezone rules. */
    public function yesterday(): DateTimeImmutable;
}
