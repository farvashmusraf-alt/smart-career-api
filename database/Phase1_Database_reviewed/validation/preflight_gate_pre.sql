-- SC_HELPER: preflight_gate_pre
-- EXPECTED_PREFLIGHT_CHECKS: 16
-- Used by tools\apply_migrations.bat BEFORE migration 002 is recorded. READ-ONLY (one SELECT).
-- Prints one line per reason the pre-migration validation does NOT currently hold; no output = gate passed.
-- Checks the ACTUAL recorded status, not just that helper tables exist:
--   * baseline has 14 complete fingerprints; preflight table holds exactly 16 checks, all passed
--   * every original table still equals the baseline (row count + SHA-256 fingerprint)
--   * every attempt still has its baseline status; no attempt appeared or disappeared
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
  UNION ALL SELECT CONCAT('attempt status changed since baseline: ', a.attempt_id)
    FROM assessment_attempts a JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
   WHERE a.status <> b.status
  UNION ALL SELECT CONCAT('attempt not in baseline: ', a.attempt_id)
    FROM assessment_attempts a LEFT JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
   WHERE b.attempt_id IS NULL
  UNION ALL SELECT CONCAT('baseline attempt missing now: ', b.attempt_id)
    FROM migration_baseline_attempts b LEFT JOIN assessment_attempts a ON a.attempt_id = b.attempt_id
   WHERE a.attempt_id IS NULL
) r;
