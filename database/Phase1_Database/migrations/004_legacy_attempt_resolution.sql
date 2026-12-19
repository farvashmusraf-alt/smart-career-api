-- =====================================================================
-- 004_legacy_attempt_resolution.sql  |  Phase 1  |  MariaDB 10.4.x
-- Resolves interrupted LEGACY attempts that are provably dead, WITHOUT inventing a result.
--
-- An attempt is changed ONLY if ALL of these are true:
--   * question_model = 'legacy' and status = 'in_progress'
--   * its deadline (started_at + configured duration) is in the past
--   * it has NO saved answers and NO assessment_results row
--   * it has not been resolved before (finalize_reason IS NULL)
-- Effect: status 'in_progress' -> 'abandoned', finalize_reason set.
--   * submitted_at stays NULL; NO result row is created; NO score is invented.
--   * attempt_questions rows (the 50 assigned questions) are untouched.
--   * the original state is written to admin_audit_log first (see details JSON).
-- IDEMPOTENT RECOVERY: the audit INSERT is skipped for an attempt that already has an audit record with the
-- same action ('legacy_attempt_marked_abandoned'), entity type ('assessment_attempt') and entity id (the attempt id).
-- The status UPDATE does NOT depend on the audit table, so if an earlier run inserted the audit record but failed
-- before the UPDATE, a confirmed recovery run adds no duplicate audit record AND still performs the UPDATE.
-- Anything that does not meet ALL conditions is left exactly as it is, and
-- validation/post_migration_checks.sql reports it for human review.
-- Expected on the supplied dump: exactly 1 row (attempt_id 4).
-- Afterwards the role lock is backfilled from any attempt still in progress.
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('003');
CALL sc_begin_migration('004');

-- Candidates, for the operator's eyes (read-only):
SELECT aa.attempt_id, aa.student_id, aa.assessment_id, aa.started_at, aa.deadline_at,
       NOW() AS checked_at, 'will be marked abandoned' AS planned_action
  FROM assessment_attempts aa
 WHERE aa.question_model = 'legacy' AND aa.status = 'in_progress'
   AND aa.deadline_at IS NOT NULL AND aa.deadline_at < NOW()
   AND aa.finalize_reason IS NULL
   AND NOT EXISTS (SELECT 1 FROM student_answers   sa WHERE sa.attempt_id = aa.attempt_id)
   AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id  = aa.attempt_id);

-- Audit record of the original state (written BEFORE the update):
INSERT INTO admin_audit_log (admin_id, action, entity_type, entity_id, details)
SELECT NULL, 'legacy_attempt_marked_abandoned', 'assessment_attempt', CAST(aa.attempt_id AS CHAR),
       CONCAT('{"migration":"004","original_status":"in_progress","student_id":', aa.student_id,
              ',"assessment_id":', aa.assessment_id,
              ',"started_at":"', aa.started_at, '","deadline_at":"', aa.deadline_at,
              '","saved_answers":0,"result_rows":0,"assigned_questions":',
              (SELECT COUNT(*) FROM attempt_questions q WHERE q.attempt_id = aa.attempt_id), '}')
  FROM assessment_attempts aa
 WHERE aa.question_model = 'legacy' AND aa.status = 'in_progress'
   AND aa.deadline_at IS NOT NULL AND aa.deadline_at < NOW()
   AND aa.finalize_reason IS NULL
   AND NOT EXISTS (SELECT 1 FROM student_answers   sa WHERE sa.attempt_id = aa.attempt_id)
   AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id  = aa.attempt_id)
   AND NOT EXISTS (SELECT 1 FROM admin_audit_log l
                    WHERE l.action      = 'legacy_attempt_marked_abandoned'
                      AND l.entity_type = 'assessment_attempt'
                      AND l.entity_id   = CAST(aa.attempt_id AS CHAR));

UPDATE assessment_attempts aa
   SET status          = 'abandoned',
       finalize_reason = 'legacy_interrupted_expired'
 WHERE aa.question_model = 'legacy' AND aa.status = 'in_progress'
   AND aa.deadline_at IS NOT NULL AND aa.deadline_at < NOW()
   AND aa.finalize_reason IS NULL
   AND NOT EXISTS (SELECT 1 FROM student_answers   sa WHERE sa.attempt_id = aa.attempt_id)
   AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id  = aa.attempt_id);

-- Role lock backfill: a student is locked only while an in-progress attempt exists
-- for their CURRENT role. (Expected: 0 rows locked on the supplied dump.)
UPDATE student_careers sc
  JOIN assessment_attempts aa
    ON aa.student_id = sc.student_id AND aa.role_id = sc.role_id AND aa.status = 'in_progress'
   SET sc.is_locked = 1, sc.locking_attempt_id = aa.attempt_id
 WHERE sc.locking_attempt_id IS NULL;

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('004', 'Mark provably dead legacy attempts abandoned (no result invented); backfill role lock', CURRENT_USER());
