# Review round 4 — change report

Scope: the six items of the round-4 review. No Android/PHP file and no original project file was changed (1,053-file SHA-256 manifest verified). **No SQL, migration or script was executed against your live database, nothing was executed on Windows or MariaDB**, and Phase 2 was not started.

## Honest summary of what was and was not tested
| Kind of test | Result | What it proves / does not prove |
|---|---|---|
| `static_check.py --dump <dump> --full` (FULL, with the original dump) | **passed**, exit 0 | static properties only; not a database run |
| `static_check.py` without the dump (LIMITED) | **passed**, exit 0, **5 check groups listed as SKIPPED** (24 of 44 FKs, fingerprint coverage, generator equality ×2, 14-table-name equality), labelled "NOT a full validation" | never claims FULL |
| `static_check.py --full` without the dump, and with a wrong file | **exit 3**, nothing claimed | |
| `batch_tests.py` | **49 scenarios, 0 failed** | SIMULATION of the batch flow with a fake mysql.exe; **not Windows** |
| `batch_tests.py --selftest` | **23 of 23** deliberate breakages detected; the four `.bat` files restored **byte-for-byte (CRLF preserved)** | |
| `sql_logic_tests.py` | **19 tests, 0 failed** | exact SQL text executed in **SQLite, not MariaDB** |
| `sql_logic_tests.py --selftest` | **14 of 14** deliberate SQL mutations detected | |
| Mutation tests of the new static rules | **15 of 15 caught** (14 listed below + the LF-only batch-file rule) | |
| Windows / `cmd.exe` / real `mysql.exe` / MariaDB 10.4.32 | **not performed** | |

## 1. SHA-256 parsing (both batch files)
- Both scripts had `findstr /R /X "[0-9a-f][0-9a-f]*"`. Replaced by **one validated subroutine `:readsha`** in each file: `findstr /R /X "[0-9a-fA-F][0-9a-fA-F]*"` accepts upper- and lower-case hexadecimal, then `set SHA_OUT | findstr /R /X /C:"SHA_OUT=<64 dots>"` requires **exactly 64 characters**. Anything else (63/65 characters, a non-hex character, the old space-separated Windows 7 format, no hash line, a failed `certutil`) returns errorlevel 1 and the caller fails closed (`:hashfail`).
- Hash comparisons are now **case-insensitive** (`if /I`), so a marker written with one case still matches a later run printing the other. `certutil` may only be called inside `:readsha` (static rule).
- **Tested through the complete flows**, not just the regex: the simulator's `certutil` now emits lower, UPPER, mixed, 63-char, 65-char, non-hex, space-separated and empty output. New scenarios: verify → marker (stored value checked to be exactly 64 hex characters) → **live apply** for lower/upper/mixed; case change between verify and apply (both directions); lower then upper within one verify run; every invalid form rejects verify **before a scratch database is created** and leaves no marker; an invalid or different *second* hash at the end of verify writes no marker; every invalid form makes live apply refuse and run nothing; a tampered or malformed marker hash never authorises.

## 2. Post-migration attempt-status gate (`validation/preflight_gate_post.sql`)
- An approved transition now needs **all** of: baseline `in_progress` → `abandoned`, `finalize_reason = legacy_interrupted_expired`, legacy model, `submitted_at` NULL, no result, no saved answers, **and exactly one `admin_audit_log` record for that attempt** with action `legacy_attempt_marked_abandoned`, entity type `assessment_attempt`, entity id = the attempt id, details showing `original_status` `in_progress`.
- Reported (read-only SELECT): `unauthorized attempt status change: ID (from to to)`; `approved-looking status change without exactly one matching audit record: ID`; `duplicate audit records for attempt: ID`; plus the existing new/missing attempt and data-change reasons.
- Several qualifying attempts pass, **each needing its own record**; one missing record reports only that attempt. An audit record whose attempt was not yet updated (a half-finished 004) is not an unauthorized change (the probe reports it as PARTIAL).
- **A real bug was found while testing this:** with a NULL `finalize_reason` the comparison inside `NOT (...)` evaluates to NULL, so an unauthorized `in_progress → abandoned` change would have been silently accepted. Fixed with `COALESCE` in the gate and in `post_migration_checks.sql`. A text search would never have found it; it was found because the SQL is executed in the new logic tests.
- `post_migration_checks.sql` (section 1b and section 2) now requires the same matching audit record before reporting `APPROVED CHANGE`.

## 3. Migration 004 audit insert is idempotent
- The audit `INSERT ... SELECT` gained `AND NOT EXISTS (SELECT 1 FROM admin_audit_log l WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt' AND l.entity_id = CAST(aa.attempt_id AS CHAR))`. The status `UPDATE` does **not** depend on the audit table, so recovery after "audit inserted, UPDATE failed" adds no duplicate and still performs the update.
- `validation/state_probe_004.sql`: any attempt with more than one audit record now yields `004:PARTIAL` (needs a human); audit-present-but-not-updated was already PARTIAL.
- Tested by executing the real INSERT/UPDATE text: first run; re-run after completion (no-op); the half-finished recovery; repeated inserts; several candidates each audited exactly once while attempts with answers, results, a future deadline or the versioned model are untouched; unrelated audit rows (other action / other entity type / other id) neither suppress the required record nor get duplicated; other statuses never touched; probe states.
- Migration history: migration 004 was edited **in place** because no migration has ever been applied anywhere; no new migration was added. If a scratch database ever applied the older 004, discard it (the ledger refuses a second run of 004).
- Not proven here: MariaDB's handling of `INSERT ... SELECT` with a subquery on the target table (permitted by MariaDB documentation, but I could only run SQLite).

## 4. Reproducible static validation (`tools/static_check.py`)
- New arguments: `--dump PATH` (or environment variable `SC_DUMP`) and `--full`. Usage examples are in the script's docstring and `--help`. `tools/generate_fingerprint_view.py` accepts the same `--dump`.
- The dump is **not** shipped (it holds your data). Without it: a **LIMITED** run lists exactly which check groups were skipped and says it is not a full validation (exit 0, because `--full` was not requested). With `--full` and no usable dump (missing, unreadable, or not the expected 14-table dump): prints the skipped list and **exits 3**; nothing is claimed. "FULL VALIDATION PASSED" is printed only when no check was skipped.
- New dump-independent safeguard that also runs in limited mode: the embedded fingerprint view and `verify_restore_fingerprints.sql` must fingerprint the same columns of all 14 tables, and the two copies of each row expression inside every block must list identical columns (this closes a gap my own mutation test exposed).
- The SQL logic suite and the batch simulation run in both modes (they need no dump).

## 5. Regression tests added
Uppercase and lowercase SHA-256 (full flows); invalid hash lengths and forms; missing, mismatched (action / entity type / id / details / another attempt's) audit record; multiple legitimate abandoned attempts each with a matching record; duplicate-audit prevention during migration 004 recovery; unauthorized, extra and NULL-reason status changes. Mutation self-tests were extended accordingly (batch: 16 → 23; SQL: new, 14).

## 6. Found during the independent inspection (not in your list)
- **All `.bat` files had LF-only line endings** (I wrote them on Linux). `cmd.exe` can mis-resolve `goto`/`call` labels in LF-only batch files. All four `.bat` files are now **CRLF**; a static rule enforces it; the batch self-test now restores the original bytes (it would otherwise have silently converted them back).
- `findstr` character-class ranges are collation-based; the hexadecimal class was chosen so the union is exact, but this is unverified on Windows (see limitations).

## Changed files (compared with the Round 3 package)
Modified: `migrations/004_legacy_attempt_resolution.sql` · `validation/preflight_gate_post.sql` · `validation/post_migration_checks.sql` · `validation/state_probe_004.sql` · `tools/verify_backup.bat` · `tools/apply_migrations.bat` · `tools/apply_to_restore_test.bat` (CRLF only) · `tools/backup_db.bat` (CRLF only) · `tools/batch_sim.py` · `tools/batch_tests.py` · `tools/static_check.py` · `tools/generate_fingerprint_view.py` · `docs/MIGRATION_GUIDE.md` · `docs/PHASE1_REPORT.md`
New: `tools/sql_logic_tests.py` · `docs/REVIEW_FIXES_ROUND4.md`
Unchanged: every other migration and rollback, `validation/pre_migration_checks.sql`, the other gate/probe files, `tools/verify_restore_*.sql`, `tools/generate_state_probe.py`, `validation/cascade_delete_test.sql`, `validation/cleanup_baseline.sql`, `validation/sets_check.sql`.

## Remaining limitations
Nothing has run on Windows or MariaDB. The new gate/probe/004 SQL has only been executed in SQLite. `certutil -hashfile` output is assumed to be Windows 10+ format (older formats fail closed). `findstr` class-range behaviour and `--init-command` support in your `mysql.exe` are assumed. The simulation encodes my understanding of `cmd.exe`. The cascade-delete behaviour of the new result-delete trigger is still untested.

## Exact instructions for the next safe test
See `docs/MIGRATION_GUIDE.md` section 11. In short: **Stage A** (no database): the five Python commands, expecting exit 0 each. **Stage B** (read-only on the live database, creates one scratch database): `tools\backup_db.bat`, then `tools\verify_backup.bat <backup>`; stop writes first. **Stage C** (scratch database only): `validation\pre_migration_checks.sql`, `tools\apply_to_restore_test.bat`, `validation\post_migration_checks.sql`, `validation\cascade_delete_test.sql`. **Stage D** (live): nothing, until Stages B and C have been independently reviewed. On any failure do not re-run; send the console output.
