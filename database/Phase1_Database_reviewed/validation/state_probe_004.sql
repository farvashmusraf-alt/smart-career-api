-- SC_HELPER: state_probe_004
-- Hand-written state probe for DATA migration 004. READ-ONLY (one SELECT).
-- Run by tools\apply_migrations.bat ONLY when 004 is the next unrecorded migration.
-- NONE     = nothing changed yet (no audit rows, nothing marked legacy_interrupted_expired)
-- COMPLETE = something was changed and no qualifying attempt remains
-- PARTIAL  = something was changed but qualifying attempts remain (interrupted run) -> needs a human decision,
--            or ANY attempt has more than one audit record (duplicates must be reviewed by a human)
SELECT CONCAT('004:', CASE WHEN dups > 0 THEN 'PARTIAL' WHEN changed = 0 THEN 'NONE' WHEN candidates = 0 THEN 'COMPLETE' ELSE 'PARTIAL' END) AS state
  FROM (SELECT
      (SELECT COUNT(*) FROM admin_audit_log WHERE action = 'legacy_attempt_marked_abandoned')
    + (SELECT COUNT(*) FROM assessment_attempts WHERE finalize_reason = 'legacy_interrupted_expired') AS changed,
      (SELECT COUNT(*) FROM (SELECT entity_id FROM admin_audit_log
                              WHERE action = 'legacy_attempt_marked_abandoned' AND entity_type = 'assessment_attempt'
                              GROUP BY entity_id HAVING COUNT(*) > 1) d) AS dups,
      (SELECT COUNT(*) FROM assessment_attempts aa
        WHERE aa.question_model = 'legacy' AND aa.status = 'in_progress' AND aa.deadline_at IS NOT NULL
          AND aa.deadline_at < NOW() AND aa.finalize_reason IS NULL
          AND NOT EXISTS (SELECT 1 FROM student_answers sa WHERE sa.attempt_id = aa.attempt_id)
          AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id = aa.attempt_id)) AS candidates) t;
