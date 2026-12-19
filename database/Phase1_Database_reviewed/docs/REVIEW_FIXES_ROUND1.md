# Review round 1 — corrections

Scope: only the four issues from the independent review. No application code (Android/PHP) was changed, no original file was touched (1,053-file SHA-256 manifest verified), no migration was executed, the live database was not contacted, Phase 2 was not started. The `.bat` scripts and SQL have been **statically checked only**.

## 1. verify_backup.bat (critical)
| Requirement | Correction |
|---|---|
| Never auto-DROP an existing restore-test DB | `DROP DATABASE` removed. Script checks `information_schema.SCHEMATA`; if the scratch DB exists it **stops with exit 2**, changes nothing and tells the operator to pick another name (`verify_backup.bat backup.sql smart_career_db_restore_test2`) or remove it themselves. It uses plain `CREATE DATABASE` (no `IF NOT EXISTS`) as a second guard. |
| Compare all 14 tables | New `verify_restore_counts.sql` builds a `COUNT(*)` comparison for all 14 original tables (source vs restored) and prints MATCH/MISMATCH; any mismatch → exit 4. |
| Verify all original tables exist | New `verify_restore_tables.sql` lists missing tables; any → exit 3. |
| Report mismatches clearly | Result table printed; explicit RESULT lines and distinct exit codes (0/1/2/3/4). |
| Never modify the source | Source only receives `SELECT COUNT(*)`. Scratch name must differ from the source, `smart_career_db` and system DBs; a backup containing `USE` / `CREATE DATABASE` lines is refused (it could write into the live DB). Names restricted to `[A-Za-z0-9_]`. |
| (added) | Writes `backups\last_verified_backup.txt` only after a fully matching run; the live apply step requires it. |

## 2. apply_migrations.bat (critical)
| Requirement | Correction |
|---|---|
| No silent default to the live DB | Usage is now `apply_migrations.bat <target_db> [start_from]`; no argument → usage message, exit 1. |
| Easy to rehearse on the copy | New `apply_to_restore_test.bat [start_from]` → target `smart_career_db_restore_test`. |
| Safety check + explicit confirmation for live | Target `smart_career_db` requires: a verified backup on record (file still exists), the baseline table `migration_baseline_v2` present in the live DB (pre-check was run), and typing exactly `APPLY TO LIVE smart_career_db`. Otherwise nothing runs. |
| Keep start-from | Kept, validated as exactly 3 digits. |
| Failures stop immediately | `FAILED` flag set on the first failing file; later files are never attempted; exit 1 with the resume command. |
| (added) | Target DB must already exist; script never creates/drops databases; name validated; system DBs refused; migration 007 added to the list. |

## 3. Result deletion protection
- `migrations/006_triggers.sql`: added `trg_result_no_delete` (BEFORE DELETE on `assessment_results`). It refuses unless the operator deliberately runs `SET @sc_allow_result_delete = 1;` in their own SQL session.
- `rollback/006_rollback.sql` drops it; `rollback/006` also refuses while 007 is applied.
- Trigger total is now **12** (6 + 6): updated in `post_migration_checks.sql` (count and names), docs, report; `static_check.py` now verifies every trigger is dropped by its rollback and counted in the post-check.
- Cascading cleanup: no PHP deletes students/attempts/results; the only path is the original FK cascade (student → attempts → results). Cascaded FK actions are documented not to activate triggers in InnoDB, so student deletion should keep working. **This is not proven for MariaDB 10.4.32 here**, so `validation/cascade_delete_test.sql` (scratch copy only, rolls back) tests it: PART A (cascade must succeed), PART B (direct delete must fail), PART C (override switch). Fallback if a server fires triggers on cascades: delete students in a session where the switch is set.

## 4. Preservation checks
- Both token tables are now fingerprinted using their real columns (`admin_tokens`: token_id, admin_id, token_hash, expires_at, revoked_at, created_at; `student_tokens`: token_id, student_id, token_hash, expires_at, created_at, revoked_at).
- The fingerprint now covers **every original column of all 14 tables** and is generated from the dump's real schema by `tools/generate_fingerprint_view.py`; `static_check.py` fails if any column is missing or the embedded SQL drifts from the generator.
- Method changed from `SUM(CRC32(...))` to **SHA-256 of the ordered per-row SHA-256 hashes**, with a `complete` flag (guards against `GROUP_CONCAT` truncation) and row counts. It is described everywhere as an integrity comparison computed by SQL on the server, **not** an independently authenticated proof.
- Attempts: `status` is excluded from the fingerprint and compared row by row (`migration_baseline_attempts`). Only `in_progress → abandoned` with `finalize_reason = legacy_interrupted_expired` is accepted (`APPROVED CHANGE`); anything else, or a missing/extra attempt, is FAIL. On the dump the approved set must be exactly attempt 4.
- Baseline objects renamed (`migration_baseline_v2`, `migration_baseline_attempts`, `v_migration_fingerprints`); `cleanup_baseline.sql` removes them (helper objects only).
- Session time zone pinned to `+00:00` in pre/post scripts so timestamp text is identical regardless of client.

## Also noted (not changed)
PHP and the CLI both use the server's default time zone (no `time_zone`/`date_default_timezone_set` anywhere), so `deadline_at` (DATETIME) and `NOW()` agree. Phase 2 must keep computing deadlines and remaining time with the database clock in the same connection settings.

## Changed files
`migrations/006_triggers.sql` · `rollback/006_rollback.sql` · `validation/pre_migration_checks.sql` · `validation/post_migration_checks.sql` · `validation/cleanup_baseline.sql` · `tools/verify_backup.bat` · `tools/apply_migrations.bat` · `tools/static_check.py` · `docs/MIGRATION_GUIDE.md` · `docs/DATABASE_ARCHITECTURE.md` · `docs/PHP_DB_IMPACT_AUDIT.md` · `docs/PHASE1_REPORT.md`
New files: `tools/verify_restore_tables.sql` · `tools/verify_restore_counts.sql` · `tools/apply_to_restore_test.bat` · `tools/generate_fingerprint_view.py` · `validation/cascade_delete_test.sql` · `docs/REVIEW_FIXES_ROUND1.md`
