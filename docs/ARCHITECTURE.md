# Architecture

## Layers

```
public/*.php  ──>  Controllers  ──>  Services  ──>  Repositories  ──>  PDO (MySQL/MariaDB)
 (entry point)      (HTTP only)      (rules,        (all SQL,
                                      transactions,  prepared
                                      audit)         statements)
                                         │
                                         └──>  Scheduling (pure PHP, no I/O):
                                               Problem, FeasibilityChecker, Solver,
                                               QualityScorer, TimetableValidator
templates/*.php  <── View (isolated scope, escaped output)
```

* **Entry points** (`public/*.php`) contain two lines: load `app/bootstrap.php` and call
  a controller.
* **Kernel::page($permission)** runs first on every request. It:
  1. enforces HTTPS;
  2. starts a hardened session (timeouts, user re-check);
  3. sends security headers and the CSP;
  4. enforces the POST size limit;
  5. verifies CSRF on every POST and returns 405 for other methods;
  6. checks the permission (401 redirects to the login page with a safe `next`; 403 is
     returned otherwise).
* **Controllers** parse input, call one service method and either redirect
  (Post/Redirect/Get, with a flash message) or render a template. Validation errors
  re-render the form with the submitted values and per-field messages.
* **Services** hold the business rules. Every write is audited. Multi-step changes run in
  transactions (`Database::transaction`, which supports nesting).
* **Repositories** are the only place that contains SQL. Table and column names come
  from class constants and allow-lists; values are always bound.
* **Scheduling** is a pure, deterministic library. It has no database or global state,
  so it is unit-tested directly and benchmarked in isolation.

## Generation lifecycle (`TimetableGenerationService`)

1. **Idempotency.** The form carries a one-time `request_token`. A repeated submission
   returns the first run (`request_token` is UNIQUE).
2. **Lock.** `GET_LOCK('tt_generate_term_<id>', 0)`. A second concurrent request is
   refused immediately. The lock belongs to the DB connection, so it is released when a
   crashed PHP process loses its connection.
3. **Recovery.** Rows left `running` without the lock are marked `failed`.
4. **Record.** A `running` generation row is committed, so history shows the attempt.
5. **Pre-checks.** `FeasibilityChecker` finds problems that *prove* infeasibility. The
   run ends as `infeasible` with those diagnostics.
6. **Solve.** The search is bounded by time and node budgets. Cancellation is polled from
   the database twice a second at most.
7. **Persist atomically.** In one transaction the service:
   1. inserts the entries and their snapshots;
   2. **re-reads them from the database**;
   3. validates them with the independent `TimetableValidator`;
   4. marks the run `succeeded`.

   Any failure rolls back every entry, and the reason is recorded outside the
   transaction.

The term's `published_generation_id` is never modified by generation.

## Publication (`TimetablePublicationService`)

`publish()` runs in one transaction. It:

1. locks the generation and the term rows (`FOR UPDATE`);
2. reloads the *current* input data;
3. re-validates the stored entries;
4. switches the pointer, but only if the entries are still valid.

A rejection is recorded (validation report, audit) and the old publication stays as it
was. `freshness()` compares the stored `validated_fingerprint` with a SHA-256
fingerprint of the current scheduling input. A mismatch means *stale*, and staff
additionally get a live re-validation.

## Solver internals (`app/Scheduling/Solver.php`)

* **Model.** There is one variable per required weekly session. A value is a pair (start
  time on the term's grid, suitable hall). Static filtering removes values that break
  teaching hours, the break, room type, capacity or *unavailable* blocks.
* **Occupancy.** Each lecturer-day, cohort-day and hall-day is a bit mask over grid slots;
  a session occupies `ceil(duration / slot)` slots. All starts are grid-aligned, so this
  is exact, and the validator double-checks it with real minute intervals.
* **Search.** The search is an iterative DFS (no recursion limit) with:
  * **forward checking** via support counters, applied and undone symmetrically;
  * **dom/wdeg** variable ordering (conflict-weighted);
  * value ordering by soft cost plus an adjacency bonus;
  * **geometric restarts** (cutoff × 1.5, randomised tie-breaking from a fixed seed, so
    runs are reproducible);
  * **symmetry breaking** between identical sessions of the same requirement;
  * the daily per-course limit as a counting constraint.
* **Completeness.** If the domains were never truncated and no restart cut the search
  short, an exhausted search is a proof of infeasibility (`INFEASIBLE`). Otherwise the
  result is `BUDGET_EXHAUSTED` or `NOT_FOUND_INCOMPLETE`, which are never presented as
  proofs.
* **Improvement.** Hill climbing relocates single sessions to lower the weighted penalty,
  and accepts only moves that keep every hard constraint.
* **Diagnostics.** For unplaced sessions in the best partial attempt, the solver counts
  what blocked each candidate time (lecturer busy, cohort busy, hall busy, daily limit)
  and names the blocking lecturers and cohorts.

## Why not a third-party solver?

The production target is commodity PHP hosting (XAMPP, shared hosting) with no
extensions or services beyond PDO. A focused CSP solver with forward checking and
restarts solves the realistic sizes in seconds (see `docs/BENCHMARKS.md`). The solver
sits behind `Problem` and `SolverResult`, so a MILP or CP-SAT backend could replace it
without touching the rest of the application.
