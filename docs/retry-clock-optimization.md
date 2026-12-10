# Clock sampling optimization for Retry

Status: candidate, not a release.

The public monotonic contracts are unchanged. Read, validation, monotonic comparison and sample commit now run in one internal method, under the same reentrancy guard. Only floating readings require a nonfinite check; negative values and native failures remain errors. No integer narrowing, change of units, special trusted-source bypass or loss of mixed-representation precision. Stopwatch and Deadline still use NanosecondArithmetic for exact shared comparison and subtraction.

The regression suite exercises both consumers of the shared sampler, including equality, rejected readings, retention of the last valid sample, and recovery. The existing precision oracle, native i386 matrix and lifecycle tests remain required.

A paired benchmark measures native reads, stopwatch construction plus two native/manual samples, and deadline construction plus two manual samples. Seven alternating fresh-process rounds, 100000 calls each, fixed source checks and result validation. No timing threshold in the functional tests; retain the optimization only if the measured benefit justifies the change. The original source is pinned to 155f2d68490f7c3c276502dfcebd7a6642541903. No main changes or release.
