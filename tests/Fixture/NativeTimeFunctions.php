<?php

declare(strict_types=1);

namespace Componenta\Clock\Tests\Fixture {
    /** Only loaded in isolated test processes. */
    final class NativeTimeFunctions
    {
        public static int|float|false $reading = 0;
        public static bool|array $sleepResult = true;
        public static array $clockCalls = [];
        public static array $sleepCalls = [];
    }
}

namespace Componenta\Clock {
    use Componenta\Clock\Tests\Fixture\NativeTimeFunctions;

    function hrtime(bool $as_number = false): int|float|false
    {
        NativeTimeFunctions::$clockCalls[] = $as_number;
        return NativeTimeFunctions::$reading;
    }

    function time_nanosleep(int $seconds, int $nanoseconds): bool|array
    {
        NativeTimeFunctions::$sleepCalls[] = [$seconds, $nanoseconds];
        return NativeTimeFunctions::$sleepResult;
    }
}
