<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateTimeZone;

/** A timezone-configured source or factory with independent timezone snapshots. */
interface TimezoneAwareInterface
{
    /** A fresh snapshot of the configured timezone. */
    public DateTimeZone $timezone { get; }

    /**
     * Return an equivalent instance in the supplied timezone without mutation.
     * Return the same instance if the resolved timezone name is unchanged.
     *
     * @throws Exception\InvalidTimezoneException For an invalid timezone.
     */
    public function withTimezone(DateTimeZone|string $timezone): static;
}
