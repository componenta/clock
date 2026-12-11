<?php

declare(strict_types=1);

namespace Componenta\Clock;

use DateTimeImmutable;
use DateTimeZone;
use SensitiveParameter;
use ValueError;

/** Encodes UTC timestamps for storage with microsecond precision. */
final class UtcDateTimeCodec
{
    public const string FORMAT = 'Y-m-d H:i:s.u';

    private function __construct() {}

    public static function format(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * Accept timestamps with or without a fractional part, interpreted in UTC.
     * Return null if neither format parses without warnings or errors.
     *
     * @throws ValueError If the value contains a NUL byte.
     */
    public static function parse(#[SensitiveParameter] string $value): ?DateTimeImmutable
    {
        $timezone = new DateTimeZone('UTC');

        foreach (['!' . self::FORMAT, '!Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, $timezone);
            if ($date instanceof DateTimeImmutable && DateTimeImmutable::getLastErrors() === false) {
                return $date;
            }
        }

        return null;
    }
}
