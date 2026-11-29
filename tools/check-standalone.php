<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Componenta\Clock\Clock;
use Componenta\Clock\ManualMonotonicClock;
use Componenta\Clock\MonotonicClock;
use Componenta\Clock\DateTimeFactory;
use Componenta\Clock\FrozenClock;

if (class_exists(\Componenta\Config\ConfigProvider::class)) {
    throw new RuntimeException('Standalone installation unexpectedly includes Config.');
}
if ((new Clock())->now()->getTimezone()->getName() !== 'UTC') {
    throw new RuntimeException('UTC clock failed without Config.');
}
if ((new DateTimeFactory('UTC'))->now()->getTimezone()->getName() !== 'UTC') {
    throw new RuntimeException('DateTimeFactory failed without Config.');
}
if ((new FrozenClock('2000-01-01T00:00:00Z', 'UTC'))->now()->format('Y-m-d') !== '2000-01-01') {
    throw new RuntimeException('FrozenClock failed without Config.');
}
$clock = new MonotonicClock();
$first = $clock->nowNanoseconds();
if (!is_finite($first) || $first < 0 || $clock->nowNanoseconds() < $first) {
    throw new RuntimeException('Invalid native monotonic clock reading.');
}
$manual = new ManualMonotonicClock(7);
$manual->advance(3);
if ($manual->nowNanoseconds() !== 10) {
    throw new RuntimeException('Manual clock failed without Config.');
}
echo "Standalone installation OK\n";
