# Migration guide — backup, apply, validate, roll back (MariaDB 10.4.32, XAMPP / Windows)

> **Status of these files:** written and statically checked only. They have **not** been run against any
> MariaDB server by the author (the build environment has no database). Run them on a COPY first.

## 0. Before you start
- Stop writes: close the Android app, stop the PHP server (`Ctrl+C` in its window) and do not use the admin site.
- Keep XAMPP **MySQL (MariaDB)** running. The supplied scripts use `E:\xampp\mysql\bin` (matching this project's XAMPP installation). Verify that `mysql.exe` and `mysqldump.exe` exist there and are valid before running any script.
- In `database\tools\` copy `my_migration.cnf.sample` to `my_migration.cnf` and put your DB user/password in it (git-ignored; never share it).
- **The `.bat` scripts and SQL have not been executed by the author.** Read each script header first.

## 1. Backup (mandatory)
```bat
cd /d C:\path\to\working_copy\database\tools
backup_db.bat
```
Creates `database\backups\smart_career_db_YYYYMMDD_HHMMSS.sql` (`--single-transaction --routines --triggers --events`, single database, no `USE` line). Also ZIP-copy the whole project folder.

## 2. Verify the backup in a NEW scratch database
```bat
verify_backup.bat ..\backups\smart_career_db_YYYYMMDD_HHMMSS.sql
```
Optional arguments: `[scratch_db] [source_db]` (defaults `smart_career_db_restore_test`, `smart_career_db`). The backup path may contain spaces, parentheses or `&` (every use of it is quoted; the path is stored quoted in the marker).

**The verified-backup marker** is what lets `apply_migrations.bat` touch the live database. It is four files in `database\backups\`: `last_verified_backup.txt` (the backup path, written **last**), `last_verified_backup.sha256`, `last_verified_source_db.txt`, `last_verified_fingerprints.txt`.
- **All four are deleted at the very first action of every run**, before arguments are even checked, so an old marker can never survive a new attempt. If they cannot be deleted the run stops (exit 6).
- They are re-created **only after every check passed**, and every failure path deletes them again. The backup file is hashed (SHA-256, `certutil`, through one validated subroutine `:readsha`) before the restore and again at the end; if it changed in between, no marker is written.
- **Hash handling:** `certutil -hashfile` may print upper- or lower-case hexadecimal. `:readsha` accepts both (`[0-9a-fA-F]`), requires **exactly 64 hexadecimal characters** (anything else, including the old space-separated Windows 7 format, an empty value, 63 or 65 characters or a non-hex character, fails closed), and hashes are compared **case-insensitively**, so a marker written with one case still matches a later run that prints the other.
- A second run with the same scratch name stops with exit 2 (scratch exists) **and removes the marker**: re-verifying needs a new scratch name.

What it checks, each reported separately: **[1/3]** all 14 original tables exist in the restored copy (exit 3); **[2/3]** row counts of all 14 tables, source vs restore, as a MATCH / MISMATCH table (exit 4); **[3/3]** a SHA-256 content fingerprint of every column of all 14 tables (including `assessment_attempts.status`), computed on the source and on the restore and compared with `fc` (exit 5).
- **Fingerprint completeness / truncation:** each table's fingerprint is SHA-256 over the ordered per-row SHA-256 hashes, and the SQL checks that the concatenated list has exactly 64 characters per row. If `GROUP_CONCAT` was truncated the row prints `INCOMPLETE` and the run fails (exit 5); a missing table row in either output also fails.
- **Source stays read-only:** only `SELECT`/`SET` statements are sent, and every connection that can read the source starts with `--init-command="SET SESSION TRANSACTION READ ONLY"` (server-side enforcement). If your client rejects that option the script fails closed; remove the option only after telling me.
- **Never drops or overwrites** anything: scratch exists → stop (exit 2); refuses a scratch name equal to the source, `smart_career_db` or a system database; refuses a backup containing `USE` / `CREATE DATABASE` lines.
- SQL helper files are run only by input redirection (`mysql.exe ... < file.sql`); the mysql client command `SOURCE` is not used. Fingerprints are an integrity comparison computed by SQL on your server, not an independent proof.

## 3. Rehearse on the restored copy FIRST
```bat
apply_to_restore_test.bat          :: same as: apply_migrations.bat smart_career_db_restore_test
```
Order inside the copy: run `validation\pre_migration_checks.sql` on it (**before** applying, so a baseline and preflight status exist in the copy) → `apply_to_restore_test.bat` → `validation\post_migration_checks.sql` → `validation\cascade_delete_test.sql`. Everything must be PASS / as expected before you consider the live database.

## 4. Pre-migration validation (run it on the copy, then again on the live database)
Run `validation\pre_migration_checks.sql` (phpMyAdmin SQL tab, or `mysql.exe --defaults-extra-file=tools\my_migration.cnf <db> < validation\pre_migration_checks.sql`).
The canonical `pre_migration_checks.sql` uses the qualified MariaDB 10.4-safe preflight INSERT; do not run an older copy with the unqualified `SELECT check_name, problem_count...` projection. The companion `pre_migration_checks_mariadb104.sql` is retained as an identical reference copy.\n\nThe canonical `pre_migration_checks.sql` uses the qualified MariaDB 10.4-safe preflight INSERT. Do not run an older copy containing the unqualified `SELECT check_name, problem_count...` projection. The companion `pre_migration_checks_mariadb104.sql` is retained as a reference copy.\n\nIt stores, once (first run wins): the baseline of all **14 original tables including both token tables** (row count + SHA-256 fingerprint of every original column, with a `complete` flag), every attempt's status, and (section 10) the **recorded result of 16 preflight checks** in `migration_preflight_v2` (MariaDB 10.4, InnoDB, data-quality problems, name collisions, baseline complete). The preflight rows are frozen once the migration ledger exists, so re-running the file later cannot overwrite them.
The expected row counts are captured from the target database at the first baseline run; do not assume historical sample counts. Confirm all 16 preflight rows have `passed = 1`. The migration resolves every qualifying expired legacy in-progress attempt (not a hard-coded attempt ID); other attempts remain untouched.
The fingerprint is an integrity comparison computed by SQL on your server, not an independently authenticated proof. Session time zone is pinned to `+00:00` in the validation scripts so timestamps render identically.

## 5. Apply
```bat
apply_migrations.bat <target_db> [start_from] [resume_partial]
```
**`target_db` is required; there is no default** (no argument shows the usage and exits). The database must already exist; the script never creates or drops one. Names: letters/digits/underscore, system databases refused. In order, stopping at the first problem:
1. **Reads the migration ledger** (`schema_migrations`). A version it does not know, or a gap (e.g. 003 recorded but 002 not), is refused.
2. **Skips every migration already recorded.** It always starts at the first *unrecorded* migration. `start_from` is only a safety assertion: a value **higher** than the first unrecorded migration would skip a required one and is **refused**; a lower value is harmless.
3. **Pre-migration gate** (`validation\preflight_gate_pre.sql`, after 002 is recorded `preflight_gate_post.sql`): checks the *recorded* status, not just that a table exists — baseline has 14 complete fingerprints, all 16 preflight checks passed, **every original table still equals the baseline fingerprint**, every attempt still has its baseline status; after 002 the **only** accepted change is an attempt that was `in_progress` and is now `abandoned` with `finalize_reason = legacy_interrupted_expired`, legacy model, never submitted, no result, no saved answers **and an individually matching `admin_audit_log` record for that attempt** (action `legacy_attempt_marked_abandoned`, entity type `assessment_attempt`, entity id = the attempt id, details showing `original_status` `in_progress`, exactly one). Any other status change, a missing / mismatching / duplicated audit record, or an extra change is reported; several qualifying attempts are fine, each needs its own record; no attempt appeared or vanished. Any reason is printed and nothing runs.
4. **Actual schema state**: the next migration must find the database clean (`NNN:NONE`). `PARTIAL` or `COMPLETE`-but-unrecorded means an earlier run failed half-way and it is **not re-run blindly** (see section 5b). Later migrations must also be clean. (003 and 004 are data migrations with their own probes; the others are probed through `information_schema`.)
5. **Live database only (`smart_career_db`)** additionally requires a marker that is **still valid**: all four files present; the backup file exists and its SHA-256 equals the recorded one; the marker was written for this database; and on a fresh start (nothing recorded in the ledger yet) the live data is **identical to what was verified** (fingerprints compared with `fc`) — so a marker from before any later write, failed verification or changed backup cannot authorise a migration. Then you must type exactly `APPLY TO LIVE smart_career_db`.
6. **Applies each migration, then re-reads the ledger**, which must equal exactly the migrations applied so far; a migration that finishes without error but is not recorded, or any ledger mismatch, stops immediately. At the end the ledger must equal exactly `000`–`007`.
Failure handling is explicit: one command per line, no `&` chaining, no parenthesised blocks, an `if errorlevel 1 goto` after every external command, and no loop over migrations; after the first failure no later migration is attempted.
phpMyAdmin alternative for the migrations themselves: import the files one by one in order (utf8mb4) — but then none of the checks above run.
| # | File | Effect |
|---|---|---|
| 000 | helpers | `schema_migrations`, helper procedures |
| 001 | schema_core | 18 new tables |
| 002 | alter_existing | new columns, enum `abandoned`, nullable `question_id`, RESTRICT FKs |
| 003 | backfill_legacy | all four existing roles remain available; legacy questions snapshotted; attempt metadata; version links; history |
| 004 | legacy_attempt_resolution | eligible expired legacy attempts → `abandoned` (**no result created**), one audit row per attempt, lock backfill |
| 005 | constraints | unique attempt numbering, attempt FKs |
| 006 | triggers | immutable versions; results cannot be UPDATEd or DELETEd; one active attempt; terminal status |
| 007 | legacy_bridge | triggers that keep the existing PHP consistent until Phase 2 |

### 5b. Safe recovery after a failed migration (never just re-run)
MariaDB DDL is not transactional, so a failed migration can leave objects behind while the ledger (written last) does not record it.
1. Run `apply_migrations.bat <db>` again. It reads the ledger and the real schema, prints e.g. `003:PARTIAL`, and stops without running anything. (`NONE` = nothing left behind, so a plain re-run is allowed.)
2. **Preferred:** discard that database copy and rehearse again from a fresh `verify_backup.bat` run. For the live database, restore the verified backup yourself — this tooling never drops or restores the live database.
3. Only if you decide to continue: `apply_migrations.bat <db> <NNN> <NNN>` (third argument = the next unrecorded migration). It prints the state report and requires the exact phrase `RESUME PARTIAL NNN ON <db>` (on the live database also `APPLY TO LIVE smart_career_db`). The migration files are written to be re-runnable, but that is a human decision, not an automatic one.
4. After any recovery run `validation\post_migration_checks.sql`.

## 6. Post-migration validation
Run `validation\post_migration_checks.sql`. Section 1 compares all 14 original tables with the baseline (row count + fingerprint). Section 1b compares every attempt's status: the **only** accepted differences are qualifying attempts that were `in_progress` in the baseline and are now `abandoned` with `finalize_reason = legacy_interrupted_expired` (each shown as `APPROVED CHANGE` with its own audit record). Section 2 must show PASS on every row (15 triggers, constraints, snapshots, invariants). Then run the trigger self-tests at the bottom of the file, one at a time (each must fail with error 1644).
**Cascade cleanup test (scratch copy only):** `validation\cascade_delete_test.sql` proves that deleting a student still cascades through attempts to results although direct result deletion is now blocked. Not yet run by the author; if PART A failed on your server, see the file header (session switch `@sc_allow_result_delete`).
When accepted, run `validation\cleanup_baseline.sql`.

## 7. What happens to eligible legacy attempts
- Migration 003 backfills each legacy attempt's role, duration, deadline and attempt number.
- Migration 004 changes only legacy attempts that are still `in_progress`, past their deadline, have no saved answers and have no result: `status='abandoned'`, `finalize_reason='legacy_interrupted_expired'`.
- Each affected attempt retains its assigned questions, `started_at`, `submitted_at` (NULL), student and assessment. **No `assessment_results` row or score is created.**
- The original state is saved in `admin_audit_log` (action `legacy_attempt_marked_abandoned`, entity type `assessment_attempt`, entity id = attempt id). **The audit insert is idempotent:** it is skipped for an attempt that already has an audit record with the same action, entity type and entity id, and the status UPDATE does not depend on the audit table. So if an earlier run inserted the audit record but failed before the UPDATE, a confirmed recovery run adds **no duplicate audit record and still performs the UPDATE**. The state probe reports `004:PARTIAL` in that half-finished state, and also when any attempt has more than one audit record (needs a human).
- Legacy attempts remain readable through the legacy model. Its questions are pinned to immutable version snapshots.
- Any in-progress legacy attempt that does not meet every condition is left untouched and reported by the post-migration checks.

## 8. Rollback strategy
1. **Preferred, always safe:** restore the dump taken in step 1 (`mysql.exe ... smart_career_db < backup.sql` after dropping/renaming the broken DB — only with your decision; this tooling never drops it for you).
2. **Step-wise rollback** (only while no new-bank data exists): run `rollback\NNN_rollback.sql` in **reverse** order 007 → 000 (run against the same explicit database; use the mysql client directly, e.g. `mysql.exe --defaults-extra-file=tools\my_migration.cnf <db> < rollback\007_rollback.sql`). Each file refuses to run if a later migration is still recorded, and refuses if rows exist that the older structure cannot hold. Rollback 002 restores the original FKs (including the original CASCADE). Rollback 001 refuses to drop tables containing content unless you run `SET @sc_force_drop_content = 1;` first in the same session.
3. DDL in MariaDB is **not transactional**, so a failed migration can leave a half-applied step; each file is written so it can be re-run safely, and the ledger records only completed files.

## 9. MariaDB 10.4.32 compatibility review
| Feature used | Minimum MariaDB | Note |
|---|---|---|
| `ADD/DROP COLUMN IF [NOT] EXISTS` | 10.0.2 | used in 002 and rollbacks |
| `CREATE INDEX IF NOT EXISTS`, `DROP INDEX IF EXISTS` | 10.1.4 | |
| `DROP FOREIGN KEY IF EXISTS` | 10.0.2 | |
| `DROP TRIGGER IF EXISTS`, `SIGNAL` | 5.5 / 10.1 | message from a local variable inside procedures |
| `CHECK` constraints inside `CREATE TABLE` | 10.2.1 (enforced) | not added via ALTER |
| Window function `ROW_NUMBER() OVER` | 10.2.0 | used once, in a temporary table |
| `SHA2()`, `GREATEST()`, `CONCAT_WS()`, `GROUP_CONCAT(... ORDER BY ... SEPARATOR)`, `CHAR(31 USING utf8mb4)` | ≤ 10.0.5 | fingerprints; `group_concat_max_len` raised per session |
| mysql client reading SQL from standard input (`mysql.exe ... < file.sql`, including `DELIMITER` lines in trigger/procedure files) | all | the documented way to restore mysqldump files; used for every SQL file. `SOURCE` is not used. Not executed by the author. |
| `information_schema.CHECK_CONSTRAINTS` | 10.2.22 | informational |
| Composite foreign keys, `ON DELETE RESTRICT/SET NULL/CASCADE` | all | |
| `utf8mb4_general_ci` | all | same as existing tables |
| `SET SESSION TRANSACTION READ ONLY` (via mysql `--init-command`) | 10.0 | read-only sessions for everything that only reads; if a client rejects it the scripts fail closed |
| `INSERT ... SELECT ... ON DUPLICATE KEY UPDATE ... VALUES()`, `SELECT ... FROM DUAL WHERE`, `COUNT(DISTINCT a, b)` | all | preflight record, gates, state probes |

Deliberately **not** used: generated columns, JSON columns/functions, `RETURNING`, `RENAME COLUMN`, `SKIP LOCKED`, `->`/`->>`, `ENFORCED`, MySQL 8 collations, expression defaults, roles. `tools/static_check.py` scans for these and passed.
**Highest-risk statements to watch on first run** (cannot be proven without a server): the dynamic `ALTER` inside `sc_add_fk`; the composite FKs in `question_set_items`; `MODIFY ... status ENUM` on `assessment_attempts`; the temporary-table window query in 003; `SIGNAL` in triggers; the trigger bodies in 007 (several triggers on one table/event are allowed from MariaDB 10.2.3). A failure in any of them stops that file with an error and changes nothing further; send me the exact error text.

## 10. Testing scope: what was actually verified
- **Static checks** — `python tools\static_check.py --dump C:\path\to\smart_career_db.sql --full` (**FULL**: needs your original dump, which is deliberately **not** in this package; also accepted: the `SC_DUMP` environment variable). Without the dump the script runs a **LIMITED** validation and prints exactly which check groups were **SKIPPED** (e.g. the 24 of 44 foreign keys that touch original tables, fingerprint coverage of the original columns, generator equality), labels the result LIMITED and never prints "FULL". With `--full` and no usable dump it prints the skipped list and exits **3**, claiming nothing. Exit 0 = passed, 1 = a check failed, 3 = full validation requested but impossible. Checks: SQL syntax balance, banned constructs, foreign keys, fingerprint coverage and consistency, trigger/rollback consistency, preflight/gate/probe wiring, batch-style rules, SHA-256 handling rules, and it runs both suites below.
- **Batch simulation** — `python tools\batch_tests.py` (**49 scenarios**; add `--selftest` to deliberately break the scripts 23 ways and require detection): the real `.bat` files run through `tools\batch_sim.py` against a **fake mysql.exe**. New in round 4: certutil output in upper, lower and mixed case end to end (verify → marker → live apply, including a case change between the two), 63/65-character, non-hex, old space-separated and empty hash output (verify rejects before creating a scratch database; apply refuses the live database), an invalid or different second hash at the end of verification, and tampered or malformed marker hashes.
- **SQL logic tests** — `python tools\sql_logic_tests.py` (**19 tests**; `--selftest` mutates the SQL 14 ways): the **exact SQL text** of migration 004, `preflight_gate_post.sql` and `state_probe_004.sql` is read from the files, translated mechanically for SQLite and executed on fixture data. It covers: first run; re-run after completion; the half-finished recovery (audit inserted, UPDATE missing → no duplicate audit and the UPDATE still happens); repeated inserts; several qualifying attempts each audited exactly once while non-qualifying ones are untouched; unrelated audit rows not suppressing the required one; the gate passing one or several approved transitions that each have their own record; reporting a missing, wrong-action, wrong-entity-type, wrong-id, wrong-details, other-attempt's or duplicated audit record; reporting unauthorized status changes (including NULL `finalize_reason`, saved answers, a result, a versioned or already-submitted attempt); not silently accepting an extra change; and the probe states. **This engine is SQLite, not MariaDB**: it proves the predicates, not MariaDB parsing or semantics. (It found a real bug while being written: a NULL `finalize_reason` made `NOT (...)` evaluate to NULL and hid an unauthorized change; fixed with `COALESCE`.)
- **This is a simulation of my understanding of `cmd.exe` and of the scripts' decisions. It is NOT a Windows run.** It does not prove that `cmd.exe`, `findstr`, `fc`, `certutil` or the real `mysql.exe` behave as modelled, and no SQL is executed. The simulator already caught one real script bug during development (marker path quoting in an `if` comparison).
- **Additional limitations recorded in round 4:** `findstr` character-class ranges are collation-based, so `[0-9a-fA-F]` was chosen so that the union is exactly the hexadecimal digits and the 64-character check is separate; I could not confirm this on a Windows locale. All `.bat` files now use **CRLF** line endings (LF-only batch files can break label lookup in `cmd.exe`; a static rule enforces it, and copying them through a tool that rewrites line endings would reintroduce the problem). Migration 004 was edited **in place** because no migration has been applied anywhere; if you applied an older copy of 004 on any scratch database, discard that copy and re-restore, because the ledger will (correctly) refuse to run 004 again.
- **Not verified by anyone yet:** every `.bat` on Windows; every SQL statement on MariaDB 10.4.32 (including `INSERT ... SELECT` with a subquery on the target table in migration 004); the cascade-delete behaviour; the gate/probe/preflight SQL on a real server.

## 10b. What `static_check.py` proves — and does not
Proves: balanced quotes/parentheses; the embedded fingerprint view equals the generator output and fingerprints **every column of all 14 original tables** (attempt status excepted); all 15 triggers are dropped by their rollbacks and counted in the post-check; the `.bat` files contain their safety rules (no database drop, explicit live target, live safeguards, scratch-exists stop, row-count and fingerprint comparison with their error checks, **no `SOURCE` command anywhere**, helper SQL fed only by redirection) and the restore-verification fingerprint SQL equals the generator output and covers every column of all 14 tables; every migration has a rollback, a ledger insert and a prerequisite guard; none of the banned constructs; all 44 foreign keys reference existing tables/columns with **identical types**; all new tables are InnoDB + utf8mb4_general_ci.
Does **not** prove: that statements execute on MariaDB 10.4.32, that data satisfies constraints on your live database, or trigger behaviour. Those need the live run described above.

## 11. Next safe test (staged; nothing here touches the live database except Stage B reading it)
**Stage A — no database at all.** From `database\` (needs Python 3): `python tools\static_check.py --dump C:\path\to\smart_career_db.sql --full`, `python tools\batch_tests.py`, `python tools\batch_tests.py --selftest`, `python tools\sql_logic_tests.py`, `python tools\sql_logic_tests.py --selftest`. Expect exit code 0 for each and the words `FULL VALIDATION PASSED`, `49 scenarios, 0 failed`, `all deliberate breakages were detected`, `19 tests, 0 failed`, `all deliberate mutations were detected`.
**Stage B — read-only on the live database, creates one scratch database.** Stop all writes. `tools\backup_db.bat`, then `tools\verify_backup.bat <that backup file>`. Expect the three checks to pass and `Verified-backup marker written`. Send me the console output. Do **not** continue if anything differs.
**Stage C — scratch database only** (`smart_career_db_restore_test`): run `validation\pre_migration_checks.sql` on it (all 16 preflight rows `passed = 1`), then `tools\apply_to_restore_test.bat`, then `validation\post_migration_checks.sql` (every row PASS or APPROVED CHANGE with its audit record), then `validation\cascade_delete_test.sql` PART A/B/C.
**Stage D — the live database: do not run anything until the Stage B and C results have been independently reviewed.**
If any step fails, do not re-run it: send the console output (and `type` of the state report the script prints) so the recovery in section 5b can be decided.
