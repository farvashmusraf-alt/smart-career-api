# Phase 1 package audit — 2026-11-18

## Changes in this candidate copy
1. Made `validation/pre_migration_checks.sql` the MariaDB 10.4-safe version already present as `pre_migration_checks_mariadb104.sql`; the ambiguous unqualified INSERT/SELECT projection is removed.
2. Kept all four existing roles available in migration 003 and updated post-migration checks to require Software Developer, Web Developer, Python Developer and Data Analyst all be available.
3. Updated operational documentation for the actual `E:\\xampp\\mysql\\bin` XAMPP path, 15 triggers, generalized migration-004 behavior, and target-derived row counts.
4. Updated the round-5 source test so a PHP-project check is reported as SKIP when only the Phase1_Database folder is supplied; added role/preflight regression checks.
5. Removed the database backup dump, marker files, local `my_migration.cnf`, Python bytecode and empty test-artifact directories from this shareable candidate. The backup dump contains private database authentication-related hashes and should not be distributed.

## Validation performed on this candidate
- `static_check.py --dump <sanitized 14-table schema input> --full`: PASS; 8 migrations, 44/44 FK type checks, 33-table model, no skipped check groups.
- `batch_tests.py`: 49/49 PASS (fake-MySQL batch simulation only; not Windows CMD).
- `batch_tests.py --selftest`: all 23 deliberate batch-script breakages detected.
- `sql_logic_tests.py`: 19/19 PASS (SQLite execution of selected SQL logic; not MariaDB).
- `sql_logic_tests.py --selftest`: all 14 deliberate SQL mutations detected.
- `round5_review_tests.py`: 17/17 PASS; 1 SKIP because the PHP backend/config example was not included in this Phase1-only archive.

## Not performed / still required
- No migration SQL was executed against any database.
- No Windows `cmd.exe`, XAMPP `mysql.exe` or `mysqldump.exe` run was performed.
- No MariaDB 10.4.32 integration test, trigger concurrency test, rollback test or cascade-delete test was performed.
- The live database and all existing test/rehearsal databases were not accessed or modified.

## Gate before any migration run
Use only a fresh disposable restored database. First confirm the actual XAMPP client binaries are valid and run the corrected canonical preflight on that restored copy. Stop on any error or non-PASS result. Do not run against `smart_career_db` until a complete scratch rehearsal has passed and has been reviewed independently.
