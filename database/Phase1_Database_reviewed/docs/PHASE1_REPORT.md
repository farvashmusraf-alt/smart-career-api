# Phase 1 report — Database architecture and migrations

## 1. Honest status
| Item | Status |
|---|---|
| Migrations 000–007, rollbacks 000–007, validation SQL, Windows tooling, docs | **Written** |
| Static checks, FULL mode: `python tools/static_check.py --dump <path>/smart_career_db.sql --full` (syntax balance, banned constructs, 44 FKs type-checked, fingerprint coverage of every column of all 14 original tables, 15 triggers vs rollbacks/post-check, preflight/gate/probe wiring, batch-style and SHA-256 rules, simulation and SQL logic suites). The dump is **not** in the package: without it the script reports **LIMITED** validation, lists every skipped check group, and `--full` exits 3 | **FULL validation passed here with the original dump** (exit 0); limited mode and the exit-3 behaviour were also tested |
| SQL logic tests (`tools/sql_logic_tests.py`): the exact SQL of migration 004, the post gate and the 004 probe executed on fixture data, 19 tests + a 14-mutation self-test | **Passed — executed in SQLite, NOT MariaDB** |
| Column names used in migrations/validation verified against the real dump schema | **Passed** (scripted) |
| Backup of project (1,053 files, SHA-256 manifest, restore-compared) | **Done and verified** |
| All original project files unchanged after Phase 1 | **Verified** (sha256 manifest) |
| Batch-flow simulation: the real `.bat` files interpreted by `tools/batch_sim.py` against a FAKE mysql.exe, 49 scenarios (marker lifecycle, certutil upper/lower/invalid hash output, ledger, gate, partial-state refusal, live safeguards, stop-on-first-failure) plus a self-test that breaks the scripts 23 ways | **Passed — a simulation of my understanding of cmd.exe, NOT a Windows run** |
| Executed against MariaDB 10.4.32 (migrations, triggers, FKs, validation, rollback) | **NOT DONE — no database in the build environment.** Must be run on a disposable copy first. |
| `.bat` scripts executed on Windows (cmd.exe, findstr, fc, certutil, real mysql.exe) | **NOT DONE** |
| Live database changed by me | **No.** Nothing was run against any live database. |

## 1b. Review rounds 1-4
Round 1: four safety issues (`REVIEW_FIXES_ROUND1.md`). Round 2: removed the unverified `SOURCE` client command, added source-vs-restored fingerprints (`REVIEW_FIXES_ROUND2.md`). Round 3: marker lifecycle in `verify_backup.bat`; ledger-aware, gate-checked, recovery-safe `apply_migrations.bat`; static rules and a simulation suite (`REVIEW_FIXES_ROUND3.md`). Round 4: validated upper/lower-case SHA-256 parsing; audit-backed post gate; idempotent migration 004 audit insert; reproducible static check (`--dump`/`--full`); SQLite logic tests of the exact SQL (`REVIEW_FIXES_ROUND4.md`). The `.bat` scripts and all SQL remain **unexecuted** (no Windows, no MariaDB in the build environment).

## 2. Facts verified from the dump (not assumed)
Server 10.4.32-MariaDB (dump header). 14 tables. Rows: admins 1, admin_tokens 10, assessments 4, assessment_attempts 4, assessment_results 3, attempt_questions 100, career_roles 4, learning_resources 3, questions **200**, skills 36, students 5, student_answers 60, student_careers 2, student_tokens 13.
- Questions: 4 assessments × (15 Easy, 25 Medium, 10 Hard); all correct answers valid A–D; all options distinct; no NULL explanations; max option length 87; every question's skill belongs to its assessment's role.
- Attempts: 1–3 completed, **4 in progress** (student 1, assessment 1, started 2026-11-05 12:36:02, 50 assigned, 0 answers, no result). Results 1–2: 5/5 correct; result 3: 6 correct, 44 wrong, 0 unanswered.
- `student_careers`: student 1 → role 1, student 5 → role 2; UNIQUE per student.
- Already unique in the original: `assessment_results.attempt_id`; `(attempt_id, question_id)` on `attempt_questions` and `student_answers`.
- **Hazard found:** `attempt_questions_ibfk_2` is `ON DELETE CASCADE` to `questions` (deleting a question deletes assignment history). Fixed in 002.
- **Quirk found:** `questions` and `student_answers` have no ENGINE/CHARSET clause in the dump (phpMyAdmin export quirk). Pre-check 2b reports their real engine/collation.

## 3. Changed-file list (all NEW; no existing file modified)
`database/migrations/` (006 changed in review round 1) 000_helpers, 001_schema_core, 002_alter_existing, 003_backfill_legacy, 004_legacy_attempt_resolution, 005_constraints, 006_triggers, 007_legacy_bridge
`database/rollback/` 000–007 `_rollback.sql`
`database/validation/` pre_migration_checks, post_migration_checks, sets_check, cleanup_baseline, cascade_delete_test, preflight_gate_pre, preflight_gate_post, state_probe_structure (generated), state_probe_003, state_probe_004; `pre_migration_checks.sql` now also records the preflight status
`database/tools/` backup_db.bat, verify_backup.bat, verify_restore_tables.sql, verify_restore_counts.sql, verify_restore_fingerprints.sql (generated), apply_migrations.bat, apply_to_restore_test.bat, my_migration.cnf.sample, generate_fingerprint_view.py, generate_state_probe.py, batch_sim.py, batch_tests.py, sql_logic_tests.py, static_check.py
`database/docs/` DATABASE_ARCHITECTURE.md, MIGRATION_GUIDE.md, PHASE1_REPORT.md, PHP_DB_IMPACT_AUDIT.md, REVIEW_FIXES_ROUND1.md, REVIEW_FIXES_ROUND2.md, REVIEW_FIXES_ROUND3.md, REVIEW_FIXES_ROUND4.md; `database/.gitignore`
Backups (kept outside the project tree): `01_working_copy_before_changes.zip` (original upload) and `02_project_snapshot_before_phase1.zip` + `.sha256`.

## 4. Preserved
All existing students, admins (and tokens), career selections, 200 questions, assessments, 4 attempts (incl. 4 and its 50 assigned questions), 3 results, 60 answers, skills, learning resources. Proof after you run it: `post_migration_checks.sql` compares all 14 original tables (including both token tables) with the pre-migration baseline by row count and a SHA-256 fingerprint of every original column, and compares every attempt's status; the only accepted difference is the approved attempt 4 transition. The fingerprint is an integrity comparison computed by SQL on your server, not an independently authenticated proof.
Migration 004 changes only qualifying expired legacy in-progress attempts to `abandoned`, **with no result or score created**, and audit-logs each original state. On the historical reference dump this was attempt 4; the migration is not hard-coded to that ID. The transition is reversible by `rollback/004_rollback.sql`.

## 5. New objects
**18 new tables** + the migration ledger (see DATABASE_ARCHITECTURE.md §3). **New columns:** career_roles(3), assessment_attempts(8), attempt_questions(1), student_answers(1), assessment_results(2), student_careers(3). **Changed:** attempt status enum + `abandoned` (NOT NULL); `question_id` NULLable on two tables; 2 FKs CASCADE→RESTRICT. **15 triggers** (6 in 006, 9 in 007), 4 helper procedures (`sc_begin_migration`, `sc_require_migration`, `sc_require_absent`, `sc_add_fk`).

## 6. Deviations from the approved plan (and why)
1. Attempt 4 becomes `abandoned` with **no** zero-score result — per your instruction (plan had `timed_out` + result).
2. No `student_role_state` table: the lock lives on `student_careers` (already one row per student).
3. `career_selection_history` kept, since `student_careers` is UNIQUE per student and cannot hold history.
4. No generated column for the one-active-attempt rule (FK-cascade restriction on base columns can't be verified here); lock row + trigger used.
5. No PHP migration runner; SQL files self-record in `schema_migrations`, applied by `apply_migrations.bat` or phpMyAdmin.
6. Seeds (curriculum, 400 questions, sets, learning content) are **not** part of Phase 1; they follow as migrations 007+ in their phases. Schema is ready for them.
7. The "updated full database SQL export" cannot be produced honestly without running the migrations; it will be generated by `mysqldump` after you (or I, in an environment with MariaDB) apply them.

## 7. Limitations / risks
- Nothing has run on a real MariaDB. Highest-risk statements are listed in MIGRATION_GUIDE §9; the first real run is the real test.
- Triggers block student-facing edits to saved results and finished-attempt status by design; fixing a mistaken result later requires dropping `trg_result_no_update` deliberately.
- Cascading deletes (e.g. deleting a student) are not expected to fire triggers; if your server behaves differently the delete would fail loudly, not silently.
- Existing PHP still targets the old model. Audit result in `PHP_DB_IMPACT_AUDIT.md`: submit/start/select-role keep working; migration 007 fills the new columns and pins versions for rows the old code writes. Behaviour changes: legacy `delete_question.php` can no longer delete any question that has a snapshot (i.e. all existing ones), and the old PHP does not set the role lock. Phase 2/7 replace these with archive/versioning and API-side locking.
- The set 15/25/10 rule can't be a plain constraint; it is checked by `sets_check.sql` and the Phase 2 publish guard.

## 8. What I need from you before Phase 2
Run, on a **copy** first: backup → verify_backup → pre_migration_checks → apply_migrations → post_migration_checks, then send me any errors or any non-PASS rows (copy/paste the result text). I will not proceed to Phase 2 until you have reviewed this output.


## Current package-audit notes (2026-11-18)

- The operational preflight file is `validation/pre_migration_checks.sql`; it must use the qualified MariaDB 10.4-safe INSERT/UPSERT form. Do not use an older copy with an ambiguous unqualified projection.
- All four existing roles (Software Developer, Web Developer, Python Developer, Data Analyst) must remain available/selectable. Migration 003 and the post-migration role checks enforce that requirement.
- The historical row counts above describe the original reference dump only. They are not hard-coded expectations for a later test/rehearsal database; the baseline is captured from the actual target.
- Static and simulated tests are not a substitute for Windows `cmd.exe` and real MariaDB 10.4.32 execution. No migration has been applied by this review.
