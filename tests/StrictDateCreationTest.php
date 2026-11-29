<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\DateTimeFactoryInterface;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StrictDateCreationTest extends TestCase
{
    private function factory(bool $frozen, string $timezone = 'UTC'): DateTimeFactoryInterface
    {
        return $frozen ? new FrozenClock(0, $timezone) : new DateTimeFactory($timezone);
    }

    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    #[DataProvider('factories')]
    public function testValidComponentsArePreservedAndOldCreateStillNormalizes(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        self::assertSame('2024-02-29 23:59:59.999999', $factory->createStrict(2024, 2, 29, 23, 59, 59, 999999)->format('Y-m-d H:i:s.u'));
        self::assertSame('0001-01-01 00:00:00.000000', $factory->createStrict(1, 1, 1)->format('Y-m-d H:i:s.u'));
        self::assertSame('9999-12-31', $factory->createStrict(9999, 12, 31)->format('Y-m-d'));
        self::assertSame('2000-02-29 00:00:00.000001', $factory->createStrict(2000, 2, 29, microsecond: 1)->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-03-02', $factory->create(2026, 2, 30)->format('Y-m-d'));
        self::assertSame('UTC', $factory->createStrict(2026, 1, 1)->getTimezone()->getName());
    }

    public static function invalidComponents(): iterable
    {
        foreach ([false, true] as $frozen) {
            foreach ([
                'zero year' => [0, 1, 1],
                'large year' => [10000, 1, 1],
                'negative year' => [-1, 1, 1],
                'zero month' => [2026, 0, 1],
                'month overflow' => [2026, 13, 1],
                'zero day' => [2026, 1, 0],
                'nonleap' => [2026, 2, 29],
                'day overflow' => [2024, 2, 30],
                'negative hour' => [2026, 1, 1, -1],
                'hour overflow' => [2026, 1, 1, 24],
                'negative minute' => [2026, 1, 1, 0, -1],
                'minute overflow' => [2026, 1, 1, 0, 60],
                'negative second' => [2026, 1, 1, 0, 0, -1],
                'second overflow' => [2026, 1, 1, 0, 0, 60],
                'negative microsecond' => [2026, 1, 1, 0, 0, 0, -1],
                'microsecond overflow' => [2026, 1, 1, 0, 0, 0, 1000000],
                'non-leap century' => [1900, 2, 29],
                'extreme month' => [2026, PHP_INT_MAX, 1],
                'extreme day' => [2026, 1, PHP_INT_MIN],
                'extreme hour' => [2026, 1, 1, PHP_INT_MAX],
                'extreme minute' => [2026, 1, 1, 0, PHP_INT_MIN],
                'extreme second' => [2026, 1, 1, 0, 0, PHP_INT_MAX],
                'extreme microseconds' => [2026, 1, 1, 0, 0, 0, PHP_INT_MAX],
            ] as $name => $components) {
                yield ($frozen ? 'frozen ' : 'live ') . $name => [$frozen, $components];
            }
        }
    }

    #[DataProvider('invalidComponents')]
    public function testInvalidComponentsRaiseTypedException(bool $frozen, array $components): void
    {
        $this->expectException(DateTimeParseException::class);
        $this->factory($frozen)->createStrict(...$components);
    }

    #[DataProvider('factories')]
    public function testNonexistentLocalTimeIsRejectedAndNearbyTimesAreAccepted(bool $frozen): void
    {
        $factory = $this->factory($frozen, 'Europe/Stockholm');
        self::assertSame('2026-03-29 01:59:59+01:00', $factory->createStrict(2026, 3, 29, 1, 59, 59)->format('Y-m-d H:i:sP'));
        self::assertSame('2026-03-29 03:00:00+02:00', $factory->createStrict(2026, 3, 29, 3)->format('Y-m-d H:i:sP'));

        $this->expectException(DateTimeParseException::class);
        $factory->createStrict(2026, 3, 29, 2, 30);
    }

    #[DataProvider('factories')]
    public function testRepeatedLocalTimeRetainsRequestedComponents(bool $frozen): void
    {
        $actual = $this->factory($frozen, 'Europe/Stockholm')->createStrict(2026, 10, 25, 2, 30, 0, 123456);
        self::assertSame('2026-10-25 02:30:00.123456', $actual->format('Y-m-d H:i:s.u'));
        self::assertContains($actual->getOffset(), [3600, 7200]);
        self::assertSame('Europe/Stockholm', $actual->getTimezone()->getName());
    }
}
