<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\DateTimeFactoryInterface;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NullByteInputTest extends TestCase
{
    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    private function factory(bool $frozen): DateTimeFactoryInterface
    {
        return $frozen ? new FrozenClock('2026-01-01T00:00:00Z', 'UTC') : DateTimeFactory::utc();
    }

    #[DataProvider('factories')]
    public function testParseAndRelativeRejectNullBytesWithoutChangingNativeGrammar(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        foreach (["2026-01-01\0", "2026-01-01\0suffix", "now\0", "\0"] as $input) {
            foreach (['parse', 'relative'] as $method) {
                $caught = null;
                try {
                    $factory->$method($input);
                } catch (DateTimeParseException $error) {
                    $caught = $error;
                }
                self::assertInstanceOf(DateTimeParseException::class, $caught);
                self::assertSame($input, $caught->input);
            }
        }

        self::assertSame('2026-01-01', $factory->parse('2026-01-01')->format('Y-m-d'));
        self::assertSame(0, $factory->relative('@0')->getTimestamp());
    }

    #[DataProvider('factories')]
    public function testNullByteCannotSilentlyTruncateFormat(bool $frozen): void
    {
        $factory = $this->factory($frozen);
        foreach (["!Y-m-d\0", "!Y-m-d\0 H:i:s", "\0"] as $format) {
            $caught = null;
            try {
                $factory->fromFormat($format, '2026-01-01');
            } catch (DateTimeParseException $error) {
                $caught = $error;
            }
            self::assertInstanceOf(DateTimeParseException::class, $caught);
            self::assertSame($format, $caught->format);
            self::assertSame('2026-01-01', $caught->input);
        }
        self::assertSame('2026-01-01 00:00:00', $factory->fromFormat('!Y-m-d', '2026-01-01')->format('Y-m-d H:i:s'));
    }

    public function testInvalidFrozenAssignmentsAreAtomic(): void
    {
        $clock = new FrozenClock('2026-01-01T00:00:00Z', 'UTC');
        $original = $clock->now();
        foreach (["now\0", "2026-02-01\0", "\0"] as $input) {
            foreach ([
                fn () => new FrozenClock($input, 'UTC'),
                fn () => $clock->freeze($input),
                fn () => $clock->advance($input),
            ] as $call) {
                $caught = null;
                try {
                    $call();
                } catch (DateTimeParseException $error) {
                    $caught = $error;
                }
                self::assertInstanceOf(DateTimeParseException::class, $caught);
                self::assertSame($input, $caught->input);
                self::assertEquals($original, $clock->now());
            }
        }

        $clock->advance('+1 day');
        self::assertSame('2026-01-02', $clock->now()->format('Y-m-d'));
    }
}
