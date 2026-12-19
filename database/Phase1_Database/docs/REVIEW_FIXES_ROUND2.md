# Review round 2 — change report

Scope: the single remaining concern from the second independent review (`SOURCE` in `verify_backup.bat`) plus the suggested strengthening (content fingerprints in restore verification). No Android/PHP application file was changed; no original file was touched (1,053-file manifest verified); no migration was executed; the live database was not contacted; Phase 2 was not started.

## What I could and could not verify
- **Could not verify:** whether `mysql.exe -e "SET @dst='...'; SOURCE verify_restore_tables.sql"` works with the MariaDB 10.4.32 client on Windows. This environment has no Windows, no MariaDB client and no network, and static validation says nothing about client behaviour. I did not assume it works.
- **Decision:** `SOURCE` was removed completely rather than defended. SQL helper files are now run by **input redirection** (`mysql.exe ... < file.sql`), the same mechanism already used for the migrations and for restoring a mysqldump file.
- **Still not executed here:** `verify_backup.bat` (Windows batch), `mysql.exe` redirection, `fc`, `findstr`, `type`, and every SQL statement. Nothing in this package has been run on Windows or MariaDB. Only static checks and mutation tests of those checks were performed.

## Corrections
1. **`tools/verify_backup.bat` rewritten (no `SOURCE`).** Parameterised helpers run as: `> temp.sql echo SET @dst='...';` → `type helper.sql >> temp.sql` → `mysql.exe ... < temp.sql`. Fingerprint SQL has no parameters, so it is redirected directly into `mysql.exe` once with the source selected and once with the scratch database selected. Error output of these queries is no longer hidden (`2>nul` removed) so a failure shows the MariaDB message.
2. **Stronger restore verification.** Three separate checks: [1/3] all 14 tables exist; [2/3] row counts of all 14 tables (MATCH/MISMATCH); [3/3] SHA-256 content fingerprints of **every column of all 14 tables, including `assessment_attempts.status`**, computed on source and restore, compared with `fc`. An `INCOMPLETE` marker (truncated `GROUP_CONCAT`) or a missing table row fails the check. New exit code 5 for content problems; marker `backups\last_verified_backup.txt` is written only after all three pass.
3. **New generated file `tools/verify_restore_fingerprints.sql`** (single read-only `SELECT`; creates no view or table, so nothing is written to the source). Generated from the dump's real schema by `tools/generate_fingerprint_view.py --write-select`; the generator now has `--select` / `--write-select` modes next to the existing baseline-view mode.
4. **`tools/static_check.py` extended** to fail if: any script uses a `SOURCE` client command (in `-e` or as a line, in `.bat` or `.sql`); a helper SQL is not fed by `type`/redirection; the temp-file redirection, the `fc` + error check, the row-count MISMATCH check, or the scratch-exists stop is missing; `verify_restore_fingerprints.sql` differs from the generator output, is not read-only, or omits any column of any of the 14 tables.
5. **Docs updated:** `MIGRATION_GUIDE.md` (restore verification section, compatibility table, what the static check proves), `PHASE1_REPORT.md`, and this report.

## Safety rules preserved (unchanged behaviour)
Never drops or overwrites a database (scratch exists → stop, exit 2; plain `CREATE DATABASE`); refuses scratch names equal to the source, `smart_career_db` or system databases; refuses backups containing `USE`/`CREATE DATABASE`; source only receives SELECT statements; names restricted to `[A-Za-z0-9_]`. `apply_migrations.bat` is unchanged: explicit target required, live database needs a verified backup, the baseline table and the typed phrase; it never runs automatically.

## Verification performed
- `static_check.py` with the original `smart_career_db.sql` present: **passed** (8 migrations, 44/44 foreign keys, 12 triggers, 14 original tables fingerprinted, round-3 checks).
- Mutation tests of the checker (each deliberate breakage was detected): `SOURCE` in `-e`, `SOURCE` as a script line, a fingerprint column removed, the `fc` comparison removed, the row-count check removed, the scratch-exists stop removed, `SOURCE` added to a `.sql` file, a `DELETE` added to the read-only fingerprint file. Two checker defects found this way were fixed (a false positive on the `%SOURCE%` variable and a check that was too loose about `fc`).
- Original 1,053-file SHA-256 manifest: **unchanged**.

## Changed files
Modified: `tools/verify_backup.bat` · `tools/generate_fingerprint_view.py` · `tools/static_check.py` · `docs/MIGRATION_GUIDE.md` · `docs/PHASE1_REPORT.md`
New: `tools/verify_restore_fingerprints.sql` · `docs/REVIEW_FIXES_ROUND2.md`
Unchanged (verified byte-identical to the previous package): `validation/pre_migration_checks.sql`, `tools/verify_restore_tables.sql`, `tools/verify_restore_counts.sql`, `tools/apply_migrations.bat`, all migrations and rollbacks.
