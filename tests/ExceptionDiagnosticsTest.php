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
                    $input = 'А' . str_repeat('я', $length - 1);
                    $preview = $length <= 50 ? $input : 'А' . str_repeat('я', 46) . '...';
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


    public function testGeneratedMessagesEscapeControlsWithoutLosingRawFields(): void
    {
        $input = "bad\r\nentry\0\x1b\x7f\u{0085}\u{009b}\u{2028}\u{2029}";
        $preview = 'bad\u000d\u000aentry\u0000\u001b\u007f\u0085\u009b\u2028\u2029';

        $parsed = new DateTimeParseException($input, $input);
        self::assertSame("Failed to parse '$preview' using format '$preview'", $parsed->getMessage());
        self::assertSame($input, $parsed->input);
        self::assertSame($input, $parsed->format);

        $modifier = DateTimeParseException::invalidModifier($input);
        self::assertSame("Invalid relative datetime modifier '$preview'", $modifier->getMessage());
        self::assertSame($input, $modifier->input);

        $timezone = new InvalidTimezoneException($input);
        self::assertSame("Invalid timezone '$preview'", $timezone->getMessage());
        self::assertSame($input, $timezone->timezone);

        // Explicit application-supplied messages are not reinterpreted.
        $custom = new DateTimeParseException($input, message: "Application\nmessage");
        self::assertSame("Application\nmessage", $custom->getMessage());
    }

    public function testLongFormatModifierAndTimezoneAreBoundedLikeInput(): void
    {
        $input = 'A' . str_repeat('ю', 500);
        $preview = 'A' . str_repeat('ю', 46) . '...';
        $parsed = new DateTimeParseException('bad', $input);
        self::assertSame("Failed to parse 'bad' using format '$preview'", $parsed->getMessage());
        self::assertSame($input, $parsed->format);

        $modifier = DateTimeParseException::invalidModifier($input);
        self::assertSame("Invalid relative datetime modifier '$preview'", $modifier->getMessage());
        self::assertSame($input, $modifier->input);

        $timezone = new InvalidTimezoneException($input);
        self::assertSame("Invalid timezone '$preview'", $timezone->getMessage());
        self::assertSame($input, $timezone->timezone);
    }

    public function testInvalidUtf8ProducesSafeBytePreviewAndRetainsOriginalInput(): void
    {
        $input = "bad\xff\nentry";
        $parsed = new DateTimeParseException($input);
        self::assertSame("Failed to parse datetime string 'bad\\377\\nentry'", $parsed->getMessage());
        self::assertSame($input, $parsed->input);
        self::assertSame(1, preg_match('//u', $parsed->getMessage()));

        $long = "\xff" . str_repeat('a', 100);
        $parsed = new DateTimeParseException($long);
        self::assertSame("Failed to parse datetime string '\\377" . str_repeat('a', 46) . "...'", $parsed->getMessage());
        self::assertSame($long, $parsed->input);
    }


    public function testInvalidUtf8BytePreviewAtExactLengthBoundary(): void
    {
        foreach ([49, 50, 51] as $length) {
            $input = "\xff" . str_repeat('a', $length - 1);
            $preview = '\\377' . str_repeat('a', $length <= 50 ? $length - 1 : 46);
            if ($length > 50) {
                $preview .= '...';
            }

            $failure = new DateTimeParseException($input);
            self::assertSame("Failed to parse datetime string '$preview'", $failure->getMessage());
            self::assertSame($input, $failure->input);
        }
    }
}
