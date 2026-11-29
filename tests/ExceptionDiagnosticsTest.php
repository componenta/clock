<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\Exception\DateTimeParseException;
use Componenta\Clock\Exception\InvalidTimezoneException;
use Componenta\Clock\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptionDiagnosticsTest extends TestCase
{
    public function testInputPreviewIsBoundedInUtf8RegardlessOfProcessEncoding(): void
    {
        $original = mb_internal_encoding();
        try {
            foreach (['UTF-8', 'ISO-8859-1'] as $encoding) {
                mb_internal_encoding($encoding);
                foreach ([49, 50, 51, 200] as $length) {
                    $input = str_repeat('я', $length);
                    $preview = $length <= 50 ? $input : str_repeat('я', 47) . '...';
                    $plain = new DateTimeParseException($input);
                    $formatted = new DateTimeParseException($input, 'Y-m-d');
                    self::assertSame("Failed to parse datetime string '$preview'", $plain->getMessage());
                    self::assertSame("Failed to parse '$preview' using format 'Y-m-d'", $formatted->getMessage());
                    self::assertSame($input, $plain->input);
                    self::assertSame($input, $formatted->input);
                    self::assertSame($encoding, mb_internal_encoding());
                }
            }
        } finally {
            mb_internal_encoding($original);
        }
    }

    public function testExceptionsRetainTheCauseAndUseTheDefaultErrorCode(): void
    {
        $cause = new \ValueError('native failure');
        $parsed = new DateTimeParseException('invalid date', previous: $cause);
        self::assertSame(0, $parsed->getCode());
        self::assertSame($cause, $parsed->getPrevious());

        $timezone = new InvalidTimezoneException('Invalid/Zone', $cause);
        self::assertSame(0, $timezone->getCode());
        self::assertSame($cause, $timezone->getPrevious());
        self::assertSame('Invalid/Zone', $timezone->timezone);
    }

    public static function factories(): iterable
    {
        yield 'live' => [false];
        yield 'frozen' => [true];
    }

    #[DataProvider('factories')]
    public function testInvalidInputDiagnosticsIdentifyWhichFieldWasRejected(bool $frozen): void
    {
        $factory = $frozen ? new FrozenClock(0, 'UTC') : DateTimeFactory::utc();
        $checks = [
            [fn () => $factory->parse("2026-01-01\0"), ['error' => 'NUL byte in datetime string']],
            [fn () => $factory->fromFormat('', '2026-01-01'), ['error' => 'Empty format string']],
            [fn () => $factory->fromFormat("Y-m-d\0", '2026-01-01'), ['error' => 'NUL byte in format string']],
        ];
        if ($frozen) {
            $checks[] = [fn () => $factory->freeze("now\0"), ['error' => 'NUL byte in datetime string']];
        }

        foreach ($checks as [$call, $context]) {
            try {
                $call();
                self::fail('Invalid input was accepted.');
            } catch (DateTimeParseException $failure) {
                self::assertSame($context, $failure->context);
                self::assertSame(0, $failure->getCode());
            }
        }
    }
}
