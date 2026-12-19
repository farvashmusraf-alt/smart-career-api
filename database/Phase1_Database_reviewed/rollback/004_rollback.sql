-- Rollback of 004_legacy_attempt_resolution.sql (MariaDB 10.4).
-- Restores attempts that 004 marked 'abandoned' back to 'in_progress' and clears lock backfill.
-- Requires 006 (triggers) to be rolled back first, otherwise the terminal-status trigger blocks this.
SET NAMES utf8mb4;
CALL sc_require_absent('005');
UPDATE assessment_attempts
   SET status = 'in_progress', finalize_reason = NULL
 WHERE status = 'abandoned' AND finalize_reason = 'legacy_interrupted_expired';
UPDATE student_careers SET is_locked = 0, locking_attempt_id = NULL;
DELETE FROM admin_audit_log WHERE action = 'legacy_attempt_marked_abandoned';
DELETE FROM schema_migrations WHERE version = '004';
