# Clock sampling optimization for Retry

Status: candidate, not a release.

The public monotonic contracts are unchanged. Read, validation, monotonic comparison and sample commit now run in one internal method, under the same reentrancy guard. Only floating readings require a nonfinite check; negative values and native failures remain errors. No integer narrowing, change of units, special trusted-source bypass or loss of mixed-representation precision. Stopwatch and Deadline still use NanosecondArithmetic for exact shared comparison and subtraction.

The regression suite exercises both consumers of the shared sampler, including equality, rejected readings, retention of the last valid sample, and recovery. The existing precision oracle, native i386 matrix and lifecycle tests remain required.

A paired benchmark measures native reads, stopwatch construction plus two native/manual samples, and deadline construction plus two manual samples. Seven alternating fresh-process rounds, 100000 calls each, fixed source checks and result validation. No timing threshold in the functional tests; retain the optimization only if the measured benefit justifies the change. The original source is pinned to 155f2d68490f7c3c276502dfcebd7a6642541903. No main changes or release.

## Independent measurement marks

The existing Stopwatch now exposes `markLastSample()` and `elapsedSinceMarkNanoseconds()`. Both operate on the last successfully validated raw sample and perform no source read. The mark initially denotes the start; marking never changes total elapsed time or the stopped state. Invalid samples leave the mark and accepted sample unchanged. Clones have independent marks; overlapping reads and incomplete initialization are rejected. The calculation delegates to the existing shared exact/mixed-representation nanosecond arithmetic, rather than subtracting two potentially rounded elapsed reports.

This addition is required by Retry: its RED case at `d10a8ceb1b1f810f72f34cc16a1b9f13df965382` reproduced an early retry on all three platforms when PHP converted an integer tick to a float before subtraction (999,999 ns became 1,000,448 ns). With a fractional stopwatch origin, subtracting rounded elapsed durations can also discard the original interval. Clock RED at `b6ffb67d4382d80434e98753c8f9caa931ab0f3b` demonstrates the absent mark API. The new implementation has no second clock, deadline or arithmetic implementation. The additive Clock 2.1 requirement for unpublished consumers is provisional; no release authorized.
