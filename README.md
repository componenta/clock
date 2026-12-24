# Componenta Clock

PSR-20 clock and datetime factory abstractions for deterministic time handling.

## Installation

```bash
composer require componenta/clock
```

The package declares `Componenta\Clock\ConfigProvider` in `extra.componenta.config-providers`.
When `componenta/composer-plugin` is installed, the provider is added to the generated provider list automatically.

## Requirements

- PHP 8.4+ with `mbstring`
- Componenta Config 3 or 4 only when using ConfigProvider (install explicitly)
- `psr/clock`

## Related Packages

| Package | Why it matters here |
|---|---|
| `psr/clock` | Defines `ClockInterface` for domain and application code. |
| `componenta/di` | Registers `ClockInterface` and `DateTimeFactoryInterface` through `ConfigProvider`. |
| `componenta/cqrs` | Commands and handlers can depend on clocks instead of constructing time directly. |
| `componenta/session` | Can use time for TTL, activity, and expiration logic. |

## What It Provides

- `Clock`: minimal UTC PSR-20 clock.
- `DateTimeFactoryInterface`: PSR-20 clock plus date creation methods.
- `DateTimeFactory`: production datetime factory with timezone support.
- `FrozenClock`: deterministic test clock and factory.
- `MonotonicClockInterface`, `MonotonicClock`, `ManualMonotonicClock`: elapsed-time sources independent of PSR-20.
- Typed exceptions for invalid timezones and datetime parsing failures.

## DateTimeFactory

```php
use Componenta\Clock\DateTimeFactory;

$clock = new DateTimeFactory('Europe/Kaliningrad');

$now = $clock->now();
$today = $clock->today();
$fromTimestamp = $clock->fromTimestamp(1_700_000_000);
$parsed = $clock->parse('2026-06-07 12:00:00');
$fromFormat = $clock->fromFormat('Y-m-d', '2026-06-07');
```

The configured timezone is exposed as a read-only snapshot. Reinitializing a supplied or returned DateTimeZone object cannot change the factory:

```php
$clock->timezone->getName();
```

Change timezone immutably:

```php
$utc = $clock->withTimezone('UTC');
```

`withTimezone()` returns the same instance when the requested timezone is already active.

## FrozenClock

Use `FrozenClock` in tests or deterministic workflows.

```php
use Componenta\Clock\FrozenClock;

$clock = new FrozenClock('2026-06-07 12:00:00', 'UTC');

$clock->now();      // fixed point in time
$clock->advance('+1 day');
$clock->freeze('2026-06-10 09:00:00');
```

## DI Registration

`ConfigProvider` registers:

- `DateTimeFactory::class` factory
- `Psr\Clock\ClockInterface` alias to `DateTimeFactoryInterface`
- `DateTimeFactoryInterface` alias to `DateTimeFactory`

## Monotonic time

| Signature | Contract |
|---|---|
| `MonotonicClockInterface::nowNanoseconds(): int\|float` | Non-negative, finite, non-decreasing reading from the same clock source. Origin unspecified. |
| `new MonotonicClock()` | Native `hrtime(true)` source; exact integers on 64-bit PHP, approximate floating-point nanoseconds on 32-bit PHP. An unavailable clock raises `RuntimeException`. |
| `new ManualMonotonicClock(int $nanoseconds = 0)` | Deterministic integer clock. Initial reading must be non-negative. |
| `ManualMonotonicClock::advance(int $nanoseconds): void` | Advance by a non-negative duration; reject overflow and negative values without changing the reading. |

Subtract readings from the same source to measure elapsed time. Do not serialize readings as wall-clock timestamps, compare unrelated clocks, or assume that every successive read is strictly greater. Do not use a frozen/manual clock for a real blocking wait unless the caller explicitly advances it. DI registers `MonotonicClockInterface` independently of PSR-20.

### Installation compatibility

This development branch prepares a version 2 release: `componenta/config` is optional at runtime. Applications that use `ConfigProvider` must explicitly require Config 3 or 4. The existing 1.x line retains its original installation contract. Calendar-time behavior and PSR-20 aliases are unchanged.

The `FrozenClock::$frozen` property also returns an independent snapshot; mutate frozen time only through `advance()` or `freeze()`. Explicit constructor reinitialization of an existing factory or frozen clock is unsupported and raises `LogicException`. These changes protect the configuration and preserve existing readable property names and public method signatures.

### Calendar boundaries and modifiers

`today()`, `tomorrow()` and `yesterday()` return the beginning of the corresponding local calendar day under PHP's timezone rules (including normalization when midnight or a whole date is skipped). They do not represent fixed 24-hour intervals. `relative()` and `FrozenClock::advance()` reject parser warnings and errors, retain PHP's valid calendar arithmetic, and preserve the configured timezone even for `@timestamp` modifiers. A failed advance does not change the frozen instant.

### Wall clock and calendar factories

| Signature | Behavior |
|---|---|
| `Clock::utc()` / `Clock::local()` | Native wall clock in UTC or the PHP default timezone captured at construction. |
| `Clock::inTimezone(DateTimeZone\|string $timezone)` | Native wall clock in an explicit timezone. `new Clock()` still defaults to UTC. |
| `TimezoneAwareInterface::$timezone` / `withTimezone(DateTimeZone\|string $timezone): static` | Timezone snapshot and immutable conversion. The result retains the clock or factory type. An unchanged timezone name returns the same instance. |
| `DateTimeFactory::utc($clock)` / `local($clock)` / `inTimezone($timezone, $clock)` | Calendar factory with optional PSR-20 source. Default source: native UTC clock. |
| `FrozenClock::fromClock(ClockInterface $clock, DateTimeZone\|string\|null $timezone = null)` | Snapshot exactly one reading; null preserves its timezone. |
| `FrozenClock::advance(string\|DateInterval $modifier)` | Apply a signed calendar interval or native relative modifier. |

`CalendarInterface` adds local-day operations and timezone conversion to PSR-20. Both datetime factories implement it via `DateTimeFactoryInterface`. External implementations of that interface must implement the three calendar methods in version 2. The live factory retains its injected clock (also after timezone conversion), reads it once per now/relative/calendar operation, and normalizes its output to the configured timezone. Source exceptions propagate. Explicit timestamp conversion does not read the source. `parse()` and `fromFormat()` retain PHP's native reference for incomplete dates or relative text; use `relative()` for source-relative operations. `FrozenClock::fromClock()` retains only an independent datetime snapshot.

`DateTimeFactoryInterface::createStrict(int $year, int $month, int $day, int $hour = 0, int $minute = 0, int $second = 0, int $microsecond = 0): DateTimeImmutable` rejects invalid components and nonexistent local times. Years 1–9999 are supported. Ambiguous repeated times follow PHP's native timezone resolution; use an explicit offset or a Unix timestamp when the exact occurrence is required. The existing `create()` deliberately retains PHP normalization.

`OffsetClock(ClockInterface $clock, DateInterval $offset)` decorates a live PSR-20 source, applying an owned signed calendar interval in the source timezone. It reads the source once per call; mutations of the originally supplied interval do not affect the clock. A calendar-day offset can be 23 or 25 elapsed hours across DST. Use monotonic time for deadlines, not an offset wall clock.

### Elapsed time and budgets

| Signature | Behavior |
|---|---|
| `new Stopwatch(MonotonicClockInterface $clock = new MonotonicClock())` | Capture one starting reading. |
| `Stopwatch::elapsedNanoseconds(): int\|float` | Current elapsed duration, frozen after stop. |
| `Stopwatch::stop(): int\|float` | Capture the final duration once; repeated calls return the same value without reading the source. |
| `Stopwatch::$isRunning` | Read-only lifecycle flag, no source read. |
| `Deadline::after(int|float $durationNanoseconds, MonotonicClockInterface $clock = new MonotonicClock())` | Start a non-negative time budget; zero is already expired. |
| `Deadline::remainingNanoseconds(): int\|float` / `isExpired(): bool` | Sample the remaining budget, clamped to zero at expiry. |

Both retain the same monotonic source. They never add an interval to an absolute tick, avoiding overflow near PHP_INT_MAX. Float readings or budgets are approximate. Durations above the native integer range may be supplied as finite floats. Invalid or backward observed readings raise RuntimeException; source exceptions propagate unchanged. A failed stop does not stop the stopwatch. Share one Deadline across successive operations to implement a time budget; no second TimeBudget class is needed. These classes do not wait or cancel work.

### Waiting

| Signature | Behavior |
|---|---|
| `SleeperInterface::sleepMicroseconds(int $microseconds): void` | Non-negative microseconds; zero is a no-op. Native interruption can return early. |
| `NativeSleeper` | One native `time_nanosleep()` call, splitting seconds and nanoseconds safely; no automatic repeat after a signal. |
| `ManualSleeper(ManualMonotonicClock $clock)` | Advance the shared clock by the exact duration; no blocking. Overflow is rejected without changing the clock. |

A consumer must recheck a monotonic Deadline after an interruptible wait. The DI provider registers CalendarInterface through DateTimeFactoryInterface and SleeperInterface through NativeSleeper. TimezoneAwareInterface has no global alias because several distinct roles implement it.

A stopwatch (and its Deadline reader) does not support overlapping samples. Recursive or Fiber-overlapping reads and stops raise `LogicException`; an unsuccessful sample leaves the previous state intact. Stopwatch and Deadline may be cloned between samples: clones share the live source but own independent sampling and stop/budget state. Cloning during a suspended sample is rejected.

Date inputs, formats and relative modifiers containing NUL bytes are invalid. They are rejected with DateTimeParseException instead of allowing PHP to ignore or truncate part of the input. Failed frozen assignments leave the existing instant unchanged.

### Development checks

Run `composer test` for the strict PHPUnit suite, `composer coverage` with PCOV/Xdebug for source coverage, and `composer mutation` for full-source Infection testing. Native adapter failure and interruption tests use isolated processes; other integration tests use real PHP clocks and sleepers. The initial mutation audit records its baseline without excluding source classes.

Elapsed-time arithmetic compares integral ticks exactly even when a source alternates between int and exactly representable float values. Subtraction is performed before any unavoidable floating-point approximation. A reading at the exclusive integer upper bound is distinct from PHP_INT_MAX. Fractional or out-of-range durations retain the limitations of native floating-point precision.

Calendar-day boundaries, including `FrozenClock::atDate()`, select the first occurrence when local midnight repeats, and the earliest valid instant of the normalized local date when midnight is skipped. Fully skipped dates retain PHP's native normalization. Native behavior is retained outside the safe integer timestamp range; `createStrict()` continues to use PHP's resolution of ambiguous local times.

Named-zone transition checks are bounded to civil years 1–9999 and a complete native integer timestamp window. Calendar-day operations retain PHP's native result outside that range. Strict `DateTimeParser` local/format parsing returns null if named-zone ambiguity cannot safely be checked; native timestamp inputs, explicit fixed offsets and UTC need no transition query. This avoids unbounded future DST extrapolation and DateRangeError on 32-bit platforms. `assertFormat()` checks format controls; `tryParseFormat()` checks actual native parse/format round trips per value.

### Strict parsing

| Signature | Result and timezone |
|---|---|
| `DateTimeParser::tryParseAbsolute(string\|DateTimeInterface\|int $value, DateTimeZone $timezone): ?DateTimeImmutable` | Absolute date in years 0001–9999 or date/time with seconds, optional 1–6 fractional digits and explicit Z or ±HH:MM. An offset-less string uses the supplied zone. Explicit offsets and datetime objects retain their own zone; integer Unix timestamps use the supplied zone. |
| `DateTimeParser::tryParseRelative(string $value, DateTimeInterface $reference): ?DateTimeImmutable` | Native PHP relative or time-only grammar evaluated against the reference. Rejects absolute calendar components, timezone changes and numeric-only strings. Retains native calendar normalization. |
| `DateTimeParser::assertFormat(string $format): void` | Rejects empty formats, NUL, unescaped parser controls and incomplete escapes. Does not establish that the native parser supports a format. |
| `DateTimeParser::tryParseFormat(string $format, string $value, DateTimeZone $timezone): ?DateTimeImmutable` | Native parsing with epoch defaults and exact output round trip. Unsupported or non-round-tripping inputs return null. |

Invalid values return null; invalid format configuration raises InvalidArgumentException. Named-zone local times must be unambiguous in absolute and formatted parsing. Formatted parsing uses PHP's native grammar rather than the fixed ISO grammar of tryParseAbsolute. Relative expressions retain PHP's calendar arithmetic. Since PHP 8.2, getLastErrors() returns false when there are no warnings or errors, so PHP 8.4+ requires no additional count checks.

A format containing an unescaped `U` token identifies an absolute instant when the exact native round trip succeeds; such inputs do not require local-time ambiguity checks. An escaped `\U` is only a literal. PHP's native parsing of combined timestamp/timezone formats must still round-trip exactly. When a format includes a named zone and offset or abbreviation, a repeated local time is accepted only if the native result round-trips exactly and the other occurrence formats differently. A minute-level offset may not distinguish historical offsets differing by seconds; such ambiguous values remain invalid.

Run `python3 tools/oracle/verify.py` for the independent nanosecond arithmetic audit. Python's standard-library Fraction provides the exact reference for a deterministic set of ordered pairs, including integer boundaries, subnormal fractions and finite out-of-range ticks. Representable results must be exact; nonrepresentable results may differ from correctly rounded binary64 by at most one ULP. Python is a development-only dependency; the runtime package does not require it. CI runs the oracle on both supported PHP versions.

The `portable-32bit` CI job uses official i386 PHP CLI images for both supported PHP versions. It asserts `PHP_INT_SIZE === 4` before running PHPUnit and the exact arithmetic oracle. The mutation runner is removed only from the disposable test manifest; the runtime dependencies and test suite are unchanged. This is a real 32-bit interpreter test, not simulated integer limits.

Deadline computes its remaining budget directly from the original and current validated monotonic readings, rather than subtracting an already rounded elapsed duration. A positive fractional remainder is preserved near the expiration boundary, including budgets near the native integer limit. Integer-only arithmetic is exact; floating-point calculations remain approximate. The reported remainder is bounded by the previous reported value to prevent upward rounding from extending a budget. Deadline and Stopwatch share an internal sampling implementation; their public method signatures are unchanged.

The independent oracle also exercises complete `Deadline` sequences near integer and binary64 boundaries. It checks exact expiration, non-increasing remaining time, exact integer-only sequences and bounded floating approximation against Python Fraction. Each sample exercises both public query methods.

The independent oracle additionally checks `Stopwatch` against exact elapsed differences over the same sequences, including non-decreasing results, exact representable durations, bounded floating error, and stable final duration without further source reads. Independent random binary64 origins and budgets extend the fixed-boundary cases.

### Independent measurement marks

`Stopwatch::markLastSample()` marks the last accepted clock reading. `elapsedSinceMarkNanoseconds()` returns the elapsed nanoseconds between that mark and the last accepted reading, without reading the clock. Initially the mark is the start. Use `elapsedNanoseconds()` to refresh the running stopwatch first. A mark does not reset total elapsed time or resume a stopped stopwatch. The mark and last accepted sample survive a rejected read; clones keep independent marks. Both methods reject overlapping sampling and incomplete initialization. The calculation uses the original monotonic readings rather than differences of rounded duration reports.

### Validate raw readings

`MonotonicReading::validate($reading, $previous = null, $integerOnly = false)` validates a finite, nonnegative, nondecreasing reading without changing its representation. The optional previous reading is a previously accepted sample of the same source, not a timestamp from another clock. Integer-only consumers (for example, exact integer-nanosecond lease arithmetic) pass `integerOnly: true`; every float is then rejected, including integral floats. The caller owns the sampling state and commits only a successful return. Invalid or regressing readings throw RuntimeException. The native source, Stopwatch and Deadline use the shared validator; no extra clock reads are introduced.
