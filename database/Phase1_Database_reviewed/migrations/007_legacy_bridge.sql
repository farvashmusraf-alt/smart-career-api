-- =====================================================================
-- 007_legacy_bridge.sql  |  Phase 1  |  MariaDB 10.4.x
-- Keeps the EXISTING PHP code (old model) consistent with the new schema until Phase 2
-- replaces it. Found by auditing the old PHP: it INSERTs attempts / attempt_questions /
-- student_answers without the new columns, admin screens INSERT/UPDATE the legacy
-- `questions` table directly, and select_role.php changes the role without any lock check.
--   1. trg_attempt_legacy_defaults_bi : new legacy attempt gets role, duration, deadline, number
--   2. trg_aq_autopin_bi / trg_sa_autopin_bi : legacy rows are pinned to the question's
--      current immutable version automatically
--   3. trg_questions_snapshot_ai : a question added to the legacy table gets a snapshot (v1)
--   4. trg_questions_version_au   : an edit to a legacy question creates version n+1
--      (attempts already started stay pinned to the older version)
--   5. trg_student_career_locked_bu : a locked student's role cannot be changed
-- All triggers only add information or reject unsafe changes; none deletes data.
-- Rows the old code writes keep working unchanged.
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('006');
CALL sc_begin_migration('007');

-- Seed a dedicated legacy counter (bank_version=0) from the backfilled legacy
-- attempt numbers. The versioned API uses bank_version=1 and remains independent.
INSERT INTO student_role_attempt_counter (student_id, role_id, bank_version, attempts_started)
SELECT student_id, role_id, 0, MAX(attempt_no)
  FROM assessment_attempts
 WHERE question_model='legacy' AND role_id IS NOT NULL AND attempt_no IS NOT NULL
 GROUP BY student_id, role_id
ON DUPLICATE KEY UPDATE
  attempts_started=GREATEST(student_role_attempt_counter.attempts_started, VALUES(attempts_started));

DELIMITER //

DROP TRIGGER IF EXISTS trg_attempt_legacy_defaults_bi//
CREATE TRIGGER trg_attempt_legacy_defaults_bi BEFORE INSERT ON assessment_attempts
FOR EACH ROW
BEGIN
  IF NEW.question_model = 'legacy' THEN
    IF NEW.role_id IS NULL THEN
      SET NEW.role_id = (SELECT role_id FROM assessments WHERE assessment_id = NEW.assessment_id);
    END IF;
    IF NEW.duration_seconds IS NULL THEN
      SET NEW.duration_seconds = (SELECT duration_minutes * 60 FROM assessments WHERE assessment_id = NEW.assessment_id);
    END IF;
    IF NEW.deadline_at IS NULL AND NEW.duration_seconds IS NOT NULL THEN
      SET NEW.deadline_at = NOW() + INTERVAL NEW.duration_seconds SECOND;
    END IF;
    IF NEW.attempt_no IS NULL AND NEW.role_id IS NOT NULL THEN
      INSERT INTO student_role_attempt_counter (student_id, role_id, bank_version, attempts_started)
      VALUES (NEW.student_id, NEW.role_id, 0, 1)
      ON DUPLICATE KEY UPDATE attempts_started=attempts_started+1;
      SET NEW.attempt_no = (SELECT attempts_started FROM student_role_attempt_counter
                             WHERE student_id=NEW.student_id AND role_id=NEW.role_id AND bank_version=0);
    END IF;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_aq_autopin_bi//
CREATE TRIGGER trg_aq_autopin_bi BEFORE INSERT ON attempt_questions
FOR EACH ROW
BEGIN
  IF NEW.question_version_id IS NULL AND NEW.question_id IS NOT NULL THEN
    SET NEW.question_version_id = (SELECT current_version_id FROM question_items WHERE legacy_question_id = NEW.question_id);
    IF NEW.question_version_id IS NULL THEN
      SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cannot assign legacy question without an immutable question snapshot';
    END IF;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_sa_autopin_bi//
CREATE TRIGGER trg_sa_autopin_bi BEFORE INSERT ON student_answers
FOR EACH ROW
BEGIN
  IF NEW.question_version_id IS NULL AND NEW.question_id IS NOT NULL THEN
    -- prefer the version already pinned for this question in the same attempt
    SET NEW.question_version_id = (SELECT aq.question_version_id FROM attempt_questions aq
                                    WHERE aq.attempt_id = NEW.attempt_id AND aq.question_id = NEW.question_id);
    IF NEW.question_version_id IS NULL THEN
      SET NEW.question_version_id = (SELECT current_version_id FROM question_items WHERE legacy_question_id = NEW.question_id);
    END IF;
    IF NEW.question_version_id IS NULL THEN
      SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cannot save legacy answer without an immutable question snapshot';
    END IF;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_questions_snapshot_ai//
CREATE TRIGGER trg_questions_snapshot_ai AFTER INSERT ON questions
FOR EACH ROW
BEGIN
  DECLARE v_item INT;
  DECLARE v_version INT;
  INSERT INTO question_items (item_uid, bank, role_id, skill_id, legacy_question_id, status)
  SELECT CONCAT('LEG-Q', LPAD(NEW.question_id, 5, '0')), 'legacy_v0', a.role_id, NEW.skill_id, NEW.question_id, 'archived'
    FROM assessments a WHERE a.assessment_id = NEW.assessment_id;
  SET v_item = (SELECT item_id FROM question_items WHERE legacy_question_id = NEW.question_id);
  IF v_item IS NOT NULL THEN
    INSERT INTO question_versions (item_id, version_no, question_text, option_a, option_b, option_c, option_d,
                                   correct_option, explanation, difficulty, question_type, marks, content_hash)
    VALUES (v_item, 1, NEW.question_text, NEW.option_a, NEW.option_b, NEW.option_c, NEW.option_d,
            UPPER(NEW.correct_answer), NEW.explanation, NEW.difficulty_level, 'unclassified', NEW.marks,
            SHA2(CONCAT_WS(CHAR(10), NEW.question_text, NEW.option_a, NEW.option_b, NEW.option_c, NEW.option_d,
                           UPPER(NEW.correct_answer), IFNULL(NEW.explanation, ''), NEW.difficulty_level), 256));
    SET v_version = LAST_INSERT_ID();
    UPDATE question_items SET current_version_id = v_version WHERE item_id = v_item;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_questions_version_au//
CREATE TRIGGER trg_questions_version_au AFTER UPDATE ON questions
FOR EACH ROW
BEGIN
  DECLARE v_item INT;
  DECLARE v_next INT;
  DECLARE v_version INT DEFAULT NULL;
  DECLARE v_role_id INT DEFAULT NULL;
  SET v_item = (SELECT item_id FROM question_items WHERE legacy_question_id = NEW.question_id);
  IF v_item IS NOT NULL THEN
    IF NOT (OLD.question_text <=> NEW.question_text AND OLD.option_a <=> NEW.option_a AND OLD.option_b <=> NEW.option_b
            AND OLD.option_c <=> NEW.option_c AND OLD.option_d <=> NEW.option_d
            AND OLD.correct_answer <=> NEW.correct_answer AND OLD.explanation <=> NEW.explanation
            AND OLD.difficulty_level <=> NEW.difficulty_level AND OLD.marks <=> NEW.marks) THEN
      SET v_next = (SELECT IFNULL(MAX(version_no), 0) + 1 FROM question_versions WHERE item_id = v_item);
      INSERT INTO question_versions (item_id, version_no, question_text, option_a, option_b, option_c, option_d,
                                     correct_option, explanation, difficulty, question_type, marks, content_hash)
      VALUES (v_item, v_next, NEW.question_text, NEW.option_a, NEW.option_b, NEW.option_c, NEW.option_d,
              UPPER(NEW.correct_answer), NEW.explanation, NEW.difficulty_level, 'unclassified', NEW.marks,
              SHA2(CONCAT_WS(CHAR(10), NEW.question_text, NEW.option_a, NEW.option_b, NEW.option_c, NEW.option_d,
                             UPPER(NEW.correct_answer), IFNULL(NEW.explanation, ''), NEW.difficulty_level), 256));
      SET v_version = LAST_INSERT_ID();
    END IF;

    -- Metadata changes must not leave the immutable item mapped to an old role/skill.
    SET v_role_id = (SELECT role_id FROM assessments WHERE assessment_id = NEW.assessment_id);
    UPDATE question_items
       SET current_version_id = COALESCE(v_version, current_version_id),
           role_id = COALESCE(v_role_id, role_id),
           skill_id = NEW.skill_id
     WHERE item_id = v_item;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_attempt_legacy_lock_bi//
CREATE TRIGGER trg_attempt_legacy_lock_bi BEFORE INSERT ON assessment_attempts
FOR EACH ROW
BEGIN
  IF NEW.question_model='legacy' AND NEW.status='in_progress' AND NEW.role_id IS NOT NULL THEN
    UPDATE student_careers
       SET is_locked=1, locking_attempt_id=NULL
     WHERE student_id=NEW.student_id AND role_id=NEW.role_id;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_attempt_legacy_lock_ai//
CREATE TRIGGER trg_attempt_legacy_lock_ai AFTER INSERT ON assessment_attempts
FOR EACH ROW
BEGIN
  IF NEW.question_model='legacy' AND NEW.status='in_progress' AND NEW.role_id IS NOT NULL THEN
    UPDATE student_careers
       SET is_locked=1, locking_attempt_id=NEW.attempt_id
     WHERE student_id=NEW.student_id AND role_id=NEW.role_id;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_attempt_legacy_unlock_au//
CREATE TRIGGER trg_attempt_legacy_unlock_au AFTER UPDATE ON assessment_attempts
FOR EACH ROW
BEGIN
  IF OLD.question_model='legacy' AND OLD.status='in_progress'
     AND NEW.status IN ('completed','timed_out','abandoned') THEN
    UPDATE student_careers
       SET is_locked=0, locking_attempt_id=NULL
     WHERE student_id=NEW.student_id AND locking_attempt_id=NEW.attempt_id;
  END IF;
END//

DROP TRIGGER IF EXISTS trg_student_career_locked_bu//
CREATE TRIGGER trg_student_career_locked_bu BEFORE UPDATE ON student_careers
FOR EACH ROW
BEGIN
  IF OLD.is_locked = 1 AND NEW.role_id <> OLD.role_id THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Career role is locked while an assessment is in progress';
  END IF;
END//

DELIMITER ;

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('007', 'Legacy bridge: atomic attempt numbering, fail-closed snapshots, question metadata sync, role locks', CURRENT_USER());
