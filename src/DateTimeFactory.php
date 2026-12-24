<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\Internal\CalendarDay;
use Componenta\Clock\Trait\CreatesDateTimeImmutable;
use Componenta\Clock\Trait\ResolvesTimezone;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Default implementation of DateTimeFactoryInterface.
 *
 * Provides comprehensive datetime creation with timezone management
 * and full PSR-20 ClockInterface compatibility.
 */
final class DateTimeFactory implements DateTimeFactoryInterface
{
    use ResolvesTimezone, CreatesDateTimeImmutable;

    private readonly ClockInterface $clock;

    /**
     * @param DateTimeZone|string|null $timezone Timezone for created datetimes (null = system default)
     *
     * @param ClockInterface $clock Retained source for now and calendar-relative operations
     *
     * @throws InvalidTimezoneException When timezone string is invalid
     */
    public function __construct(
        DateTimeZone|string|null $timezone = null,
        ClockInterface $clock = new Clock(),
    ) {
        if (isset($this->resolvedTimezone)) {
            throw new \LogicException('The datetime factory is already initialized.');
        }
        $this->resolvedTimezone = self::resolveTimezone($timezone);
        $this->clock = $clock;
    }

    public static function utc(ClockInterface $clock = new Clock()): self
    {
        return new self('UTC', $clock);
    }

    public static function local(ClockInterface $clock = new Clock()): self
    {
        return new self(null, $clock);
    }

    public static function inTimezone(DateTimeZone|string $timezone, ClockInterface $clock = new Clock()): self
    {
        return new self($timezone, $clock);
    }

    public function getTimezone(): DateTimeZone
    {
        return $this->timezone;
    }

    public function withTimezone(DateTimeZone|string $timezone): static
    {
        $resolved = self::resolveTimezone($timezone);

        if ($resolved->getName() === $this->resolvedTimezone->getName()) {
            return $this;
        }

        return new self($resolved, $this->clock);
    }

    public function now(): DateTimeImmutable
    {
        return $this->fromInterface($this->clock->now());
    }

    public function today(): DateTimeImmutable
    {
        return CalendarDay::start($this->now()->setTime(0, 0, 0, 0));
    }

    public function tomorrow(): DateTimeImmutable
    {
        return CalendarDay::start($this->now()->modify('tomorrow'));
    }

    public function yesterday(): DateTimeImmutable
    {
        return CalendarDay::start($this->now()->modify('yesterday'));
    }

    public function relative(string $modifier): DateTimeImmutable
    {
        return $this->modifyDateTime($this->now(), $modifier);
    }
}
