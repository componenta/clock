<?php

declare(strict_types=1);

namespace Componenta\Clock;

use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\Internal\CalendarDay;
use Componenta\Clock\Trait\CreatesDateTimeImmutable;
use Componenta\Clock\Trait\ResolvesTimezone;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Psr\Clock\ClockInterface;

/**
 * A frozen datetime factory for testing purposes.
 *
 * Returns a fixed datetime from now() and all related methods,
 * allowing deterministic testing of time-dependent code.
 *
 * Behavior is intentionally identical to DateTimeFactory for all methods
 * except now(), today(), tomorrow(), yesterday(), and relative() which
 * use the frozen time as their reference point.
 */
final class FrozenClock implements DateTimeFactoryInterface
{
    use ResolvesTimezone, CreatesDateTimeImmutable;

    private DateTimeImmutable $frozenAt;

    /** A snapshot of the frozen instant, independent of caller mutations. */
    public DateTimeImmutable $frozen {
        get => clone $this->frozenAt;
    }

    /**
     * @param DateTimeInterface|string|int $frozenAt Initial frozen time
     * @param DateTimeZone|string|null $timezone Timezone (null = system default)
     *
     * @throws InvalidTimezoneException When timezone string is invalid
     * @throws DateTimeParseException When frozenAt string is invalid
     */
    public function __construct(
        DateTimeInterface|string|int $frozenAt,
        DateTimeZone|string|null $timezone = null,
    ) {
        if (isset($this->resolvedTimezone)) {
            throw new \LogicException('The frozen clock is already initialized.');
        }
        $resolved = self::resolveTimezone($timezone);
        $instant = self::resolveDateTime($frozenAt, $resolved);
        $this->resolvedTimezone = $resolved;
        $this->frozenAt = $instant;
    }

    private static function resolveDateTime(
        DateTimeInterface|string|int $value,
        DateTimeZone $timezone,
    ): DateTimeImmutable {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($timezone);
        }

        if (is_int($value)) {
            return DateTimeImmutable::createFromTimestamp($value)->setTimezone($timezone);
        }

        if (str_contains($value, "\0")) {
            throw new DateTimeParseException($value, context: ['error' => 'NUL byte in datetime string']);
        }

        // String - may throw on invalid input
        try {
            $result = new DateTimeImmutable($value, $timezone);
        } catch (Exception $e) {
            throw DateTimeParseException::fromString($value, $e);
        }

        // Check for warnings
        $errors = DateTimeImmutable::getLastErrors();

        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw DateTimeParseException::fromString($value);
        }

        return $result->setTimezone($timezone);
    }

    /**
     * Capture one reading. By default preserve its timezone.
     * An explicit timezone changes the representation, not the instant.
     */
    public static function fromClock(ClockInterface $clock, DateTimeZone|string|null $timezone = null): self
    {
        $instant = DateTimeImmutable::createFromInterface($clock->now());

        return new self($instant, $timezone ?? $instant->getTimezone());
    }

    /**
     * Creates a frozen clock at the current moment.
     */
    public static function atNow(DateTimeZone|string|null $timezone = null): self
    {
        return new self('now', $timezone);
    }

    /**
     * Creates a frozen clock at a specific date (midnight).
     */
    public static function atDate(
        int $year,
        int $month,
        int $day,
        DateTimeZone|string|null $timezone = null,
    ): self {
        $clock = new self(
            sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day),
            $timezone,
        );
        $clock->frozenAt = CalendarDay::start($clock->frozenAt);

        return $clock;
    }

    /**
     * Creates a frozen clock at a specific datetime.
     */
    public static function at(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        DateTimeZone|string|null $timezone = null,
    ): self {
        return new self(
            sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second),
            $timezone,
        );
    }

    /**
     * Apply a PHP relative modifier or a signed calendar interval.
     * Failure leaves the frozen instant unchanged.
     *
     * @throws DateTimeParseException When a string modifier is invalid
     * @throws \DateInvalidOperationException If PHP cannot apply the interval
     */
    public function advance(string|DateInterval $modifier): void
    {
        $this->frozenAt = $modifier instanceof DateInterval
            ? $this->frozenAt->add($modifier)->setTimezone($this->resolvedTimezone)
            : $this->modifyDateTime($this->frozenAt, $modifier);
    }

    /**
     * Sets a new frozen time.
     */
    public function freeze(DateTimeInterface|string|int $datetime): void
    {
        $this->frozenAt = self::resolveDateTime($datetime, $this->resolvedTimezone);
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

        return new self($this->frozenAt, $resolved);
    }

    /**
     * Returns the frozen time (cloned per PSR-20 meta recommendation).
     */
    public function now(): DateTimeImmutable
    {
        return clone $this->frozenAt;
    }

    public function today(): DateTimeImmutable
    {
        return CalendarDay::start($this->frozenAt->setTime(0, 0, 0, 0));
    }

    public function tomorrow(): DateTimeImmutable
    {
        return CalendarDay::start($this->frozenAt->modify('tomorrow'));
    }

    public function yesterday(): DateTimeImmutable
    {
        return CalendarDay::start($this->frozenAt->modify('yesterday'));
    }

    public function relative(string $modifier): DateTimeImmutable
    {
        return $this->modifyDateTime($this->frozenAt, $modifier);
    }
}