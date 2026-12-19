# Existing PHP vs. the migrated schema (static audit, Phase 1)

Method: grep of every `INSERT/UPDATE/DELETE` on the changed tables in `php_backend/smart_career_system/api` (test scripts excluded) and reading the surrounding code. Nothing was executed.

| PHP file | Statement | Effect after migrations 000–007 |
|---|---|---|
| `assessment/start_assessment.php` | `INSERT INTO assessment_attempts (student_id, assessment_id, started_at, status)` | Works. `question_model` defaults to `legacy`; trigger 007 fills `role_id`, `duration_seconds`, `deadline_at`, `attempt_no`. Trigger 006 rejects it if the student already has an in-progress attempt (the old code checks first and resumes, so normally not hit). |
| same | `INSERT INTO attempt_questions (attempt_id, question_id, display_order)` | Works. Trigger 007 pins `question_version_id` to the question's current version. |
| `assessment/submit_answers.php` | `INSERT INTO student_answers …` | Works; pinned by trigger 007 (prefers the version already pinned on the attempt). |
| same | `UPDATE assessment_attempts SET status='timed_out'/'completed'` | Works (only moves out of `in_progress`; the terminal-status trigger allows it). |
| same | `INSERT INTO assessment_results (… 8 columns …)` | Works; `unanswered_answers` defaults to 0 (old code counts unanswered as wrong — unchanged legacy behaviour). One result per attempt (existing UNIQUE). |
| `career/select_role.php` | `UPDATE student_careers SET role_id` / `INSERT` | Works. If a student were locked, the 007 trigger rejects the change. The old code never sets the lock, so it is inert until Phase 2. Does not write `career_selection_history` (Phase 2). |
| `admin/add_question.php` | `INSERT INTO questions` | Works; trigger 007 creates a legacy snapshot (item + version 1). |
| `admin/update_question.php` | `UPDATE questions` | Works; trigger 007 creates version n+1 when content changes; existing attempts stay pinned to older versions. |
| `admin/delete_question.php` | `DELETE FROM questions` | **Now refused by the database** for every question that has a snapshot (all existing ones and all new ones), via `fk_item_legacy_question` RESTRICT. The PHP reports a failure. Intended: legacy questions are history. Phase 7 replaces deletion with archiving. |
| `admin/add_role.php`, `update_role.php` | `INSERT/UPDATE career_roles` | Work. New roles get `availability='coming_soon'`. Availability is not editable from the old screens until Phase 7. |
| `admin/delete_role.php` | `DELETE FROM career_roles` | Refused if the role has any content/attempt/snapshot (RESTRICT) — safer than before. |

Not yet covered (outside Phase 1): the old read paths (`get_questions`, `get_result`, history) still read the live `questions` table; Phase 2 moves them to pinned versions.
Interim guidance: between applying the migrations and finishing Phase 2, avoid using the old admin question screens and the old assessment flow on production data unless needed; both are kept safe by the bridge triggers but are being replaced.

## Result deletion and cascades
No PHP file deletes from `students`, `assessment_attempts`, `assessment_results`, `attempt_questions`, `student_answers` or the token tables (grep, tests excluded). The only deletion path is the original database cascade (student → attempts → results), e.g. from phpMyAdmin. `trg_result_no_delete` (migration 006) blocks a direct `DELETE FROM assessment_results`; cascaded deletes are expected not to activate triggers, which must be confirmed with `validation/cascade_delete_test.sql` on a scratch copy before the live migration.
