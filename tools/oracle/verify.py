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
    comparison, difference = json.loads(line)
    a, b = Fraction(left), Fraction(right)
    expected_comparison = (a > b) - (a < b)
    expected_difference = abs(a - b)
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
