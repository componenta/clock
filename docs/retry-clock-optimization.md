# Clock sampling optimization for Retry

Status: candidate, not a release.

The public monotonic contracts are unchanged. Read, validation, monotonic comparison and sample commit now run in one internal method, under the same reentrancy guard. Only floating readings require a nonfinite check; negative values and native failures remain errors. No integer narrowing, change of units, special trusted-source bypass or loss of mixed-representation precision. Stopwatch and Deadline still use NanosecondArithmetic for exact shared comparison and subtraction.

The regression suite exercises both consumers of the shared sampler, including equality, rejected readings, retention of the last valid sample, and recovery. The existing precision oracle, native i386 matrix and lifecycle tests remain required.

A paired benchmark measures native reads, stopwatch construction plus two native/manual samples, and deadline construction plus two manual samples. Seven alternating fresh-process rounds, 100000 calls each, fixed source checks and result validation. No timing threshold in the functional tests; retain the optimization only if the measured benefit justifies the change. The original source is pinned to 155f2d68490f7c3c276502dfcebd7a6642541903. No main changes or release.

## Independent measurement marks

The existing Stopwatch now exposes `markLastSample()` and `elapsedSinceMarkNanoseconds()`. Both operate on the last successfully validated raw sample and perform no source read. The mark initially denotes the start; marking never changes total elapsed time or the stopped state. Invalid samples leave the mark and accepted sample unchanged. Clones have independent marks; overlapping reads and incomplete initialization are rejected. The calculation delegates to the existing shared exact/mixed-representation nanosecond arithmetic, rather than subtracting two potentially rounded elapsed reports.

This addition is required by Retry: its RED case at `d10a8ceb1b1f810f72f34cc16a1b9f13df965382` reproduced an early retry on all three platforms when PHP converted an integer tick to a float before subtraction (999,999 ns became 1,000,448 ns). With a fractional stopwatch origin, subtracting rounded elapsed durations can also discard the original interval. Clock RED at `b6ffb67d4382d80434e98753c8f9caa931ab0f3b` demonstrates the absent mark API. The new implementation has no second clock, deadline or arithmetic implementation. The additive Clock 2.1 requirement for unpublished consumers is provisional; no release authorized.

## Final verification of the sampling and mark revision

At `636aa2d4273f0a0658f1a0410acaeb2fcc4755a6`, all ten [quality jobs](https://github.com/componenta/clock/actions/runs/48627156660) passed, including native i386 PHP 8.4 and 8.5, the precision oracle, standalone installations and the paired benchmark. The coverage run executed 287 tests (2 existing skips), 2282 assertions, 479/506 lines (94.66%). Infection generated 758 mutations: 677 killed, 80 survived and one timeout; strict score 89.31%. The main baseline [audit](https://github.com/componenta/clock/actions/runs/48147917037) measured 470/497 lines (94.57%), 656/737 killed, 80 survived and one timeout, strict score 89.01%. No mutation exclusions or lowered gate. The pre-existing residual audit remains open; 90% strict MSI is not yet reached.

The downstream Retry [CI](https://github.com/componenta/retry/actions/runs/48627415142) confirmed the raw-sample wait correction across three configurations: 71 tests / 31422 assertions, 100% coverage and 184/197 strict mutants, no timeouts. Both CQRS consumers passed their exact pinned-source CI, including four complete/interrupted Lock/Retry topology scenarios. The additive Clock version 2.1 is still provisional and unpublished.

## Shared raw-reading validation for Lock

RED at `905a78a10b5fd33762893ad5c1a9b0db47da679b` ([run](https://github.com/componenta/clock/actions/runs/48644772737)) failed the three new tests on the missing MonotonicReading API. The common stateless validator now owns finite, nonnegative and nondecreasing checks, including the integer-only option required by Lock's pre-existing TTL representation. The native clock retains the special hrtime failure check, and MonotonicInterval retains its reentrancy guard and last accepted sample. Both call the shared validator. This keeps domain ownership and commit timing outside the stateless validator, allowing MemoryLockManager to check its process identity before accepting a raw sample. No new clock interface or duplicate source adapter. The exact mixed-representation comparison still belongs to NanosecondArithmetic. The API is additive to the provisional unpublished Clock 2.1 branch. The existing native i386, precision, mutation and benchmark suites remain active.
