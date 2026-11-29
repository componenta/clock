<?php

declare(strict_types=1);

use Componenta\Clock\Deadline;
use Componenta\Clock\MonotonicClockInterface;

$source = dirname(__DIR__, 2) . '/src/';
foreach (['MonotonicClockInterface.php', 'Internal/NanosecondArithmetic.php', 'Internal/MonotonicInterval.php', 'Deadline.php'] as $file) {
    require $source . $file;
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $level, $file, $line);
});

$index = 0;
while (($line = fgets(STDIN)) !== false) {
    ++$index;
    try {
        [$start, $duration, $ticks] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $clock = new class($start) implements MonotonicClockInterface {
            public function __construct(public int|float $tick) {}
            public function nowNanoseconds(): int|float { return $this->tick; }
        };
        $deadline = Deadline::after($duration, $clock);
        $readings = [];
        foreach ($ticks as $tick) {
            $clock->tick = $tick;
            $readings[] = [$deadline->remainingNanoseconds(), $deadline->isExpired()];
        }
        echo json_encode($readings, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
    } catch (Throwable $failure) {
        fwrite(STDERR, sprintf("Budget sequence %d: %s%s\n", $index, $line, (string) $failure));
        exit(1);
    }
}
