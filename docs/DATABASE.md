# Database

The schema is built **only** by the tracked migrations in `database/migrations/`
(`php bin/migrate.php up`). All tables use InnoDB and utf8mb4. Times of day are stored as
**minutes after midnight** (`SMALLINT`), so durations other than whole hours and exact
interval arithmetic are straightforward. Timestamps are stored in UTC.

## Entity overview

```
academic_years 1─* terms 1─* course_offerings *─1 courses *─0..1 departments
                     │              ├─* offering_lecturers *─1 lecturers ─0..1 departments
                     │              ├─* offering_cohorts   *─1 cohorts   ─0..1 departments
                     │              └─* session_requirements (type, count, duration, room type,
                     │                                        optional lecturer / cohort override)
                     ├─* availability_blocks (lecturer | cohort | hall; unavailable | avoid; optional term)
                     ├─* timetable_generations 1─* timetable_entries ─* timetable_entry_lecturers
                     │                                              └─* timetable_entry_cohorts
                     └── published_generation_id ─> timetable_generations
halls          (capacity, room_type, campus, is_active)
users          (role, password_hash, lecturer_id) ; audit_log ; rate_limit_hits ; schema_migrations
legacy_timetable (the pre-migration timetable, kept read-only for audit and rollback)
```

## Tables

| Table | Purpose / notable columns |
|-------|---------------------------|
| `departments` | `code` (unique), `name`, `faculty` |
| `lecturers` | `name`, `email` (unique), `staff_number` (unique), `department_id` |
| `cohorts` | Student groups: `name` (unique), `size` (CHECK 1–100000), `programme`, `level` |
| `halls` | `name` (unique), `capacity` (CHECK), `room_type` ENUM(lecture_hall, laboratory, computer_lab, seminar_room, studio, other), `campus`, `is_active` |
| `courses` | `code` (unique), `title`, `department_id`. The legacy `lecturer_id`, `cohort_id` and `duration_hours` are kept nullable, are no longer used, and remain for rollback. |
| `academic_years` | `name` (unique), optional dates |
| `terms` | Per-term scheduling rules: `teaching_days` (SET), `day_start_minute`, `day_end_minute`, `slot_minutes` ∈ {5,10,15,20,30,45,60}, optional break, `max_course_sessions_per_day` (0 = no limit), `max_consecutive_minutes`, preferred window, `soft_weights` (JSON), `status`, `published_generation_id` |
| `course_offerings` | A course taught in a term; unique (`course_id`, `term_id`) |
| `offering_lecturers`, `offering_cohorts` | Many-to-many: joint teaching and combined cohorts |
| `session_requirements` | `session_type` ENUM(lecture, laboratory, practical, tutorial, seminar), `sessions_per_week` 1–20, `duration_minutes` 5–720, `required_room_type`, optional `lecturer_id` / `cohort_id` restricting the requirement to one of the offering's lecturers or cohorts |
| `availability_blocks` | Exactly one of `lecturer_id` / `cohort_id` / `hall_id`; `day`, `start_minute`, `end_minute`; `kind` = `unavailable` (hard) or `avoid` (soft); `term_id` NULL means every term |
| `timetable_generations` | One row per generation run (a *version*): `status` (running, succeeded, infeasible, timed_out, cancelled, failed), `validation_status`, `request_token` (unique, for idempotency), `input_fingerprint` and `validated_fingerprint` (for stale detection), metrics (`search_nodes`, `duration_ms`, `peak_memory_kb`), `quality_penalty` and `quality_breakdown`, `diagnostics`, `validation_report`, `cancel_requested`, who and when for generation and publication |
| `timetable_entries` | One scheduled session, with **snapshots** of course code and title, hall name, capacity, type and campus, and attendance. Published timetables stay readable even if reference data is later edited or deleted. |
| `timetable_entry_lecturers`, `timetable_entry_cohorts` | Who attends each entry (FK plus a name snapshot) |
| `users` | `email` (unique), `password_hash`, `role` ENUM(admin, officer, lecturer, viewer), `is_active`, `lecturer_id`, `password_changed_at` (session invalidation stamp), `last_login_at` |
| `audit_log` | `user_id`, `action`, `entity_type`, `entity_id`, `details` (JSON), `ip_address`, `created_at`. Intentionally has no foreign keys, so history survives deletions. |
| `rate_limit_hits` | Hashed throttle keys with timestamps |
| `schema_migrations` | Applied migrations and when |

## Integrity rules enforced by the database

**CHECK constraints**

| Constraint | Rule |
|------------|------|
| `chk_terms_window` | `day_end_minute > day_start_minute`, both within 0–1440 |
| `chk_terms_slot` | `slot_minutes IN (5,10,15,20,30,45,60)` |
| `chk_terms_break` | break start and end are both NULL, or both set with end > start |
| `chk_terms_dates`, `chk_academic_years_dates` | end date after start date |
| `chk_halls_capacity`, `chk_cohorts_size` | positive and bounded |
| `chk_req_sessions`, `chk_req_duration` | 1–20 sessions per week; 5–720 minutes |
| `chk_avail_window`, `chk_entries_interval` | valid minute intervals with end > start |
| `chk_entries_attendance`, `chk_generations_counts` | non-negative / positive counts |

**Foreign keys.** These follow one principle: *you cannot delete something a timetable or
an offering depends on, but deleting history-only references is safe.*

* `RESTRICT`: removing a lecturer or cohort still assigned to an offering, a course still
  offered, a term that has offerings or versions, or an academic year that has terms. The
  UI explains why the delete was refused.
* `CASCADE`: an offering's assignments and requirements; a version's entries;
  availability blocks of a deleted resource.
* `SET NULL`: entry references to halls, courses, lecturers and cohorts. The snapshot
  columns keep the published timetable readable. Also used for `published_generation_id`
  and user references.

**Unique keys.** These cover course code, hall name, cohort name, lecturer e-mail and
staff number, department code, academic-year name, (year, term name), (course, term)
offering, user e-mail and the generation request token.

**Indexes.** These support the hot paths:
* `timetable_entries (generation_id, day, start_minute)` for grid rendering and validation;
* `timetable_generations (term_id, started_at)` and `(term_id, status)` for history and
  locking checks;
* FK indexes on all join tables;
* `halls (room_type, capacity)` for hall matching;
* `availability_blocks` per resource;
* `audit_log (created_at)` and `(action)`.

Some rules that MySQL cannot express are enforced by the services and covered by tests:
* exactly one resource per availability block, because MySQL forbids CHECKs on columns
  with cascading FKs;
* a requirement's lecturer or cohort override must belong to its offering;
* the last active administrator cannot be removed.

## Migration history

| Migration | Summary | Rollback |
|-----------|---------|----------|
| `0001_baseline_schema` | Creates the original four tables if missing, so both fresh installs and existing databases converge | drops nothing that existed before |
| `0002_users_audit_rate_limits` | `users`, `audit_log`, `rate_limit_hits` | drops these tables |
| `0003_academic_structure_and_integrity` | Departments, academic years, terms; new columns, unique keys and CHECKs on reference tables. Stops and lists offending rows if existing data violates a new rule. | removes the added keys, columns and tables |
| `0004_scheduling_model` | Offerings, many-to-many assignments, session requirements, availability. Imports legacy course assignments into an "Imported" term that reproduces the previous settings (Mon–Wed, 08:00–11:00, 60-minute slots, one session per course per day). | drops the new tables; legacy columns are untouched |
| `0005_timetable_versions` | Versioned generations and entries with snapshots; the publication pointer. The legacy `timetable` is imported as an unpublished version and renamed `legacy_timetable`. | renames `legacy_timetable` back and drops the version tables |
| `0006_sessions` | `sessions` table for `SESSION_DRIVER=database` (shared sign-ins when several app instances run, e.g. on Vercel). | drops `sessions` |

Each migration is re-runnable: it checks for existing tables, columns and indexes first.
Migrations run under `GET_LOCK('tt_migrate')`, and each one is recorded only after it
succeeds.
