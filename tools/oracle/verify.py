"""Independent exact arithmetic oracle. Uses only Python's standard library."""

import json
import math
import random
import subprocess
from fractions import Fraction
from pathlib import Path


DRIVER = Path(__file__).with_name('driver.php')
MAX = int(subprocess.check_output(['php', '-r', 'echo PHP_INT_MAX;'], text=True))
LIMIT = float(MAX + 1)
FLOAT_MAX = float.fromhex('0x1.fffffffffffffp+1023')
RNG = random.Random(79336)

# Include adjacent representable numbers around the integer boundary, exact
# binary fractions, subnormal values, and values that do not fit native ints.
integers = [0, 1, 2, 3, 999, 1000, MAX - 2048, MAX - 1, MAX]
integers += [2**k + delta for k in [31, 52, 53, 62] for delta in [-1, 0, 1]
             if 0 <= 2**k + delta <= MAX]
floats = [0.0, 0.25, 0.5, 1.0, 1.25, 1.5, 1.75, 100.125,
          float.fromhex('0x0.0000000000001p-1022'), FLOAT_MAX]
for anchor in [1.0, 2.0**31, 2.0**52, 2.0**53, LIMIT, LIMIT * 2, FLOAT_MAX]:
    floats += [math.nextafter(anchor, 0.0), anchor]
    higher = math.nextafter(anchor, math.inf)
    if math.isfinite(higher):
        floats.append(higher)
floats += [float(value) for value in integers]
values = list(dict.fromkeys((type(value), value) for value in integers + floats))
anchors = [value for _, value in values]

pairs = [(left, right) for left in anchors for right in anchors]
for _ in range(6000):
    left = RNG.randrange(MAX + 1)
    right = RNG.randrange(MAX + 1)
    pairs.extend([(left, right), (left, float(right)), (float(left), right), (float(left), float(right))])
for _ in range(6000):
    # Deliberately include both tiny fractional and very large finite ticks.
    exponent = RNG.randrange(-1074, 1024)
    value = math.ldexp(RNG.random(), exponent)
    other = RNG.choice(anchors)
    pairs.extend([(value, other), (other, value)])

payload = ''.join(json.dumps(pair, allow_nan=False) + '\n' for pair in pairs)
result = subprocess.run(['php', str(DRIVER)], input=payload, text=True, capture_output=True, timeout=60)
if result.returncode != 0 or result.stderr:
    raise SystemExit(f'PHP oracle driver failed ({result.returncode}):\n{result.stderr}\nOutput tail:\n{result.stdout[-1500:]}')
lines = result.stdout.splitlines()
if len(lines) != len(pairs):
    raise SystemExit(f'Expected {len(pairs)} results; got {len(lines)}')

exact = approximate = one_ulp = 0
for index, ((left, right), line) in enumerate(zip(pairs, lines), 1):
    comparison, difference, accepted = json.loads(line)
    a, b = Fraction(left), Fraction(right)
    expected_comparison = (a > b) - (a < b)
    expected_difference = abs(a - b)
    expected_acceptance = [a >= b, type(left) is int and a >= b]
    if accepted != expected_acceptance:
        raise SystemExit(f'Pair {index}: wrong reading validation for {left!r}, {right!r}: {accepted}, expected {expected_acceptance}')
    if comparison != expected_comparison:
        raise SystemExit(f'Pair {index}: incorrect ordering for {left!r}, {right!r}: {comparison}')
    if not math.isfinite(difference) or difference < 0:
        raise SystemExit(f'Pair {index}: invalid difference {difference!r}')
    actual = Fraction(difference)
    if expected_difference.denominator == 1 and expected_difference <= MAX:
        # Exact integer differences in range must not be rounded away.
        exact += 1
        if actual != expected_difference:
            raise SystemExit(f'Pair {index}: lost exact integer difference: {left!r}, {right!r}: {difference!r}')
        if type(left) is int and type(right) is int and type(difference) is not int:
            raise SystemExit(f'Pair {index}: integer inputs returned a non-integer difference')
    else:
        rounded = float(expected_difference)
        if Fraction(rounded) == expected_difference:
            exact += 1
            if actual != expected_difference:
                raise SystemExit(f'Pair {index}: lost representable difference: {left!r}, {right!r}: {difference!r}')
        else:
            approximate += 1
            # Native floating arithmetic may round an intermediate. The
            # result must be within one representable step of exact rounding.
            if abs(actual - Fraction(rounded)) > Fraction(math.ulp(rounded)):
                raise SystemExit(f'Pair {index}: excessive floating error: {left!r}, {right!r}: {difference!r}')
            if actual != Fraction(rounded):
                one_ulp += 1

print(f'Independent nanosecond oracle: {len(pairs)} ordered pairs passed (PHP_INT_MAX={MAX})')
print(f'  exact: {exact}; approximate: {approximate}; within one ULP of correctly rounded: {one_ulp}')
print(f'Independent MonotonicReading oracle: {2 * len(pairs)} general and integer-only validation decisions passed')


# Public Deadline contract: test monotone sequences near arithmetic boundaries.
# Derive the expected duration and expiration from exact rational arithmetic,
# never from the implementation's intermediate elapsed-time representation.
def neighbors(value):
    floor = int(value)
    for tick in (floor - 1, floor, floor + 1):
        if 0 <= tick <= MAX:
            yield tick
    try:
        rounded = float(value)
    except OverflowError:
        return
    for tick in (math.nextafter(rounded, 0.0), rounded, math.nextafter(rounded, math.inf)):
        if 0 <= tick and math.isfinite(tick):
            yield tick


def sequence(origin, duration):
    start = Fraction(origin)
    budget = Fraction(duration)
    candidates = [origin]
    for boundary in (start, budget, start * 2, budget / 2, start + budget, Fraction(MAX) + 1):
        candidates.extend(neighbors(boundary))
    # Keep both numeric representations of an equal tick where available.
    unique = {(type(tick), tick) for tick in candidates if Fraction(tick) >= start}
    ticks = [tick for _, tick in sorted(unique, key=lambda item: (Fraction(item[1]), item[0] is float))]
    return [origin, duration, ticks]


budgets = [sequence(origin, duration) for origin in anchors for duration in anchors]
for _ in range(3000):
    origin = RNG.choice(anchors + [RNG.randrange(MAX + 1)])
    duration = RNG.choice(anchors + [RNG.randrange(MAX + 1)])
    budgets.append(sequence(origin, duration))
# Exercise independently sampled binary64 values, not just combinations of
# fixed anchors and native integers. The seed and sequence ordering are fixed.
for _ in range(1000):
    origin = math.ldexp(RNG.random(), RNG.randrange(-1074, 1024))
    duration = math.ldexp(RNG.random(), RNG.randrange(-1074, 1024))
    budgets.append(sequence(origin, duration))
# Separate all-integer sequences demonstrate the exact integer contract.
for _ in range(1000):
    origin = RNG.randrange(MAX + 1)
    duration = RNG.randrange(MAX + 1)
    ticks = sorted({origin, MAX, min(MAX, origin + duration), min(MAX, origin + duration + 1)})
    budgets.append([origin, duration, ticks])

payload = ''.join(json.dumps(case, allow_nan=False) + '\n' for case in budgets)
result = subprocess.run(['php', str(DRIVER.with_name('deadline-driver.php'))], input=payload, text=True, capture_output=True, timeout=60)
if result.returncode != 0 or result.stderr:
    raise SystemExit(f'Deadline oracle driver failed ({result.returncode}):\n{result.stderr}\nOutput tail:\n{result.stdout[-1500:]}')
lines = result.stdout.splitlines()
if len(lines) != len(budgets):
    raise SystemExit(f'Expected {len(budgets)} deadline sequences; got {len(lines)}')

samples = exact_samples = 0
for index, ((origin, duration, ticks), line) in enumerate(zip(budgets, lines), 1):
    actual = json.loads(line)
    if len(actual) != len(ticks):
        raise SystemExit(f'Budget {index}: incomplete sample sequence')
    start, budget = Fraction(origin), Fraction(duration)
    previous = budget
    previous_elapsed = Fraction(0)
    integral = type(origin) is int and type(duration) is int
    for tick, (remaining, expired, elapsed) in zip(ticks, actual):
        samples += 1
        integral = integral and type(tick) is int
        expected = max(Fraction(0), budget + start - Fraction(tick))
        value = Fraction(remaining)
        if expired is not (expected == 0) or (value == 0) != (expected == 0):
            raise SystemExit(f'Budget {index}: incorrect expiration for {origin!r}, {duration!r}, {tick!r}: {remaining!r}, {expired!r}')
        if not 0 <= value <= previous:
            raise SystemExit(f'Budget {index}: increasing or out-of-range remainder at {tick!r}: {remaining!r}')
        if integral:
            if value != expected or type(remaining) is not int:
                raise SystemExit(f'Budget {index}: lost integer precision at {tick!r}: {remaining!r}')
            exact_samples += 1
        elif value != expected:
            # A previous rounded remainder can conservatively cap a later
            # value. Bound that approximation by one binary64 step.
            rounded = float(expected)
            if abs(value - Fraction(rounded)) > Fraction(math.ulp(rounded)):
                raise SystemExit(f'Budget {index}: excessive floating error for {origin!r}, {duration!r}, {tick!r}: {remaining!r}, expected {expected}')
        previous = value

        expected_elapsed = Fraction(tick) - start
        elapsed_value = Fraction(elapsed)
        if elapsed_value < previous_elapsed:
            raise SystemExit(f'Stopwatch {index}: decreasing elapsed time at {tick!r}: {elapsed!r}')
        if type(origin) is int and type(tick) is int and type(elapsed) is not int:
            raise SystemExit(f'Stopwatch {index}: integer inputs returned non-integer elapsed time')
        if expected_elapsed.denominator == 1 and expected_elapsed <= MAX:
            if elapsed_value != expected_elapsed:
                raise SystemExit(f'Stopwatch {index}: lost exact integer elapsed time at {tick!r}')
        else:
            rounded_elapsed = float(expected_elapsed)
            if Fraction(rounded_elapsed) == expected_elapsed:
                if elapsed_value != expected_elapsed:
                    raise SystemExit(f'Stopwatch {index}: lost representable elapsed time at {tick!r}')
            elif abs(elapsed_value - Fraction(rounded_elapsed)) > Fraction(math.ulp(rounded_elapsed)):
                raise SystemExit(f'Stopwatch {index}: excessive floating error at {tick!r}: {elapsed!r}')
        previous_elapsed = elapsed_value

print(f'Independent Deadline oracle: {samples} samples across {len(budgets)} sequences passed; {exact_samples} integer-contract samples')
print(f'Independent Stopwatch oracle: {samples} elapsed samples and {len(budgets)} stopped-state checks passed')
