<?php

declare(strict_types=1);

use Componenta\Clock\Internal\NanosecondArithmetic;
use Componenta\Clock\MonotonicReading;

require dirname(__DIR__, 2) . '/src/Internal/NanosecondArithmetic.php';
require dirname(__DIR__, 2) . '/src/MonotonicReading.php';

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $level, $file, $line);
});

$index = 0;
while (($line = fgets(STDIN)) !== false) {
    ++$index;
    try {
        [$left, $right] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $comparison = NanosecondArithmetic::compare($left, $right);
        $difference = $comparison >= 0
            ? NanosecondArithmetic::subtract($left, $right)
            : NanosecondArithmetic::subtract($right, $left);
        $accepted = [];
        foreach ([false, true] as $integerOnly) {
            try {
                $validated = MonotonicReading::validate($left, $right, $integerOnly);
                if ($validated !== $left) {
                    throw new LogicException('Validation changed the original representation.');
                }
                $accepted[] = true;
            } catch (RuntimeException) {
                $accepted[] = false;
            }
        }
        echo json_encode([$comparison, $difference, $accepted], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
    } catch (Throwable $failure) {
        fwrite(STDERR, sprintf("Pair %d: %s%s\n", $index, $line, (string) $failure));
        exit(1);
    }
}
