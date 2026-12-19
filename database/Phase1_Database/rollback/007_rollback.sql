-- Rollback of 007_legacy_bridge.sql (MariaDB 10.4). Removes the bridge triggers only. No data changes.
-- Versions created by the triggers stay in question_versions (they are history; rollback 003/001 handle them).
SET NAMES utf8mb4;
DELIMITER //
DROP TRIGGER IF EXISTS trg_attempt_legacy_defaults_bi//
DROP TRIGGER IF EXISTS trg_attempt_legacy_lock_bi//
DROP TRIGGER IF EXISTS trg_attempt_legacy_lock_ai//
DROP TRIGGER IF EXISTS trg_attempt_legacy_unlock_au//
DROP TRIGGER IF EXISTS trg_aq_autopin_bi//
DROP TRIGGER IF EXISTS trg_sa_autopin_bi//
DROP TRIGGER IF EXISTS trg_questions_snapshot_ai//
DROP TRIGGER IF EXISTS trg_questions_version_au//
DROP TRIGGER IF EXISTS trg_student_career_locked_bu//
DELIMITER ;
DELETE FROM schema_migrations WHERE version = '007';
