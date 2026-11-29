<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\FrozenClock;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClockOwnershipTest extends TestCase
{
    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    #[DataProvider('factories')]
    public function testTimezoneIsOwnedByTheFactoryAndReadAsASnapshot(bool $frozen): void
    {
        $timezone = new DateTimeZone('UTC');
        $factory = $frozen ? new FrozenClock(0, $timezone) : new DateTimeFactory($timezone);

        $timezone->__construct('Europe/Stockholm');
        self::assertSame('UTC', $factory->timezone->getName());

        $factory->timezone->__construct('Asia/Tokyo');
        $factory->getTimezone()->__construct('America/New_York');

        self::assertSame('UTC', $factory->getTimezone()->getName());
        self::assertSame('UTC', $factory->now()->getTimezone()->getName());
        self::assertSame('1970-01-01 00:00:00+00:00', $factory->fromTimestamp(0)->format('Y-m-d H:i:sP'));

        $newZone = new DateTimeZone('+03:30');
        $other = $factory->withTimezone($newZone);
        $newZone->__construct('UTC');

        self::assertSame('+03:30', $other->timezone->getName());
        self::assertSame('UTC', $factory->timezone->getName());
        self::assertSame($factory, $factory->withTimezone('UTC'));
        self::assertSame('1970-01-01 03:30:00+03:30', $other->fromTimestamp(0)->format('Y-m-d H:i:sP'));
    }

    public function testFrozenInstantCannotBeChangedThroughPropertyOrReturnedObject(): void
    {
        $input = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $clock = new FrozenClock($input, 'UTC');
        $input->__construct('2040-01-01T00:00:00Z');
        $clock->frozen->__construct('2050-01-01T00:00:00Z');
        $clock->now()->__construct('2060-01-01T00:00:00Z');

        self::assertSame('2030-01-01', $clock->now()->format('Y-m-d'));
        $clock->advance('+1 day');
        self::assertSame('2030-01-02', $clock->frozen->format('Y-m-d'));

        $mutable = new DateTime('2031-01-01T00:00:00Z');
        $clock->freeze($mutable);
        $mutable->modify('+1 year');
        self::assertSame('2031-01-01', $clock->now()->format('Y-m-d'));
    }

    public function testExplicitConstructorRecallCannotMutateExistingFactories(): void
    {
        $live = new DateTimeFactory('UTC');
        try {
            $live->__construct('Europe/Stockholm');
            self::fail('Factory was reinitialized.');
        } catch (LogicException) {
            self::assertSame('UTC', $live->timezone->getName());
        }

        $frozen = new FrozenClock('2030-01-01T00:00:00Z', 'UTC');
        foreach (['2031-01-01', 'not-a-date'] as $instant) {
            try {
                $frozen->__construct($instant, 'Europe/Stockholm');
                self::fail('Clock was reinitialized.');
            } catch (LogicException $failure) {
                self::assertSame(LogicException::class, $failure::class);
                self::assertSame('UTC', $frozen->timezone->getName());
                self::assertSame('2030-01-01', $frozen->now()->format('Y-m-d'));
            }
        }
        $frozen->freeze('2032-01-01');
        self::assertSame('2032-01-01', $frozen->now()->format('Y-m-d'));
    }
}
