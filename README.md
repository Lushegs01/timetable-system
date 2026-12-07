# Lecture Timetable Management System

A PHP/MySQL web application that builds weekly university lecture timetables.
Staff enter terms, courses, lecturers, cohorts, halls and availability. A
constraint-based scheduler then generates a draft that is guaranteed clash-free and
checked independently. Staff review the draft and publish it. Students, lecturers
and administrators can view, filter, print and export the published timetable.

* **Scheduling.** Hard constraints are never violated. Soft constraints (gaps, long
  teaching blocks, unwanted times, campus moves and others) are minimised with
  configurable weights. If no timetable can be produced, the diagnostics say whether
  that is *proven impossible* or whether the search *stopped at a time limit*.
* **Safety.** Generation is idempotent, locked per term, transactional and
  re-validated before publication. Every version is kept, and a failed run never
  touches the published timetable.
* **Security.** Sessions, password hashing, four roles enforced server-side, CSRF on
  every write, prepared statements only, strict Content Security Policy, rate
  limiting, an audit log and no default credentials.

---

## Contents

1. [Requirements](#requirements)
2. [Quick start (development)](#quick-start-development)
3. [Installing on XAMPP / shared hosting](#installing-on-xampp--shared-hosting)
4. [Configuration](#configuration)
5. [Database migrations](#database-migrations)
6. [Users and roles](#users-and-roles)
7. [Using the system](#using-the-system)
8. [How scheduling works](#how-scheduling-works)
9. [Security model](#security-model)
10. [Testing](#testing)
11. [Performance](#performance)
12. [Production deployment checklist](#production-deployment-checklist)
13. [Backup, restore and rollback](#backup-restore-and-rollback)
14. [Troubleshooting](#troubleshooting)
15. [Project layout](#project-layout)

Further documentation:
* [`docs/DATABASE.md`](docs/DATABASE.md) covers the schema, constraints and migration history.
* [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) covers the layers, the request lifecycle and the scheduler internals.
* [`docs/DEPLOY_VERCEL.md`](docs/DEPLOY_VERCEL.md) covers deploying on Vercel (or any Docker host) with the included `Dockerfile`.

---

## Requirements

| Component | Version |
|-----------|---------|
| PHP | 8.1 or newer (8.3 tested), with the `pdo_mysql`, `mbstring` and `json` extensions; `zip` for Excel export; `iconv` for PDF export |
| Database | MySQL 8.0.16+ or MariaDB 10.4+ (MariaDB 10.11 tested). CHECK constraints and `GET_LOCK` are used. |
| Web server | Apache (with `mod_rewrite`), Nginx or any server that can serve `public/` and run PHP |
| Composer | Only to run the test suite. The application itself has **no runtime dependencies**. |

## Quick start (development)

```bash
git clone https://github.com/Lushegs01/timetable-system.git
```

```bash
cd timetable-system
```

```bash
cp .env.example .env
```

Edit `.env` and set `APP_ENV=development`, `APP_FORCE_HTTPS=false` and your
`DB_*` credentials. Create an empty database first, for example
`CREATE DATABASE timetable_db CHARACTER SET utf8mb4`.

```bash
php bin/migrate.php up
```

```bash
php bin/create-admin.php --email=you@example.edu --name="Your Name"
```

```bash
php bin/seed-demo.php --size=small
```

```bash
php -S 127.0.0.1:8000 -t public
```

Open <http://127.0.0.1:8000> and sign in. `seed-demo.php` is optional: it adds a
synthetic term with courses, lecturers, cohorts and halls so you can try
**Generate & publish** straight away.

## Installing on XAMPP / shared hosting

The recommended setup points the web server's document root at the `public/`
folder, so code, configuration and `.env` are outside the web root.

If you cannot change the document root (for example in XAMPP's `htdocs`):

1. Copy the project to `htdocs/timetable-system`.
2. Set `APP_BASE_PATH=/timetable-system/public` in `.env`.
3. Make sure `mod_rewrite` is enabled. The root `.htaccess` then refuses
   `app/`, `config/`, `database/`, `.env`, `vendor/` and every other private path,
   and forwards everything else to `public/`. Each private folder also has its own
   `Require all denied` file, as a second layer.
4. Open `http://localhost/timetable-system/`.

The original application used `database.sql`, which *dropped and recreated the
database*. That file is gone. Upgrading an existing installation is **non-destructive**:
take a backup, then run `php bin/migrate.php up`. The old courses and the old timetable
are imported into an "Imported" academic year/term (Monday–Wednesday, 08:00–11:00,
one-hour slots, as configured before). The old timetable becomes an *unpublished* version
that you can review and publish.

## Configuration

All settings come from environment variables, usually through `.env`; see
[`.env.example`](.env.example) for the full annotated list. Real environment variables
take precedence over `.env`. `.env` is git-ignored: **never commit it**.

| Variable | Default | Purpose |
|----------|---------|---------|
| `APP_ENV` | `production` | `production` forces debug off and HTTPS on by default |
| `APP_DEBUG` | `false` | Shows exception details. Ignored when `APP_ENV=production`. |
| `APP_BASE_PATH` | *(empty)* | URL prefix when `public/` is not the document root |
| `APP_FORCE_HTTPS` | `true` in production | Redirects HTTP to HTTPS, sends HSTS and sets the Secure flag on cookies |
| `TRUST_PROXY_HEADERS` | `false` | Trust `X-Forwarded-Proto`/`-For`. Enable only behind your own reverse proxy. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SOCKET` | | Database connection |
| `DB_SSL` / `DB_SSL_CA` | `false` / *(system CAs)* | Encrypt and verify the database connection (hosted MySQL); `DB_SSL_CA` is a path or the PEM text of the provider's CA |
| `MIGRATE_ON_START` | `true` in the Docker image only | Container start-up applies pending migrations; with `INITIAL_ADMIN_EMAIL` + `TT_ADMIN_PASSWORD` it also creates the first administrator while no users exist |
| `SESSION_DRIVER` | `file` | `database` stores sessions in MySQL; required when several app instances run (Vercel, autoscaling) |
| `SESSION_IDLE_MINUTES` / `SESSION_ABSOLUTE_MINUTES` | 30 / 480 | Session timeouts |
| `LOGIN_MAX_ATTEMPTS` / `LOGIN_WINDOW_MINUTES` | 5 / 15 | Login throttling per account+IP; the per-IP limit is 6× this |
| `ALLOW_PUBLIC_VIEW` | `false` | Let anonymous visitors view and export the **published** timetable |
| `SOLVER_TIME_LIMIT_SECONDS` / `SOLVER_NODE_LIMIT` / `SOLVER_IMPROVEMENT_SECONDS` | 20 / 2,000,000 / 3 | Search budgets for one generation run |
| `SOLVER_MEMORY_LIMIT` | `512M` | `memory_limit` used during a generation request only (it is never lowered) |
| `LOG_FILE` / `LOG_LEVEL` | `storage/logs/app.log` / `info` | JSON-lines application log; `php://stderr` for container hosts |

Scheduling rules are configured **per academic term** in the UI (*Administration →
Academic terms*). These include teaching days, day start and end, start-time grid,
break, maximum sessions of a course per day, the preferred teaching period, the
back-to-back limit and the soft-constraint weights.

## Database migrations

```bash
php bin/migrate.php status
```

```bash
php bin/migrate.php up
```

```bash
php bin/migrate.php rollback --confirm-destructive
```

* Migrations live in `database/migrations/` and are recorded in `schema_migrations`.
  They run in order, each in its own step, under a database lock so two deploys
  cannot migrate at the same time.
* Migrations never drop a database or delete user data. Before adding a constraint,
  they check the existing data. If rows would violate it, they **stop and report the
  offending rows** instead of altering or deleting anything.
* `rollback` reverts only the most recent migration. The flag is required because
  reverting removes the new tables. **Back up first.**

## Users and roles

There are **no default accounts and no default passwords**. Create the first
administrator from the command line:

```bash
php bin/create-admin.php --email=admin@your-university.edu --name="Registry Admin"
```

The password is typed without echo. It must be at least 12 characters and must not
contain the e-mail name. It is never accepted as a command-line argument, because
arguments end up in shell history. For automated provisioning, set
`TT_ADMIN_PASSWORD` in the environment of that one command instead. More users are
added in the UI under *Administration → Users*.

| Permission | Admin | Officer | Lecturer | Viewer |
|------------|:-----:|:-------:|:--------:|:------:|
| View the published timetable and export it | ✓ | ✓ | ✓ | ✓ |
| View draft versions and reports | ✓ | ✓ | | |
| Manage courses, offerings, lecturers, cohorts, halls, availability, departments | ✓ | ✓ | | |
| Generate timetables, re-validate, cancel runs | ✓ | ✓ | | |
| **Publish / unpublish** | ✓ | | | |
| Academic years and terms, users, audit log | ✓ | | | |

A lecturer account linked to a lecturer record sees **their own schedule** by default.
Every check is made on the server for every request and every action. Hiding a menu
item is only cosmetic.

## Using the system

1. **Academic terms.** Create an academic year and a term, and set its teaching days,
   hours, start-time grid (for example every 30 minutes), break, preferred period,
   limits and weights. Each term has its own offerings and its own timetable versions.
2. **Reference data.** Add departments, lecturers, cohorts (student groups with sizes),
   halls (capacity, room type, campus, active flag) and courses.
3. **Course offerings.** Choose which courses run this term, with one or more lecturers
   and one or more cohorts (joint teaching). Each offering has session requirements,
   such as "2 × 90-minute lectures" or "1 × 120-minute laboratory in a lab room". A
   requirement can be limited to one of the offering's lecturers or cohorts (for
   example, separate lab groups). *Copy from another term* reuses a previous term's
   offerings.
4. **Availability.** Add *Unavailable* times (hard: never scheduled) or *Avoid* times
   (soft: a preference) for lecturers, cohorts or halls, for every term or for one term.
5. **Generate & publish.**
   1. The readiness check lists input problems that would make a timetable impossible.
   2. **Generate** creates a new *draft* version.
   3. Review the draft in the grid, its quality breakdown and its validation report.
   4. **Publish** it (admin). The previously published version is kept and can be
      re-published.
   5. If data changes later, the version is flagged *stale*. Publishing always
      re-validates against the current data and refuses a timetable that no longer
      satisfies every hard constraint.
6. **Timetable.** View it as a week grid, a single day or a list. Filter by lecturer,
   cohort, hall or course. Print it, or export it as CSV, Excel or PDF. Exports use the
   same filters and access rules as the screen.
7. **Reports.** Hall utilisation and seat fill, and lecturer and cohort workload, each
   downloadable as CSV.

## How scheduling works

### Hard constraints (never violated)

The independent validator checks each of these on the stored result before a draft is
saved, and again before publication:

* A lecturer, a cohort or a hall is never in two sessions at the same time. Intervals
  are compared exactly (start inclusive, end exclusive), so 09:00–10:30 and 10:30–12:00
  do not clash.
* Every required session is scheduled exactly as many times per week as required, with
  its exact duration.
* Sessions fall on teaching days, inside teaching hours and outside the break.
* The hall is active, of the required room type and large enough for the combined
  attendance of all cohorts in the session.
* Nobody is scheduled during an *Unavailable* block.
* The per-day limit on sessions of the same course is respected.
* The lecturers and cohorts stored with each entry still match the offering.

### Soft constraints (minimised)

The quality score is a **weighted penalty: lower is better, and 0 means every
preference is met**. It is shown per component for every version.

| Component | Measured as | Default weight |
|-----------|-------------|---------------:|
| `lecturer_gaps` | idle hours between a lecturer's sessions on a day (break excluded) | 1.0 |
| `cohort_gaps` | idle hours between a cohort's sessions on a day | 1.5 |
| `excess_consecutive` | hours a lecturer teaches back-to-back beyond the term's limit | 2.0 |
| `cohort_daily_imbalance` | per cohort, sum over days of the absolute deviation from its mean daily hours | 0.5 |
| `avoid_windows` | hours overlapping *Avoid* windows | 3.0 |
| `outside_preferred` | hours outside the preferred period | 1.0 |
| `unused_seats` | per session, the empty fraction of the hall | 1.0 |
| `campus_changes` | back-to-back moves between campuses | 2.0 |

`penalty = Σ weightₖ × amountₖ`. Weights can be changed per term.

### Search

The scheduler is a constraint-satisfaction search: depth-first search with forward
checking, dom/wdeg variable ordering, restarts, symmetry breaking and preference-ordered
values. It is followed by a local-improvement phase that only accepts moves keeping
every hard constraint. Every run is bounded by a time limit and a node limit and can be
cancelled from the UI. The outcome is one of:

| Status | Meaning |
|--------|---------|
| **succeeded** | All sessions placed. The stored result passed independent validation. |
| **infeasible** | *Proven* impossible, either by a necessary-condition check (for example "lecturer X needs 32 h but is available for 30 h", "no laboratory holds 120 students") or by an exhaustive search. The specific problems are listed. |
| **timed_out** | The search stopped at its time or node limit. **This is not a proof**, and the page says so. The best partial attempt and the blockers of the unplaced sessions are shown. |
| **cancelled / failed** | Stopped by a user, or an internal error. No entries are kept, and the published timetable is unchanged. |

## Security model

| Threat | Control |
|--------|---------|
| Credential theft / guessing | `password_hash` (bcrypt), generic error messages, constant-work comparison for unknown accounts, throttling per account+IP and per IP, audit of failures |
| Session hijacking / fixation | Cookie-only, strict-mode sessions; HttpOnly, SameSite=Lax, Secure on HTTPS; ID regenerated on login and privilege change; idle and absolute timeouts; a password change or deactivation ends the user's other sessions |
| CSRF | Per-session token required on **every** POST (form field or `X-CSRF-Token` header), compared in constant time; logout is POST-only |
| Privilege escalation | Central permission matrix checked server-side for every page **and** every action; drafts are invisible to non-staff in views and exports; the last active admin cannot be demoted |
| SQL injection | PDO with native prepared statements only (emulation off); identifiers are allow-listed constants; strict SQL mode |
| XSS | Every output escaped with `e()`; strict CSP (`script-src 'self'`, no inline script or style); CSV formula-injection guard |
| Clickjacking / sniffing | `frame-ancestors 'none'`, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS |
| Information leakage | Production errors show a reference ID only; details go to the log; secrets live only in `.env`; private folders are denied by the web server |
| Abuse / denial of service | Request size limit; solver time and node budgets; one generation per term at a time (`GET_LOCK`) |
| Repudiation | Audit log of sign-ins, data changes, generation, validation, publication and exports |

## Testing

The test suite needs PHPUnit (installed with Composer) and a **throwaway** MySQL/MariaDB
database. The suite drops and recreates every table in it, so its name must contain
"test".

```bash
composer install
```

```bash
cp .env.testing.example .env.testing
```

Edit `.env.testing` so it points at an empty database such as `timetable_test`, then:

```bash
vendor/bin/phpunit
```

```bash
vendor/bin/phpunit --testsuite unit
```

| Suite | What it covers |
|-------|----------------|
| `unit` | Solver scenarios A–K (exact overlaps, mixed durations, room types, multi-lecturer/-cohort, daily limits, availability, budgets, cancellation, determinism, local search), feasibility proofs, validator, quality scorer, validation rules, roles, CSRF, redirects, exporters, grid layout |
| `integration` | Migrations on a fresh database and on the original schema with data; lifecycle tests L–O (atomic persistence with injected failure, concurrent generation from parallel processes, idempotency, orphan recovery, stale detection, publication re-validation, cancellation) |
| `feature` | Black-box HTTP tests through PHP's built-in server in production error mode: authentication, rate limiting, sessions, the role matrix, CSRF, SQL injection, XSS, security headers, error leakage, and the full journey from an empty system to published exports through the real forms |

## Performance

`bin/benchmark.php` measures solver-only or full end-to-end generation on synthetic
datasets (`small` ≈ 30 sessions, `medium` ≈ 150, `large` ≈ 550 weekly sessions). See
[`docs/BENCHMARKS.md`](docs/BENCHMARKS.md) for the measured results and how to reproduce
them. Large, tightly packed instances can hit the time limit. They are then reported as
`timed_out`, never as impossible.

```bash
php bin/benchmark.php --sizes=small,medium,large --seeds=1,2,3
```

## Production deployment checklist

* [ ] Document root is `public/`, or the root `.htaccess` is active with `mod_rewrite`.
* [ ] `.env` has `APP_ENV=production`, `APP_DEBUG=false` and `APP_FORCE_HTTPS=true`,
      and is readable only by the web server user.
* [ ] The database user has only `SELECT, INSERT, UPDATE, DELETE` at runtime, plus
      `CREATE, ALTER, INDEX, REFERENCES, DROP` for the account that runs migrations.
* [ ] `php bin/migrate.php up` has run, and `status` shows nothing pending.
* [ ] The first admin was created with `bin/create-admin.php`.
* [ ] `storage/logs` is writable by PHP and excluded from the web root.
* [ ] PHP `max_execution_time` is at least `SOLVER_TIME_LIMIT_SECONDS +
      SOLVER_IMPROVEMENT_SECONDS + 60` (the generator also raises it itself where
      allowed), and the host allows `ini_set('memory_limit')` up to `SOLVER_MEMORY_LIMIT`
      (large terms peak at about 150–300 MB; see the benchmarks).
* [ ] HTTPS is terminated with a valid certificate. Set `TRUST_PROXY_HEADERS=true` only
      behind your own proxy.
* [ ] Database backups are scheduled (see below).

## Backup, restore and rollback

```bash
mysqldump --single-transaction --routines --triggers timetable_db > backup-$(date +%F).sql
```

```bash
mysql timetable_db < backup-2026-01-31.sql
```

* **Timetable rollback** does not need a database restore. Every generated version is
  kept, so an administrator can re-publish any earlier valid version from *Generate &
  publish*, or unpublish.
* **Schema rollback:** `php bin/migrate.php rollback --confirm-destructive` reverts the
  latest migration. Take a backup first.
* **Code rollback:** deploy the previous release. Migrations are additive, so older code
  keeps working against a newer schema only up to the migration that introduced the
  change. Restore the matching backup if you go further back.

## Troubleshooting

| Symptom | Cause / fix |
|---------|-------------|
| "Something went wrong … reference abc123" | Look up the reference in `storage/logs/app.log`. Each line is JSON. |
| Redirect loop to `https://` locally | Set `APP_FORCE_HTTPS=false` for local development. |
| Every form says "Your form has expired" | The session cookie is not being stored. On plain HTTP, `APP_FORCE_HTTPS` must be `false`; check that `APP_BASE_PATH` matches the URL. |
| "Too many failed sign-in attempts" | Wait `LOGIN_WINDOW_MINUTES`, or clear `rate_limit_hits` for that key. |
| Generation says *infeasible* | The listed problems are proofs. Add capacity, relax the per-day limit, extend the hours or remove unavailability. |
| Generation says *timed out* | Not a proof. Raise `SOLVER_TIME_LIMIT_SECONDS`, coarsen the start-time grid, relax constraints, or add halls. |
| "A timetable is already being generated" | Another run holds the term's lock. Wait, or cancel it from its version page. A crashed run's lock is released automatically with its DB connection. |
| Migration stops with "rows violate …" | Fix or remove the listed rows (for example duplicate hall names), then run `up` again. |
| Excel export fails | Enable PHP's `zip` extension. |

## Project layout

```
app/
  Auth/            roles & permissions, login, rate limiting
  Controllers/     thin HTTP controllers (one per area)
  Database/        migrator, problem importer
  Export/          CSV, XLSX and PDF writers
  Repositories/    all SQL lives here (prepared statements)
  Scheduling/      solver, feasibility proofs, validator, quality scorer, data model
  Services/        business logic, generation/publication lifecycle, audit
  Support/         bootstrap pieces: env, config, DB, session, CSRF, HTTP, views, errors
  Validation/      input validation
bin/               migrate, create-admin, seed-demo, benchmark (CLI only)
config/app.php     configuration read from the environment
database/migrations/
docs/
includes/          page header/footer
public/            web root: entry points, css, js
templates/         views (escaped output, no inline script/style)
tests/             Unit, Integration, Feature (+ Support helpers and fixtures)
```
