<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests;

use Componenta\Clock\MonotonicReading;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MonotonicReadingTest extends TestCase
{
    public function testValidatesRawSamplesWithoutChangingTheirRepresentation(): void
    {
        foreach ([0, 1, PHP_INT_MAX, 0.25, 1.0, PHP_INT_MAX + 1.0] as $reading) {
            self::assertSame($reading, MonotonicReading::validate($reading));
            self::assertSame($reading, MonotonicReading::validate($reading, $reading));
        }
        self::assertSame(PHP_INT_MAX + 1.0, MonotonicReading::validate(PHP_INT_MAX + 1.0, PHP_INT_MAX));
        self::assertSame(PHP_INT_MAX, MonotonicReading::validate(PHP_INT_MAX, PHP_INT_MAX - 1, integerOnly: true));
    }

    public function testInvalidAndRegressingReadingsAreRejectedBeforeCommit(): void
    {
        foreach ([
            [-1, null], [-0.5, null], [INF, null], [-INF, null], [NAN, null],
            [9, 10], [9.5, 10], [10, 10.25], [PHP_INT_MAX, PHP_INT_MAX + 1.0],
        ] as [$reading, $previous]) {
            try {
                MonotonicReading::validate($reading, $previous);
                self::fail('An invalid or regressing sample was accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(10, MonotonicReading::validate(10, 10));
    }

    public function testIntegerOnlyValidationDoesNotRoundOrCoerceFloatingReadings(): void
    {
        foreach ([0.0, 1.0, 1.5, PHP_INT_MAX + 1.0, NAN, INF] as $reading) {
            try {
                MonotonicReading::validate($reading, 0, integerOnly: true);
                self::fail('A floating reading entered the exact integer domain.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(1, MonotonicReading::validate(1, 0, integerOnly: true));
        self::assertSame(1, MonotonicReading::validate(1, 0.75, integerOnly: true));
        self::assertSame(PHP_INT_MAX, MonotonicReading::validate(PHP_INT_MAX, integerOnly: true));
        foreach ([[-1, 0], [1, 1.25], [PHP_INT_MAX - 1, PHP_INT_MAX], [PHP_INT_MAX, PHP_INT_MAX + 1.0]] as [$reading, $previous]) {
            try {
                MonotonicReading::validate($reading, $previous, integerOnly: true);
                self::fail('An invalid or regressing integer sample was accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}
