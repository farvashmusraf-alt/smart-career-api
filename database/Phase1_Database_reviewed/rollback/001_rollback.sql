-- Rollback of 001_schema_core.sql (MariaDB 10.4). Drops the NEW tables only.
-- Refuses if the new tables hold real content, unless you explicitly acknowledge data loss:
--   SET @sc_force_drop_content = 1;   (in the same session, before running this file)
-- Original tables are never touched. After Phase 3+ content exists, prefer restoring the dump.
SET NAMES utf8mb4;
DELIMITER //
DROP PROCEDURE IF EXISTS sc_rb_guard_001//
CREATE PROCEDURE sc_rb_guard_001()
BEGIN
  IF @sc_force_drop_content IS NULL AND (
        EXISTS (SELECT 1 FROM learning_modules)
     OR EXISTS (SELECT 1 FROM youtube_resources)
     OR EXISTS (SELECT 1 FROM recommended_books)
     OR EXISTS (SELECT 1 FROM external_links)
     OR EXISTS (SELECT 1 FROM mini_tests)
     OR EXISTS (SELECT 1 FROM topic_progress)
     OR EXISTS (SELECT 1 FROM mini_test_attempts)
     OR EXISTS (SELECT 1 FROM question_items)
     OR EXISTS (SELECT 1 FROM question_sets)
     OR EXISTS (SELECT 1 FROM student_role_attempt_counter)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'New tables contain data. Set @sc_force_drop_content = 1 to accept data loss, or restore the dump.';
  END IF;
END//
DELIMITER ;
CALL sc_require_absent('002');
CALL sc_rb_guard_001();
DROP PROCEDURE IF EXISTS sc_rb_guard_001;

ALTER TABLE question_items DROP FOREIGN KEY IF EXISTS fk_item_current_version;
DROP TABLE IF EXISTS question_set_items;
DROP TABLE IF EXISTS question_sets;
DROP TABLE IF EXISTS admin_audit_log;
DROP TABLE IF EXISTS student_role_attempt_counter;
DROP TABLE IF EXISTS career_selection_history;
DROP TABLE IF EXISTS question_versions;
DROP TABLE IF EXISTS question_items;
DROP TABLE IF EXISTS mini_test_attempt_answers;
DROP TABLE IF EXISTS mini_test_attempts;
DROP TABLE IF EXISTS mini_test_questions;
DROP TABLE IF EXISTS mini_tests;
DROP TABLE IF EXISTS external_links;
DROP TABLE IF EXISTS recommended_books;
DROP TABLE IF EXISTS youtube_resources;
DROP TABLE IF EXISTS topic_progress;
DROP TABLE IF EXISTS learning_notes;
DROP TABLE IF EXISTS learning_topics;
DROP TABLE IF EXISTS learning_modules;
DELETE FROM schema_migrations WHERE version = '001';
