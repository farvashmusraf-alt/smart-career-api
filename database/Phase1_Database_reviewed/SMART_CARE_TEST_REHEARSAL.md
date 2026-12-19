# Smart Career Phase 1 — safe migration guide (Windows 10 / XAMPP)

## Safety first

- Original database: `smart_career_db` — **do not migrate this database during rehearsal**.
- Existing test database: `smart_career_db_test` — safe test target only.
- Preferred first rehearsal: a fresh restored copy such as `smart_career_db_restore_test`.
- The package's PHP database defaults point to `smart_career_db_test`; the live database name is never the default.
- Stop PHP/Android/admin writes while taking and verifying a backup.

## 1. Configure the MariaDB client

The scripts are configured for this XAMPP installation:

`E:\xampp\mysql\bin`

In `database\Phase1_Database\tools`:
1. Copy `my_migration.cnf.sample` to `my_migration.cnf`.
2. Set the MariaDB username/password used by XAMPP. For the common local root account, use `user=root` and an empty password.
3. Keep `my_migration.cnf` private. Do not upload it or put it in the final ZIP.

## 2. Back up and verify the original database

Open Command Prompt:

```bat
cd /d E:\xampp\htdocs\smart_career_system\database\Phase1_Database\tools
backup_db.bat
```

The script reads/dumps `smart_career_db`; it does not alter it.

Then verify the generated backup. Use the exact backup path printed by `backup_db.bat`:

```bat
verify_backup.bat "E:\xampp\htdocs\smart_career_system\database\Phase1_Database\backups\YOUR_BACKUP_FILE.sql" smart_career_db_restore_test smart_career_db
```

The restore verifier refuses to overwrite an existing scratch database. If `smart_career_db_restore_test` already exists, choose another unused scratch name. It checks the original 14 tables, row counts and SHA-256 fingerprints. It does not write to the source database.

## 3. Run the pre-migration checks on the restored copy

In phpMyAdmin:
1. Select the restored scratch database, e.g. `smart_career_db_restore_test`.
2. Open `validation\pre_migration_checks.sql`.
3. Execute the complete file.
4. Confirm every preflight row has `passed = 1`, all 14 baseline fingerprints are complete, and there are no unexpected data-quality rows.

If any check fails, stop. Do not run migrations.

If you intentionally continue using the already-prepared `smart_career_db_test`, first confirm its `migration_preflight_v2` has all 16 rows with `passed=1`, `migration_baseline_v2` has 14 complete rows, `migration_baseline_attempts` is complete, and no `schema_migrations` table exists. Do not rerun the baseline script on a database where migration execution has already begun.

## 4. Apply migrations to the scratch database only

For the fresh restore example:

```bat
apply_migrations.bat smart_career_db_restore_test
```

Or, if using the already-prepared test database:

```bat
apply_migrations.bat smart_career_db_test
```

The script requires an explicit database name, checks the preflight gate and migration ledger, and stops at the first error. It never creates, drops or restores a database.

**Never run this command with `smart_career_db` during rehearsal.** The script has an additional verified-backup/typed-confirmation gate for that exact live database, but the safe workflow is not to migrate it here.

## 5. Validate after migration

Only if the batch script reports all migrations `000`–`007` recorded:
1. Select the same scratch database in phpMyAdmin.
2. Execute `validation\post_migration_checks.sql`.
3. Confirm every check passes, including all four existing roles available/selectable, 15 installed triggers and `idx_attempt_student_status`.
4. Run the manual trigger tests in the SQL file only on a disposable scratch database.
5. If any FAIL or unexpected result appears, stop and keep the original database untouched.

## 6. Point PHP to the migrated scratch database

Copy:

`config\database.local.php.example` → `config\database.local.php`

Set its `database` value to the exact migrated scratch database name. Do not point the application at `smart_career_db` during testing. Keep the local file private; it is intentionally not included in the package.

The API v2 protected routes require migration version `007`. Until then they return `SCHEMA_NOT_READY`.

## 7. API integration checks

Follow `API_V2.md` and `BACKEND_SETUP_AND_TESTING.md`. Use a disposable student account. Verify:
- role list and role selection;
- student registration/login/logout and token expiry;
- assessment start, question assignment, answer autosave, partial submit, timeout and review;
- correct + wrong + unanswered = 50 and max_score = 50;
- duplicate submit is idempotent;
- another student cannot access the attempt;
- career lock is set during an active attempt and released after finalization;
- learning progress and mini-test scoring.

## 8. Recovery rules

- Never edit `schema_migrations` manually to pretend a migration succeeded.
- If the script reports `PARTIAL` or `COMPLETE but unrecorded`, stop. Prefer discarding the disposable scratch copy and restoring a fresh copy.
- Do not run a rollback on the original database.
- Do not proceed to production/live migration based only on static checks or simulations.

## Current test limitation

The delivered tests include static SQL validation, SQLite logic regression and fake-mysql batch simulation. These are not substitutes for a real Windows 10 + XAMPP + MariaDB 10.4.32 rehearsal. The first real integration run must be on a disposable restored database.
