<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Trait\ResolvesTimezone;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/** Native wall clock. Defaults to UTC; null selects the PHP default timezone. */
final class Clock implements ClockInterface, TimezoneAwareInterface
{
    use ResolvesTimezone;

    private readonly DateTimeZone $resolvedTimezone;

    public DateTimeZone $timezone {
        get => clone $this->resolvedTimezone;
    }

    /** @throws Exception\InvalidTimezoneException For an invalid timezone. */
    public function __construct(DateTimeZone|string|null $timezone = 'UTC')
    {
        // @phpstan-ignore property.uninitializedReadonly (isset safely checks for an explicit second constructor call.)
        if (isset($this->resolvedTimezone)) {
            throw new \LogicException('The clock is already initialized.');
        }

        $this->resolvedTimezone = self::resolveTimezone($timezone);
    }

    public static function utc(): self
    {
        return new self('UTC');
    }

    public static function local(): self
    {
        return new self(null);
    }

    public static function inTimezone(DateTimeZone|string $timezone): self
    {
        return new self($timezone);
    }

    public function withTimezone(DateTimeZone|string $timezone): static
    {
        $resolved = self::resolveTimezone($timezone);

        return $resolved->getName() === $this->resolvedTimezone->getName()
            ? $this
            : new self($resolved);
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->resolvedTimezone);
    }
}
