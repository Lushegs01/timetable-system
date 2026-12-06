# Benchmarks

Every number below was **measured** with `bin/benchmark.php` on 2026-12-06. Nothing is
estimated. Rerun the script on your own hardware: absolute times will differ.

**Machine:** cloud VM with 4 vCPU (Intel Xeon @ 2.10 GHz), PHP 8.3.6 CLI (no OPcache JIT)
and MariaDB 10.11.14 on the same host. Single-threaded.

**Datasets:** synthetic data from `DatasetGenerator`, deterministic per seed. The week
is Mon–Fri, 08:00–18:00, with a 30-minute start grid, a 13:00–14:00 break and at most
one session of a course per day. Sessions last 60, 90 or 120 minutes, plus laboratory
sessions that need lab rooms.

| Size | Departments | Cohorts | Lecturers | Halls (labs) | Weekly sessions |
|------|------------:|--------:|----------:|-------------:|----------------:|
| small | 1 | 4 | 6 | 5 (1) | 30–35 |
| medium | 4 | 16 | 32 | 15 (3) | 144–156 |
| large | 10 | 50 | 100 | 38 (8) | 532–567 |

**Budget:** 20 s search time limit, 5,000,000 nodes, 2 s local improvement.

## Solver only (in memory)

`php -d memory_limit=1G bin/benchmark.php --sizes=small,medium,large --seeds=1,2,3,4,5 --time=20`

Time includes the search, up to 2 s of local improvement, and nothing else. *valid* is
the independent validator's verdict on the result.

| size | seed | sessions | status | ms | nodes | peak MB | penalty | valid |
|------|-----:|---------:|--------|---:|------:|--------:|--------:|:-----:|
| small | 1 | 30 | solved | 94 | 70 | 6 | 13.54 | yes |
| small | 2 | 30 | solved | 210 | 57 | 6 | 9.78 | yes |
| small | 3 | 30 | solved | 129 | 60 | 6 | 21.08 | yes |
| small | 4 | 35 | solved | 76 | 58 | 6 | 18.11 | yes |
| small | 5 | 30 | solved | 43 | 53 | 6 | 19.11 | yes |
| medium | 1 | 144 | solved | 1,327 | 411 | 20 | 60.41 | yes |
| medium | 2 | 144 | solved | 1,190 | 479 | 24 | 60.53 | yes |
| medium | 3 | 156 | solved | 1,033 | 258 | 24 | 101.00 | yes |
| medium | 4 | 150 | solved | 1,603 | 385 | 28 | 74.66 | yes |
| medium | 5 | 150 | solved | 980 | 362 | 28 | 65.09 | yes |
| large | 1 | 546 | solved | 3,763 | 2,122 | 142 | 394.26 | yes |
| large | 2 | 532 | solved | 4,067 | 2,331 | 162 | 352.24 | yes |
| large | 3 | 560 | **budget_exhausted** | 20,347 | 42,880 | 162 | – | – |
| large | 4 | 553 | solved | 4,758 | 4,207 | 162 | 370.28 | yes |
| large | 5 | 567 | **budget_exhausted** | 20,269 | 35,840 | 162 | – | – |

## End to end (database, full lifecycle)

`php bin/benchmark.php --mode=e2e --sizes=small,medium,large --seeds=1,2 --time=20`

Each dataset is imported into MariaDB as a new term. The measured time covers:

* loading the problem from the database and the feasibility pre-checks;
* the solve and local improvement;
* the transactional insert of the entries and their snapshots;
* re-reading the stored entries, independent validation and the status update.

*queries* is the exact number of SQL statements executed. It grows linearly with the
number of sessions (about 3 per session: the entry plus its lecturer and cohort link
rows).

| size | seed | sessions | status | ms | nodes | peak MB | queries | penalty | valid |
|------|-----:|---------:|--------|---:|------:|--------:|--------:|--------:|:-----:|
| small | 1 | 30 | succeeded | 236 | 90 | 6 | 109 | 9.04 | yes |
| small | 2 | 30 | succeeded | 471 | 80 | 10 | 109 | 3.78 | yes |
| medium | 1 | 144 | succeeded | 2,357 | 807 | 38 | 452 | 56.98 | yes |
| medium | 2 | 144 | succeeded | 2,544 | 1,170 | 52 | 452 | 48.21 | yes |
| large | 1 | 546 | succeeded | 10,184 | 23,253 | 248 | 1,670 | 650.63 | yes |
| large | 2 | 532 | succeeded | 4,093 | 2,313 | 280 | 1,617 | 687.54 | yes |

A separate run of `large` seed 2 started with PHP's common default `memory_limit=128M`
and succeeded in 4.7 s with a 264 MB peak, because the generator raises the limit to
`SOLVER_MEMORY_LIMIT` for that request.

## Reading the results

* **Small and medium terms**, which are realistic for one faculty, solve in about 1–2.5 s
  end to end. Most of that is the bounded improvement phase.
* **Large terms** (about 550 weekly sessions across 10 departments) solved in 7 of the 10
  measured runs, in 4–10 s. Two seeds in the solver-only run **did not finish within
  20 s**. They are reported as `budget_exhausted` / `timed_out`, which says *not
  proven impossible*, and not as infeasible. Raising the time limit, coarsening the
  start-time grid or adding rooms are the documented remedies. The scheduler is not
  guaranteed to solve every large, tightly packed instance within the default budget.
* The same seed gives different results between modes, because the database assigns
  different IDs and so the tie-breaking order differs. Each individual mode is
  deterministic for a given input (see `SolverTest::testDeterministicAndGeneratedDatasetsValidate`).
* **Memory** grows with the size of the search domain: about 160 MB (solver only) and
  about 250–280 MB (end to end) for the large datasets. Shared hosts that forbid
  raising `memory_limit` above 128 MB should keep terms at "medium" size or split them
  by faculty.
* **Penalties** differ between the two modes for the same seed, because local
  improvement is time-bounded and starts from different solutions. The numbers are
  comparable within a row, not across rows.
