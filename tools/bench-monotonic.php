<?php

declare(strict_types=1);

use Componenta\Clock\Deadline;
use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\MonotonicClock;
use Componenta\Clock\Stopwatch;

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? '') === '--worker') {
    $source = realpath($argv[2] ?? '');
    check($source !== false, 'Invalid source root.');
    $loader = require dirname(__DIR__) . '/vendor/autoload.php';
    $loader->setPsr4('Componenta\\Clock\\', $source . '/src');
    foreach ([MonotonicClock::class, Stopwatch::class, Deadline::class, Componenta\Clock\Internal\MonotonicInterval::class] as $class) {
        check(str_starts_with(realpath((new ReflectionClass($class))->getFileName()), $source . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR), 'Wrong source for ' . $class);
    }
    if (is_file($source . '/src/MonotonicReading.php')) {
        check(realpath((new ReflectionClass(Componenta\Clock\MonotonicReading::class))->getFileName())
            === realpath($source . '/src/MonotonicReading.php'), 'Wrong validator source.');
    }
    $native = new MonotonicClock();
    $manual = new ManualMonotonicClock();
    $previous = $native->nowNanoseconds();
    $cases = [
        'native-read' => static function () use ($native, &$previous): void {
            $now = $native->nowNanoseconds();
            check($now >= $previous, 'Native regression.');
            $previous = $now;
        },
        'stopwatch-native' => static function () use ($native): void {
            $watch = new Stopwatch($native);
            $first = $watch->elapsedNanoseconds();
            check($first >= 0 && $watch->elapsedNanoseconds() >= $first, 'Invalid elapsed time.');
        },
        'stopwatch-manual' => static function () use ($manual): void {
            $watch = new Stopwatch($manual);
            $manual->advance(10);
            $first = $watch->elapsedNanoseconds();
            $manual->advance(5);
            check($first === 10 && $watch->elapsedNanoseconds() === 15, 'Wrong elapsed time.');
        },
        'deadline-manual' => static function () use ($manual): void {
            $deadline = Deadline::after(20, $manual);
            $manual->advance(10);
            $first = $deadline->remainingNanoseconds();
            $manual->advance(5);
            check($first === 10 && $deadline->remainingNanoseconds() === 5, 'Wrong remaining time.');
        },
    ];
    $results = [];
    foreach ($cases as $name => $case) {
        for ($i = 0; $i < 3000; ++$i) { $case(); }
        $start = hrtime(true);
        for ($i = 0; $i < 100_000; ++$i) { $case(); }
        $results[$name] = (hrtime(true) - $start) / 100_000;
    }
    echo json_encode(['php' => PHP_VERSION, 'ns' => $results], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}

$roots = [];
foreach (['original', 'marks', 'previous'] as $index => $mode) {
    $source = realpath($argv[$index + 1] ?? '');
    check($source !== false && is_file($source . '/src/Stopwatch.php'), 'Pass all three pinned source roots.');
    $roots[$mode] = $source;
}
$roots['candidate'] = dirname(__DIR__);
$samples = [];
for ($round = 0; $round < 7; ++$round) {
    $offset = $round % count($roots);
    $order = array_slice($roots, $offset, null, true) + array_slice($roots, 0, $offset, true);
    if ($round % 2 !== 0) { $order = array_reverse($order, true); }
    foreach ($order as $mode => $root) {
        $process = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=0', __FILE__, '--worker', $root],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        check(is_resource($process), 'Worker unavailable.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        check(proc_close($process) === 0 && $error === '', 'Worker failed: ' . $error);
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        check($result['php'] === PHP_VERSION, 'Different PHP versions.');
        foreach ($result['ns'] as $name => $ns) {
            $samples[$name][$mode][] = $ns;
        }
    }
}
foreach ($samples as $name => $modes) {
    $median = [];
    foreach ($modes as $mode => $values) {
        check(count($values) === 7, 'Incomplete sample.');
        sort($values, SORT_NUMERIC);
        $median[$mode] = round($values[3], 1);
    }
    echo 'BENCH ', json_encode([
        'scenario' => $name, 'php' => PHP_VERSION, 'rounds' => 7, 'iterations' => 100_000,
        'medianNs' => $median, 'rawNs' => $modes,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
}
