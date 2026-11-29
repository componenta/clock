<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\DateTimeFactoryInterface;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalendarCreationContractTest extends TestCase
{
    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    private function factory(bool $frozen): DateTimeFactoryInterface
    {
        return $frozen ? new FrozenClock(0, 'UTC') : DateTimeFactory::utc();
    }

    #[DataProvider('factories')]
    public function testMicrosecondTimestampsBeforeAndAfterEpochAndCarry(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        // Expected pairs are floor Unix seconds plus the nonnegative
        // microsecond field. Values around a rounding carry are well away
        // from binary floating-point half-way ambiguity.
        $vectors = [
            [-1.5, -2, '500000'],
            [-0.125, -1, '875000'],
            [-0.1234564, -1, '876544'],
            [-0.1234566, -1, '876543'],
            [-0.00000025, 0, '000000'],
            [-1.99999975, -2, '000000'],
            [0.0, 0, '000000'],
            [0.125, 0, '125000'],
            [0.1234564, 0, '123456'],
            [0.1234566, 0, '123457'],
            [0.99999975, 1, '000000'],
            [(float) PHP_INT_MIN, PHP_INT_MIN, '000000'],
        ];

        foreach ($vectors as [$input, $seconds, $microseconds]) {
            $actual = $factory->fromMicroTimestamp($input);
            self::assertSame($seconds, $actual->getTimestamp(), (string) $input);
            self::assertSame($microseconds, $actual->format('u'), (string) $input);
            self::assertSame('UTC', $actual->getTimezone()->getName());
        }
    }

    #[DataProvider('factories')]
    public function testMicroTimestampNativeLowerBoundary(bool $frozen): void
    {
        $factory = $this->factory($frozen)->withTimezone('+05:30');
        if (PHP_INT_SIZE === 4) {
            // The adjacent binary64 value below -2^31 is 2^-21
            // seconds away (less than half a microsecond).
            $actual = $factory->fromMicroTimestamp(PHP_INT_MIN - 2.0 ** -21);
            self::assertSame(PHP_INT_MIN, $actual->getTimestamp());
            self::assertSame('000000', $actual->format('u'));
            self::assertSame('+05:30', $actual->getTimezone()->getName());

            $outside = PHP_INT_MIN - 2.0 ** -20;
        } else {
            // The adjacent float below -2^63 is 2048 seconds away.
            $outside = (float) PHP_INT_MIN - 2048.0;
        }

        try {
            $factory->fromMicroTimestamp($outside);
            self::fail('A timestamp whose rounded second is out of range was accepted.');
        } catch (DateTimeParseException $failure) {
            self::assertSame('micro_timestamp', $failure->context['type']);
        }
    }

    #[DataProvider('factories')]
    public function testMicroTimestampNativeUpperBoundary(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        $limit = PHP_INT_MAX + 1.0;

        if (PHP_INT_SIZE === 4) {
            $actual = $factory->fromMicroTimestamp((float) PHP_INT_MAX);
            self::assertSame(PHP_INT_MAX, $actual->getTimestamp());
            self::assertSame('000000', $actual->format('u'));

            $actual = $factory->fromMicroTimestamp(PHP_INT_MAX + 0.5);
            self::assertSame(PHP_INT_MAX, $actual->getTimestamp());
            self::assertSame('500000', $actual->format('u'));

            // This representable value is below 2^31, but rounds across it.
            $invalid = [$limit - 0.00000025, $limit];
        } else {
            $last = PHP_INT_MAX - 1023;
            $actual = $factory->fromMicroTimestamp((float) $last);
            self::assertSame($last, $actual->getTimestamp());
            self::assertSame('000000', $actual->format('u'));
            $invalid = [$limit, $limit + 2048.0];
        }

        foreach ($invalid as $timestamp) {
            $caught = null;
            try {
                $factory->fromMicroTimestamp($timestamp);
            } catch (DateTimeParseException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(DateTimeParseException::class, $caught);
            self::assertSame('micro_timestamp', $caught->context['type']);
        }
    }

    #[DataProvider('factories')]
    public function testPermissiveConstructionDefaultsAndExplicitComponents(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        self::assertSame('2024-02-29 00:00:00.000000', $factory->create(2024, 2, 29)->format('Y-m-d H:i:s.u'));
        self::assertSame('2024-02-29 21:47:36.012345', $factory->create(2024, 2, 29, 21, 47, 36, 12345)->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-03-02 00:00:00.000000', $factory->create(2026, 2, 30)->format('Y-m-d H:i:s.u'));
    }

    public function testFrozenFactoriesAndTimezoneConversionKeepIndependentState(): void
    {
        $date = FrozenClock::atDate(2026, 7, 15, 'Europe/Stockholm');
        self::assertSame('2026-07-15 00:00:00.000000+02:00', $date->now()->format('Y-m-d H:i:s.uP'));

        $clock = FrozenClock::at(2026, 7, 15, 21, 47, 36, 'Europe/Stockholm');
        self::assertSame('2026-07-15 21:47:36.000000+02:00', $clock->now()->format('Y-m-d H:i:s.uP'));
        $utc = $clock->withTimezone('UTC');
        self::assertSame('2026-07-15 19:47:36+00:00', $utc->now()->format('Y-m-d H:i:sP'));
        self::assertSame($clock->now()->getTimestamp(), $utc->now()->getTimestamp());

        $clock->advance('+1 hour');
        self::assertSame('2026-07-15 22:47:36+02:00', $clock->now()->format('Y-m-d H:i:sP'));
        self::assertSame('2026-07-15 19:47:36+00:00', $utc->now()->format('Y-m-d H:i:sP'));

        $midnight = FrozenClock::at(2026, 7, 15, timezone: 'UTC');
        self::assertSame('2026-07-15 00:00:00.000000', $midnight->now()->format('Y-m-d H:i:s.u'));
        self::assertSame('Asia/Tokyo', FrozenClock::atNow('Asia/Tokyo')->timezone->getName());
    }

    #[DataProvider('factories')]
    public function testWarningsFromInvalidCalendarDatesAreNotNormalizedByParsing(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        foreach ([
            fn () => $factory->parse('2026-02-30'),
            fn () => $factory->fromFormat('!Y-m-d', '2026-02-30'),
        ] as $call) {
            $caught = null;
            try {
                $call();
            } catch (DateTimeParseException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(DateTimeParseException::class, $caught);
            self::assertSame('2026-02-30', $caught->input);
            self::assertGreaterThan(0, $caught->context['warning_count']);
        }
    }

    public function testInvalidFrozenInputLeavesPreviousInstantAndTimezoneUnchanged(): void
    {
        $clock = new FrozenClock('2026-01-01 12:34:56', 'Europe/Stockholm');
        $original = $clock->now();
        foreach ([
            fn () => new FrozenClock('2026-02-30', 'UTC'),
            fn () => FrozenClock::atDate(2026, 2, 30, 'UTC'),
            fn () => $clock->freeze('2026-02-30'),
        ] as $call) {
            $caught = null;
            try {
                $call();
            } catch (DateTimeParseException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(DateTimeParseException::class, $caught);
            self::assertGreaterThan(0, $caught->context['warning_count']);
            self::assertEquals($original, $clock->now());
            self::assertSame('Europe/Stockholm', $clock->timezone->getName());
        }
    }

    public function testPublicExceptionDiagnosticsPreserveInputFormatAndExplicitMessage(): void
    {
        $cause = new \ValueError('native failure');
        $input = '2026-02-30';
        $exception = new DateTimeParseException($input, 'Y-m-d', ['type' => 'test'], previous: $cause);
        self::assertSame($input, $exception->input);
        self::assertSame('Y-m-d', $exception->format);
        self::assertSame(['type' => 'test'], $exception->context);
        self::assertSame($cause, $exception->getPrevious());
        self::assertStringContainsString($input, $exception->getMessage());
        self::assertStringContainsString('Y-m-d', $exception->getMessage());

        $custom = new DateTimeParseException($input, message: 'Application diagnostic');
        self::assertSame('Application diagnostic', $custom->getMessage());

        try {
            DateTimeFactory::inTimezone('Not/A_Timezone');
        } catch (InvalidTimezoneException $failure) {
            self::assertSame('Not/A_Timezone', $failure->timezone);
            self::assertNotNull($failure->getPrevious());
            self::assertStringContainsString('Not/A_Timezone', $failure->getMessage());
            return;
        }
        self::fail('Invalid timezone was accepted.');
    }

    #[DataProvider('factories')]
    public function testNativeParsingDiagnosticsDoNotPoisonSubsequentValidCalls(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        foreach ([
            [fn () => $factory->parse('2026-02-30'), fn () => $factory->parse('2024-02-29'), '2024-02-29'],
            [fn () => $factory->fromFormat('!Y-m-d', '2026-02-30'), fn () => $factory->fromFormat('!Y-m-d', '2024-02-29'), '2024-02-29'],
            [fn () => $factory->relative('2026-02-30'), fn () => $factory->relative('@0'), '1970-01-01'],
        ] as [$invalid, $valid, $expected]) {
            $caught = null;
            try {
                $invalid();
            } catch (DateTimeParseException $failure) {
                $caught = $failure;
            }
            self::assertInstanceOf(DateTimeParseException::class, $caught);
            self::assertSame($expected, $valid()->format('Y-m-d'));
        }
    }

    public function testComponentFailureCarriesOriginalComponentsAndModifierCategory(): void
    {
        $factory = $this->factory(false);
        $caught = null;
        try {
            $factory->createStrict(2026, 2, 30, 17, 23, 31, 123456);
        } catch (DateTimeParseException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(DateTimeParseException::class, $caught);
        self::assertSame('2026-02-30 17:23:31.123456', $caught->input);
        self::assertSame('Y-m-d H:i:s.u', $caught->format);
        self::assertSame([
            'type' => 'components',
            'year' => 2026,
            'month' => 2,
            'day' => 30,
            'hour' => 17,
            'minute' => 23,
            'second' => 31,
            'microsecond' => 123456,
        ], $caught->context);

        $caught = null;
        try {
            $factory->relative('not-a-date');
        } catch (DateTimeParseException $failure) {
            $caught = $failure;
        }
        self::assertInstanceOf(DateTimeParseException::class, $caught);
        self::assertSame('relative_modifier', $caught->context['type']);
        self::assertSame('not-a-date', $caught->input);
        self::assertNull($caught->format);
        self::assertInstanceOf(\DateMalformedStringException::class, $caught->getPrevious());
    }

}
