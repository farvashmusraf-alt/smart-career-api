-- Rollback of 002_alter_existing.sql (MariaDB 10.4).
-- Restores the ORIGINAL structure, including the original foreign keys
-- (attempt_questions_ibfk_2 ON DELETE CASCADE, student_answers_ibfk_2).
-- Refuses if rows exist that cannot exist in the original structure.
SET NAMES utf8mb4;
DELIMITER //
DROP PROCEDURE IF EXISTS sc_rb_guard_002//
CREATE PROCEDURE sc_rb_guard_002()
BEGIN
  IF EXISTS (SELECT 1 FROM attempt_questions WHERE question_id IS NULL)
     OR EXISTS (SELECT 1 FROM student_answers WHERE question_id IS NULL)
     OR EXISTS (SELECT 1 FROM assessment_attempts WHERE status = 'abandoned')
     OR EXISTS (SELECT 1 FROM assessment_attempts WHERE question_model = 'versioned') THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Rows exist that the original schema cannot hold. Restore from the dump instead.';
  END IF;
END//
DELIMITER ;
CALL sc_require_absent('003');
CALL sc_rb_guard_002();
DROP PROCEDURE IF EXISTS sc_rb_guard_002;

-- student_careers
ALTER TABLE student_careers DROP FOREIGN KEY IF EXISTS fk_sc_locking_attempt;
DROP INDEX IF EXISTS uq_sc_locking_attempt ON student_careers;
ALTER TABLE student_careers
  DROP COLUMN IF EXISTS is_locked,
  DROP COLUMN IF EXISTS locking_attempt_id,
  DROP COLUMN IF EXISTS updated_at;

-- assessment_results
ALTER TABLE assessment_results
  DROP COLUMN IF EXISTS unanswered_answers,
  DROP COLUMN IF EXISTS max_score;

-- student_answers: restore original FK (no explicit ON DELETE => RESTRICT)
ALTER TABLE student_answers DROP FOREIGN KEY IF EXISTS fk_sa_version;
ALTER TABLE student_answers DROP FOREIGN KEY IF EXISTS fk_sa_legacy_question;
DROP INDEX IF EXISTS uq_sa_attempt_version ON student_answers;
ALTER TABLE student_answers DROP COLUMN IF EXISTS question_version_id;
ALTER TABLE student_answers MODIFY COLUMN question_id INT NOT NULL;
CALL sc_add_fk('student_answers', 'student_answers_ibfk_2',
  'FOREIGN KEY (question_id) REFERENCES questions (question_id)');

-- attempt_questions: restore original FK (ON DELETE CASCADE)
ALTER TABLE attempt_questions DROP FOREIGN KEY IF EXISTS fk_aq_version;
ALTER TABLE attempt_questions DROP FOREIGN KEY IF EXISTS fk_aq_legacy_question;
DROP INDEX IF EXISTS uq_aq_attempt_version ON attempt_questions;
ALTER TABLE attempt_questions DROP COLUMN IF EXISTS question_version_id;
ALTER TABLE attempt_questions MODIFY COLUMN question_id INT NOT NULL;
CALL sc_add_fk('attempt_questions', 'attempt_questions_ibfk_2',
  'FOREIGN KEY (question_id) REFERENCES questions (question_id) ON DELETE CASCADE');

-- assessment_attempts
DROP INDEX IF EXISTS idx_attempt_status_deadline ON assessment_attempts;
DROP INDEX IF EXISTS idx_attempt_role ON assessment_attempts;
DROP INDEX IF EXISTS idx_attempt_set ON assessment_attempts;
ALTER TABLE assessment_attempts
  DROP COLUMN IF EXISTS role_id,
  DROP COLUMN IF EXISTS attempt_no,
  DROP COLUMN IF EXISTS question_model,
  DROP COLUMN IF EXISTS set_id,
  DROP COLUMN IF EXISTS duration_seconds,
  DROP COLUMN IF EXISTS deadline_at,
  DROP COLUMN IF EXISTS last_saved_at,
  DROP COLUMN IF EXISTS finalize_reason;
ALTER TABLE assessment_attempts
  MODIFY COLUMN status ENUM('in_progress','completed','timed_out') DEFAULT 'in_progress';

-- career_roles
ALTER TABLE career_roles
  DROP COLUMN IF EXISTS availability,
  DROP COLUMN IF EXISTS display_order,
  DROP COLUMN IF EXISTS updated_at;

DELETE FROM schema_migrations WHERE version = '002';
