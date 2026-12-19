-- SC_HELPER: preflight_gate_post
-- NOTE: comparisons on nullable columns use COALESCE so that a NULL can never turn NOT (...) into NULL and hide a change.
-- EXPECTED_PREFLIGHT_CHECKS: 16
-- Used by tools\apply_migrations.bat AFTER migration 002 is recorded. READ-ONLY (one SELECT).
-- Prints one line per reason the pre-migration validation does NOT currently hold; no output = gate passed.
-- Checks the ACTUAL recorded status, not just that helper tables exist:
--   * baseline has 14 complete fingerprints; preflight table holds exactly 16 checks, all passed
--   * every original table still equals the baseline (row count + SHA-256 fingerprint)
--   * every attempt still has its baseline status, except the ONE approved change (migration 004): in_progress ->
--     abandoned, finalize_reason legacy_interrupted_expired, legacy model, never submitted, no result, no saved answers
--     AND, individually for EVERY such attempt, exactly one admin_audit_log record with action
--     'legacy_attempt_marked_abandoned', entity_type 'assessment_attempt', entity_id = that attempt id and details
--     showing original_status in_progress. Any other status change, a missing / mismatching / duplicated audit record,
--     or an extra change is reported. Several qualifying attempts are fine, each needs its own record.
--   * an audit record whose attempt was NOT yet updated (a half-finished migration 004) is not an unauthorized change
--     (the state probe handles that case); only duplicates of the audit record are reported
--   * no attempt appeared or disappeared
SET SESSION group_concat_max_len = 67108864;
SET SESSION time_zone = '+00:00';
SELECT reason FROM (
  SELECT 'baseline does not contain 14 complete table fingerprints' AS reason FROM DUAL
   WHERE (SELECT COUNT(*) FROM migration_baseline_v2 WHERE complete = 1) <> 14
  UNION ALL SELECT 'preflight status does not hold exactly 16 checks' FROM DUAL
   WHERE (SELECT COUNT(*) FROM migration_preflight_v2) <> 16
  UNION ALL SELECT CONCAT('preflight check failed: ', check_name) FROM migration_preflight_v2 WHERE passed <> 1
  UNION ALL SELECT CONCAT('data changed since baseline: ', c.table_name)
    FROM v_migration_fingerprints c LEFT JOIN migration_baseline_v2 b ON b.table_name = c.table_name
   WHERE b.table_name IS NULL OR b.row_count <> c.row_count OR b.fingerprint <> c.fingerprint OR c.complete <> 1
  UNION ALL SELECT CONCAT('unauthorized attempt status change: ', a.attempt_id, ' (', b.status, ' to ', a.status, ')')
    FROM assessment_attempts a JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
   WHERE a.status <> b.status
     AND NOT (b.status = 'in_progress' AND a.status = 'abandoned' AND COALESCE(a.finalize_reason, '') = 'legacy_interrupted_expired'
              AND a.question_model = 'legacy' AND a.submitted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id = a.attempt_id)
              AND NOT EXISTS (SELECT 1 FROM student_answers sa WHERE sa.attempt_id = a.attempt_id))
  UNION ALL SELECT CONCAT('approved-looking status change without exactly one matching audit record: ', a.attempt_id)
    FROM assessment_attempts a JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
   WHERE a.status <> b.status
     AND b.status = 'in_progress' AND a.status = 'abandoned' AND COALESCE(a.finalize_reason, '') = 'legacy_interrupted_expired'
     AND a.question_model = 'legacy' AND a.submitted_at IS NULL
     AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id = a.attempt_id)
     AND NOT EXISTS (SELECT 1 FROM student_answers sa WHERE sa.attempt_id = a.attempt_id)
     AND (SELECT COUNT(*) FROM admin_audit_log l
           WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt'
             AND l.entity_id = CAST(a.attempt_id AS CHAR)
             AND l.details LIKE '%"original_status":"in_progress"%') <> 1
  UNION ALL SELECT CONCAT('duplicate audit records for attempt: ', l.entity_id)
    FROM admin_audit_log l
   WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt'
   GROUP BY l.entity_id HAVING COUNT(*) > 1
  UNION ALL SELECT CONCAT('attempt not in baseline: ', a.attempt_id)
    FROM assessment_attempts a LEFT JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
   WHERE b.attempt_id IS NULL
  UNION ALL SELECT CONCAT('baseline attempt missing now: ', b.attempt_id)
    FROM migration_baseline_attempts b LEFT JOIN assessment_attempts a ON a.attempt_id = b.attempt_id
   WHERE a.attempt_id IS NULL
) r;
