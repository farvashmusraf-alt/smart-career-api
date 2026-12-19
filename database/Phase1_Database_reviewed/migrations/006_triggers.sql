-- =====================================================================
-- 006_triggers.sql  |  Phase 1  |  MariaDB 10.4.x
-- Database-level protection of history (defence in depth, in addition to the API):
--   1. question_versions are immutable: no UPDATE, no DELETE
--   2. at most one 'in_progress' attempt per student
--   3. a finished attempt (completed / timed_out / abandoned) can never change status again
--   4. saved assessment results cannot be edited (UPDATE) or deleted (DELETE)
-- Uses SIGNAL (supported by MariaDB 10.4). Apply with mysql CLI or phpMyAdmin.
-- Cascading cleanup: deleting a student cascades to attempts and then to results
-- (original FKs, kept). Cascaded foreign-key actions are documented NOT to activate triggers
-- in InnoDB, so deleting a student should still work. This is CONFIRMED only by running
-- validation/cascade_delete_test.sql on a scratch copy (it has not been run by the author).
-- A DIRECT "DELETE FROM assessment_results" is blocked unless the operator deliberately sets
--   SET @sc_allow_result_delete = 1;   (session variable, in their own SQL session)
-- Fallback if a server turned out to fire triggers on cascades: run the student deletion in a
-- session where that variable is set. No application code is changed or needed.
-- No cascade targets question_versions, so versions can never disappear through a cascade.
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('005');
CALL sc_begin_migration('006');

DELIMITER //

DROP TRIGGER IF EXISTS trg_qv_no_update//
CREATE TRIGGER trg_qv_no_update BEFORE UPDATE ON question_versions
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'question_versions are immutable: create a new version instead of updating';
END//

DROP TRIGGER IF EXISTS trg_qv_no_delete//
CREATE TRIGGER trg_qv_no_delete BEFORE DELETE ON question_versions
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'question_versions cannot be deleted: archive the question item instead';
END//

DROP TRIGGER IF EXISTS trg_attempt_one_active_bi//
CREATE TRIGGER trg_attempt_one_active_bi BEFORE INSERT ON assessment_attempts
FOR EACH ROW
BEGIN
  DECLARE v_student_id INT DEFAULT NULL;
  DECLARE v_active_attempt_id INT DEFAULT NULL;
  DECLARE v_not_found TINYINT DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  IF NEW.status = 'in_progress' THEN
    -- Serialize starts for the same student, including legacy clients that do not
    -- explicitly lock the student row in application code.
    SELECT student_id INTO v_student_id
      FROM students WHERE student_id = NEW.student_id FOR UPDATE;
    IF v_not_found = 1 OR v_student_id IS NULL THEN
      SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Assessment student does not exist';
    END IF;

    -- A locking read is required here: a plain EXISTS can use an old RR snapshot
    -- when a concurrent transaction waited for the student-row lock above.
    SET v_not_found = 0;
    SELECT attempt_id INTO v_active_attempt_id
      FROM assessment_attempts
     WHERE student_id = NEW.student_id AND status = 'in_progress'
     ORDER BY attempt_id DESC LIMIT 1 FOR UPDATE;
    IF v_not_found = 0 AND v_active_attempt_id IS NOT NULL THEN
      SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Student already has an in-progress assessment attempt';
    END IF;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_attempt_terminal_bu//
CREATE TRIGGER trg_attempt_terminal_bu BEFORE UPDATE ON assessment_attempts
FOR EACH ROW
BEGIN
  IF OLD.status IN ('completed','timed_out','abandoned') AND NEW.status <> OLD.status THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'A finished assessment attempt cannot change status';
  END IF;
END//

DROP TRIGGER IF EXISTS trg_result_no_update//
CREATE TRIGGER trg_result_no_update BEFORE UPDATE ON assessment_results
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Saved assessment results are immutable';
END//

DROP TRIGGER IF EXISTS trg_result_no_delete//
CREATE TRIGGER trg_result_no_delete BEFORE DELETE ON assessment_results
FOR EACH ROW
BEGIN
  IF @sc_allow_result_delete IS NULL OR @sc_allow_result_delete <> 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Saved results cannot be deleted. Deliberate cleanup: SET @sc_allow_result_delete = 1 in your session.';
  END IF;
END//

DELIMITER ;

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('006', 'Triggers: immutable versions, results cannot be updated/deleted, one active attempt, terminal status', CURRENT_USER());
