<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\Trait\CreatesDateTimeImmutable;
use Componenta\Clock\Trait\ResolvesTimezone;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Default implementation of DateTimeFactoryInterface.
 *
 * Provides comprehensive datetime creation with timezone management
 * and full PSR-20 ClockInterface compatibility.
 */
final class DateTimeFactory implements DateTimeFactoryInterface
{
    use ResolvesTimezone, CreatesDateTimeImmutable;

    /**
     * @param DateTimeZone|string|null $timezone Timezone for created datetimes (null = system default)
     *
     * @throws InvalidTimezoneException When timezone string is invalid
     */
    public function __construct(DateTimeZone|string|null $timezone = null)
    {
        if (isset($this->resolvedTimezone)) {
            throw new \LogicException('The datetime factory is already initialized.');
        }
        $this->resolvedTimezone = self::resolveTimezone($timezone);
    }

    public function getTimezone(): DateTimeZone
    {
        return $this->timezone;
    }

    public function withTimezone(DateTimeZone|string $timezone): self
    {
        $resolved = self::resolveTimezone($timezone);

        if ($resolved->getName() === $this->resolvedTimezone->getName()) {
            return $this;
        }

        return new self($resolved);
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->resolvedTimezone);
    }

    public function today(): DateTimeImmutable
    {
        return $this->now()->setTime(0, 0, 0, 0);
    }

    public function tomorrow(): DateTimeImmutable
    {
        return $this->now()->modify('tomorrow');
    }

    public function yesterday(): DateTimeImmutable
    {
        return $this->now()->modify('yesterday');
    }

    public function relative(string $modifier): DateTimeImmutable
    {
        return $this->modifyDateTime($this->now(), $modifier);
    }
}