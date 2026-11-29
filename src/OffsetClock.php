<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A wall-clock decorator applying a signed calendar interval in the source
 * timezone. Unlike a monotonic deadline, calendar offsets can cross DST.
 */
final readonly class OffsetClock implements ClockInterface
{
    private DateInterval $offset;

    /**
     * Retains the clock as a live dependency and owns a snapshot of the interval.
     */
    public function __construct(private ClockInterface $clock, DateInterval $offset)
    {
        $this->offset = clone $offset;
    }

    /**
     * Read the source once, preserve its timezone, and apply the captured interval.
     * Source and native date-arithmetic failures propagate.
     */
    public function now(): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromInterface($this->clock->now());

        return $instant->add($this->offset);
    }
}
