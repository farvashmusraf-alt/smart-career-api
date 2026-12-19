# Smart Career backend — implementation and verification report

## Package scope

- Preserves the existing PHP API and administrator dashboard.
- Adds API v2 for student authentication, role selection, versioned assessment lifecycle, answer saving, submit/review/history, learning content, progress, resources and mini-tests.
- Adds the administrator Learning & Question Studio, versioned question bank management, bulk import, set builder and bank-readiness checks.
- Preserves the supplied Android Java/XML projects without changing their source.
- Preserves the Phase 1 MariaDB migrations and rollback/validation scripts, with the Round 5 safety fixes described below.

## Round 5 fixes made during the independent audit

1. **Database target safety:** the local PHP connection example and fallback defaults now point to `smart_career_db_test`, not `smart_career_db`. The real local `database.local.php` is intentionally excluded from the delivery package.
2. **XAMPP path:** the backup, verify and migration batch files now point to the user's known `E:\\xampp\\mysql\\bin` installation. This corrects the old `C:\\xampp` mismatch.
3. **Concurrent attempt protection:** migration 002 adds `idx_attempt_student_status`. Migration 006 serializes attempt creation by locking the student row and uses a locking read when checking for an existing in-progress attempt.
4. **Legacy attempt numbering:** migration 007 seeds a separate legacy counter from existing backfilled attempt numbers and atomically increments it, instead of using race-prone `MAX(attempt_no)+1`.
5. **Legacy role locks:** migration 007 locks a student's selected career when a legacy attempt starts and releases it when the attempt becomes terminal.
6. **Question snapshot integrity:** legacy question/answer auto-pin triggers now reject rows when no immutable snapshot exists rather than silently leaving the version link NULL.
7. **Legacy question metadata:** edits to `questions.skill_id` or `questions.assessment_id` now synchronize `question_items` role/skill metadata even when question text is unchanged.
8. **Rollback and post-check parity:** the three new legacy-lock triggers are included in rollback; post-migration checks now expect all 15 triggers and verify the new lookup index.
9. **Tooling:** the backend contract checker now locates the project root reliably. The generated state-probe SQL was regenerated after the migration index/trigger changes.

## Verification performed in this audit

| Check | Result | Scope |
|---|---:|---|
| ZIP integrity | Both passed | Both uploaded archives |
| PHP syntax | 237/237 passed | PHP files in the supplied web/backend trees |
| Full migration static validation | Passed | Original SQL dump supplied in the uploaded completed package; 8 migrations, 44/44 FK type checks, 33-table model |
| Backend API contract | 22/22 passed | Static route/security/contract checks |
| Batch simulator | 49/49 passed | Fake mysql.exe simulation only |
| Batch simulator self-test | 23/23 breakages detected | Deliberate mutation tests |
| SQL logic regression | 19/19 passed | SQLite execution of migration 004/post-gate/probe SQL; not MariaDB |
| SQL logic self-test | 14/14 breakages detected | Deliberate mutation tests |
| Round 5 source checks | See `tools/round5_review_tests.py` | Static assertions for new migration protections |

## Not proven / still required

- No migration was executed against MariaDB 10.4.32 in this audit.
- Windows `cmd.exe`, XAMPP `mysql.exe`, `mysqldump.exe`, and real restore/apply scripts were not run here.
- New Round 5 trigger behavior (including concurrency and legacy lock lifecycle) must be rehearsed on a disposable MariaDB restore before use.
- Android Java/XML was not modified or built as part of this backend task.
- The 400 new v1 assessment questions (200 Web Developer + 200 Python Developer), four 50-question sets per role, and learning content are not present in the uploaded source. They must be authored/reviewed/imported before new assessments can be started.

## Database safety

- `smart_career_db` is the original database and must remain untouched during rehearsal.
- Use `smart_career_db_test` or a new disposable restored database only.
- Do not edit migration ledger rows to force a migration forward.
- If a migration stops with a PARTIAL state, stop and use the documented recovery process; do not rerun blindly.
