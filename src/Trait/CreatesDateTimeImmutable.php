<?php

declare(strict_types=1);

namespace Componenta\Clock\Trait;

use Componenta\Clock\Exception\DateTimeParseException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Provides DateTimeImmutable creation methods.
 *
 * @property DateTimeZone $timezone
 */
trait CreatesDateTimeImmutable
{
    private DateTimeZone $resolvedTimezone;

    /** A snapshot; reinitializing the returned object cannot change the factory. */
    public DateTimeZone $timezone {
        get => clone $this->resolvedTimezone;
    }

    /**
     * Apply PHP's relative-date grammar, rejecting invalid input and preserving
     * the configured timezone even for absolute timestamp modifiers.
     */
    private function modifyDateTime(DateTimeImmutable $reference, string $modifier): DateTimeImmutable
    {
        if (str_contains($modifier, "\0")) {
            throw DateTimeParseException::invalidModifier($modifier);
        }

        try {
            $result = $reference->modify($modifier);
        } catch (\DateMalformedStringException $failure) {
            throw DateTimeParseException::invalidModifier($modifier, $failure);
        }

        if (DateTimeImmutable::getLastErrors() !== false) {
            throw DateTimeParseException::invalidModifier($modifier);
        }

        return $result->setTimezone($this->resolvedTimezone);
    }

    public function fromTimestamp(int $timestamp): DateTimeImmutable
    {
        return DateTimeImmutable::createFromTimestamp($timestamp)->setTimezone($this->resolvedTimezone);
    }

    public function fromMicroTimestamp(float $timestamp): DateTimeImmutable
    {
        // An exclusive, exactly representable integer bound on both platforms.
        // On 32-bit PHP, PHP_INT_MAX itself is a valid floating-point timestamp.
        if (!is_finite($timestamp) || $timestamp >= PHP_INT_MAX + 1.0) {
            throw new DateTimeParseException(is_nan($timestamp) ? 'NAN' : (string) $timestamp, context: ['type' => 'micro_timestamp']);
        }

        // The lower bound applies to the rounded second, too. On 32-bit
        // PHP the closest binary64 value below INT_MIN is less than half a
        // microsecond away. Round it to INT_MIN without casting its
        // out-of-range floor to int.
        if ($timestamp < PHP_INT_MIN) {
            if (PHP_INT_MIN - $timestamp < 0.0000005) {
                return $this->fromTimestamp(PHP_INT_MIN);
            }

            throw new DateTimeParseException((string) $timestamp, context: ['type' => 'micro_timestamp']);
        }

        // Handle negative timestamps correctly
        // For -1.5: floor gives -2, then (-1.5 - -2) * 1_000_000 = 500_000
        $seconds = (int) floor($timestamp);
        $microseconds = (int) round(($timestamp - $seconds) * 1_000_000);

        // Rounding the nonnegative fractional second may carry to the next
        // second. On 32-bit PHP this can cross the native timestamp range.
        if ($microseconds === 1_000_000) {
            if ($seconds === PHP_INT_MAX) {
                throw new DateTimeParseException((string) $timestamp, context: ['type' => 'micro_timestamp']);
            }
            ++$seconds;
            $microseconds = 0;
        }

        $datetime = DateTimeImmutable::createFromFormat(
            'U u',
            sprintf('%d %06d', $seconds, $microseconds),
        );

        if ($datetime === false) {
            throw new DateTimeParseException((string) $timestamp, context: ['type' => 'micro_timestamp']);
        }

        return $datetime->setTimezone($this->resolvedTimezone);
    }

    public function fromFormat(string $format, string $datetime): DateTimeImmutable
    {
        if ($format === '') {
            throw new DateTimeParseException($datetime, $format, ['error' => 'Empty format string']);
        }

        if (str_contains($format, "\0")) {
            throw new DateTimeParseException($datetime, $format, ['error' => 'NUL byte in format string']);
        }

        try {
            $result = DateTimeImmutable::createFromFormat($format, $datetime, $this->resolvedTimezone);
        } catch (\ValueError $error) {
            throw new DateTimeParseException($datetime, $format, previous: $error);
        }

        if ($result === false) {
            throw DateTimeParseException::fromFormat($format, $datetime);
        }

        // Check for warnings (e.g., date overflow like Feb 30 -> Mar 2)
        if (DateTimeImmutable::getLastErrors() !== false) {
            throw DateTimeParseException::fromFormat($format, $datetime);
        }

        return $result->setTimezone($this->resolvedTimezone);
    }

    public function parse(string $datetime): DateTimeImmutable
    {
        if (str_contains($datetime, "\0")) {
            throw new DateTimeParseException($datetime, context: ['error' => 'NUL byte in datetime string']);
        }

        try {
            $result = new DateTimeImmutable($datetime, $this->resolvedTimezone);
        } catch (Throwable $e) {
            throw DateTimeParseException::fromString($datetime, $e);
        }

        if (DateTimeImmutable::getLastErrors() !== false) {
            throw DateTimeParseException::fromString($datetime);
        }

        return $result->setTimezone($this->resolvedTimezone);
    }

    public function create(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        int $microsecond = 0,
    ): DateTimeImmutable {
        $formatted = sprintf(
            '%04d-%02d-%02d %02d:%02d:%02d.%06d',
            $year,
            $month,
            $day,
            $hour,
            $minute,
            $second,
            $microsecond,
        );

        $result = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s.u',
            $formatted,
            $this->resolvedTimezone,
        );

        if ($result === false) {
            throw DateTimeParseException::invalidComponents(
                $year,
                $month,
                $day,
                $hour,
                $minute,
                $second,
                $microsecond,
            );
        }

        return $result;
    }

    public function createStrict(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        int $microsecond = 0,
    ): DateTimeImmutable {
        // PHP can represent year zero and expanded years, which are outside
        // this operation's civil calendar contract.
        if ($year < 1 || $year > 9999) {
            throw DateTimeParseException::invalidComponents($year, $month, $day, $hour, $minute, $second, $microsecond);
        }

        $result = $this->create($year, $month, $day, $hour, $minute, $second, $microsecond);
        // Reformatting validates every numeric component, including invalid
        // Gregorian dates and local times normalized silently in DST gaps.
        // Native diagnostics additionally reject parser warnings.
        $expected = sprintf('%04d-%02d-%02d %02d:%02d:%02d.%06d', $year, $month, $day, $hour, $minute, $second, $microsecond);
        if (DateTimeImmutable::getLastErrors() !== false || $result->format('Y-m-d H:i:s.u') !== $expected) {
            throw DateTimeParseException::invalidComponents($year, $month, $day, $hour, $minute, $second, $microsecond);
        }

        return $result;
    }

    public function fromInterface(DateTimeInterface $datetime): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($datetime)
            ->setTimezone($this->resolvedTimezone);
    }
}