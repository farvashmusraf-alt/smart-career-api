-- Rollback of 003_backfill_legacy.sql (MariaDB 10.4).
-- Removes ONLY what 003 added: legacy snapshot, backfilled columns, history rows.
-- Refuses to run if new-bank content or versioned attempts exist (restore from the dump instead).
SET NAMES utf8mb4;
DELIMITER //
DROP PROCEDURE IF EXISTS sc_rb_guard_003//
CREATE PROCEDURE sc_rb_guard_003()
BEGIN
  IF EXISTS (SELECT 1 FROM question_items WHERE bank <> 'legacy_v0')
     OR EXISTS (SELECT 1 FROM assessment_attempts WHERE question_model = 'versioned')
     OR EXISTS (SELECT 1 FROM question_versions v JOIN question_items i ON i.item_id = v.item_id
                 WHERE i.bank = 'legacy_v0' AND v.version_no > 1) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'New-bank data exists. Restore from the pre-migration dump instead of rolling back.';
  END IF;
END//
DELIMITER ;
CALL sc_require_absent('004');
CALL sc_rb_guard_003();
DROP PROCEDURE IF EXISTS sc_rb_guard_003;

UPDATE attempt_questions SET question_version_id = NULL;
UPDATE student_answers   SET question_version_id = NULL;
UPDATE assessment_attempts
   SET role_id = NULL, attempt_no = NULL, duration_seconds = NULL, deadline_at = NULL
 WHERE question_model = 'legacy';
UPDATE assessment_results SET unanswered_answers = 0, max_score = NULL;
DELETE FROM career_selection_history;
UPDATE question_items SET current_version_id = NULL WHERE bank = 'legacy_v0';
DELETE FROM question_versions WHERE item_id IN (SELECT item_id FROM question_items WHERE bank = 'legacy_v0');
DELETE FROM question_items WHERE bank = 'legacy_v0';
UPDATE career_roles SET availability = 'coming_soon', display_order = 0;
DELETE FROM schema_migrations WHERE version = '003';
