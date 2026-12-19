# Review round 3 — change report

Scope: the safety issues found in the independent review of `verify_backup.bat` and `apply_migrations.bat`. No Android/PHP application file was changed; no original file was touched (1,053-file manifest verified); **no SQL or migration was executed and your live database was never contacted**; Phase 2 was not started.

## What was and was not verified (read first)
- **Static checks** (`tools/static_check.py`, run with the original `smart_career_db.sql`) and a **simulation** (`tools/batch_tests.py`, 41 scenarios) passed. The simulation runs the real `.bat` files through `tools/batch_sim.py`, an interpreter for the restricted batch subset the scripts are now written in, against a **fake mysql.exe**.
- **The simulation is NOT a Windows run.** It encodes my understanding of cmd.exe, findstr, fc, certutil and mysql.exe. **Nothing was executed on Windows or MariaDB.** The simulation did catch one genuine script bug during development (see 2.9).
- A self-test (`python tools/batch_tests.py --selftest`) breaks the scripts 16 different ways and requires the suite to notice; all 16 were detected and the scripts were restored byte-for-byte. The new static rules were mutation-tested the same way (17 of 18 caught; the 18th mutation was benign by design, and the meaningful variant was caught).

## A. verify_backup.bat
| # | Requirement | Correction |
|---|---|---|
| A1 | Invalidate the old marker at the start | Four marker files are deleted as the **first action**, before argument validation; if they cannot be deleted the run stops (exit 6). Enforced by `static_check.py` (nothing may precede `call :nomarkers`) and simulated (stale marker removed even when the new attempt fails immediately). |
| A2 | Paths with spaces | Every use of the backup path is double-quoted; it is made absolute with `%%~fI`; the marker stores it quoted. Simulated with `My Backups (2024)\a & b backup.sql`. `echo` of path variables must be quoted (static rule). |
| A3 | Failed restores cannot leave a misleading marker | Marker is written **only at the very end**, `last_verified_backup.txt` last (written to `.tmp`, then `move`); **every failure label calls `:nomarkers`** (static rule + simulation of restore failure, missing table, count mismatch, fingerprint mismatch/INCOMPLETE/missing row, USE-line backup, scratch exists, connection failure). The backup file is SHA-256 hashed before the restore and again at the end; a change in between writes no marker. |
| A4 | Fingerprint completeness / truncation | Unchanged SQL guard (length must equal 64 × rows, else `INCOMPLETE`) is now also covered by simulation; a missing table row or `INCOMPLETE` in either output → exit 5 and no marker. The marker stores a copy of the verified source fingerprints. |
| A5 | Source read-only | Every connection that can read the source starts with `--init-command="SET SESSION TRANSACTION READ ONLY"`; only SELECT/SET statements are sent. Static rule + simulation asserts both properties on every call that touches the source. |
| A6 | Never drop/overwrite a scratch DB | Unchanged (stop with exit 2, plain `CREATE DATABASE`); simulation asserts no `DROP` or `CREATE DATABASE` is sent on the stop path and that exactly one `CREATE DATABASE` is sent on success. |

## B. apply_migrations.bat (rewritten)
| # | Requirement | Correction |
|---|---|---|
| B1 | Read the ledger first | Reads `schema_migrations` (or notes it does not exist) before anything else; unknown versions and gaps are refused. |
| B2 | Skip recorded migrations | Starts at the first unrecorded migration; each recorded one is skipped (`Skipping 00N`). |
| B3 | Refuse a start_from that skips a required one | `start_from` higher than the first unrecorded migration → refused; lower → harmless. |
| B4 | No blind re-run of a partial migration; safe recovery | New read-only state probes (`validation/state_probe_structure.sql`, generated from the migration files via `tools/generate_state_probe.py`; `state_probe_003.sql`, `state_probe_004.sql` for the data migrations). The next migration must be `NONE`; `PARTIAL`/`COMPLETE`-but-unrecorded stops with a recovery explanation. Re-running needs `apply_migrations.bat <db> NNN NNN` **and** the typed phrase `RESUME PARTIAL NNN ON <db>`. Later migrations must be clean too. Procedure documented in `MIGRATION_GUIDE.md` §5b. |
| B5 | Check the actual pre-migration status | `pre_migration_checks.sql` now records 16 preflight check results (`migration_preflight_v2`, frozen once the ledger exists). New gates `preflight_gate_pre.sql` / `preflight_gate_post.sql` (read-only SELECTs) verify: baseline has 14 complete fingerprints, all 16 checks passed, **every original table still equals the baseline**, attempt statuses unchanged (post gate allows only the approved attempt-4 transition). Required for every target, not just live. |
| B6 | Command chaining and errorlevel handling | The script is written in a restricted subset: one command per line, **no `&` chaining, no parenthesised blocks, no `for` loop over migrations** (explicit `call :step NNN file` lines, each followed by `if errorlevel 1 goto :failed`), an `if errorlevel 1 goto` after every external command, one `exit /b N` per path. Enforced by `static_check.py` and by the simulator (which rejects constructs outside the subset). |
| B7 | Final ledger contains exactly what was applied | After **every** migration the ledger is re-read and compared (`fc`) with the set applied so far; a migration that ends without error but is not recorded, or an unexpected extra version, stops the run. At the end the ledger must equal 000–007 exactly. |
| B8 | Stale marker cannot authorise the live DB | Live target requires: all four marker files; the backup file exists; its SHA-256 equals the recorded hash; the marker names this database; on a fresh start the **live fingerprints equal the verified source fingerprints** (so any later write or changed data invalidates the marker); the gate passes; then the typed phrase. A marker is also removed by any later verification attempt (A1). |

## 2.9 A real bug found by the simulation
`apply_migrations.bat` read the marker path (stored with quotes) and compared it with `if "%VB%"==""`, which becomes `if ""C:\...""==""` and is a classic way for cmd.exe to misparse. Fixed: the quotes are stripped on read (`set "VB=%VB:"=%"`) and re-added at every use; static rules now require that, and require quoted paths in `echo`.

## Other
- `apply_to_restore_test.bat [start_from] [resume_partial]` forwards both optional arguments and the exit code.
- `static_check.py` now also runs the simulation suite, the batch style rules, the gate/probe/preflight consistency checks (preflight count in the gate equals the number recorded; the pre gate must not reference `finalize_reason`; helper SQL read-only; probe file equals its generator output).

## Changed files
Modified: `tools/verify_backup.bat` · `tools/apply_migrations.bat` · `tools/apply_to_restore_test.bat` · `tools/static_check.py` · `validation/pre_migration_checks.sql` (preflight status record appended) · `validation/cleanup_baseline.sql` (now also drops `migration_preflight_v2`) · `docs/MIGRATION_GUIDE.md` · `docs/PHASE1_REPORT.md`
New: `tools/batch_sim.py` · `tools/batch_tests.py` · `tools/generate_state_probe.py` · `validation/preflight_gate_pre.sql` · `validation/preflight_gate_post.sql` · `validation/state_probe_structure.sql` (generated) · `validation/state_probe_003.sql` · `validation/state_probe_004.sql` · `docs/REVIEW_FIXES_ROUND3.md`
Unchanged: all migrations and rollbacks, `tools/verify_restore_*.sql`, `tools/generate_fingerprint_view.py`, `validation/post_migration_checks.sql`, `validation/sets_check.sql`, `validation/cascade_delete_test.sql`.

## Limitations (unchanged honesty)
No Windows run; no MariaDB run; the new gate/probe/preflight SQL has only been statically checked; `certutil -hashfile` output is parsed assuming Windows 10+ format (older Windows fails closed); `--init-command` support in your mysql.exe is assumed (fails closed if rejected).
