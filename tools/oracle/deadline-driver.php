<?php

declare(strict_types=1);

use Componenta\Clock\Deadline;
use Componenta\Clock\MonotonicClockInterface;
use Componenta\Clock\Stopwatch;

$source = dirname(__DIR__, 2) . '/src/';
foreach (['MonotonicClockInterface.php', 'Internal/NanosecondArithmetic.php', 'MonotonicReading.php', 'Internal/MonotonicInterval.php', 'Deadline.php', 'Stopwatch.php'] as $file) {
    require $source . $file;
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
ini_set('serialize_precision', '-1');
set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $level, $file, $line);
});

$index = 0;
while (($line = fgets(STDIN)) !== false) {
    ++$index;
    try {
        [$start, $duration, $ticks] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $clock = new class($start) implements MonotonicClockInterface {
            public bool $unavailable = false;
            public function __construct(public int|float $tick) {}
            public function nowNanoseconds(): int|float
            {
                if ($this->unavailable) {
                    throw new RuntimeException('Stopped stopwatch must not read the source.');
                }
                return $this->tick;
            }
        };
        $deadline = Deadline::after($duration, $clock);
        $watch = new Stopwatch($clock);
        $readings = [];
        foreach ($ticks as $tick) {
            $clock->tick = $tick;
            $readings[] = [$deadline->remainingNanoseconds(), $deadline->isExpired(), $watch->elapsedNanoseconds()];
        }
        $stopped = $watch->stop();
        $clock->unavailable = true;
        if ($watch->isRunning || $stopped !== $readings[array_key_last($readings)][2]
            || $watch->stop() !== $stopped || $watch->elapsedNanoseconds() !== $stopped) {
            throw new RuntimeException('Stopped stopwatch did not retain its final duration.');
        }
        echo json_encode($readings, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
    } catch (Throwable $failure) {
        fwrite(STDERR, sprintf("Budget sequence %d: %s%s\n", $index, $line, (string) $failure));
        exit(1);
    }
}
