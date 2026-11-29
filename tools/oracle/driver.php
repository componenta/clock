<?php

declare(strict_types=1);

use Componenta\Clock\Internal\NanosecondArithmetic;

require dirname(__DIR__, 2) . '/src/Internal/NanosecondArithmetic.php';

error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $level, $file, $line);
});

while (($line = fgets(STDIN)) !== false) {
    [$left, $right] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $comparison = NanosecondArithmetic::compare($left, $right);
    $difference = $comparison >= 0
        ? NanosecondArithmetic::subtract($left, $right)
        : NanosecondArithmetic::subtract($right, $left);
    echo json_encode([$comparison, $difference], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
}
