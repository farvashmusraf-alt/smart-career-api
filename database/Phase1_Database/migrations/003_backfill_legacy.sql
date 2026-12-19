-- =====================================================================
-- 003_backfill_legacy.sql  |  Phase 1  |  MariaDB 10.4.x
-- Fills the NEW columns/tables from existing data. It only INSERTs into new tables
-- and UPDATEs the NEW columns. Original columns of existing rows are never changed.
--   1. role availability (all four career roles available)
--   2. snapshot every legacy question into question_items/question_versions
--      (bank = 'legacy_v0', status = 'archived': never selectable for new attempts)
--   3. backfill attempts (role, deadline, legacy numbering)
--   4. link legacy attempt_questions / student_answers to their immutable snapshot
--   5. results: unanswered count
--   6. career selection history
-- Safe to re-run after a partial failure (every statement is guarded); refuses to
-- run again once recorded in schema_migrations.
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('002');
CALL sc_begin_migration('003');

-- 1. Role availability (matched by NAME, not by assumed IDs) -----------------
UPDATE career_roles
   SET availability = CASE WHEN role_name IN ('Software Developer','Web Developer','Python Developer','Data Analyst') THEN 'available' ELSE 'coming_soon' END,
       display_order = CASE role_name
                         WHEN 'Web Developer'      THEN 1
                         WHEN 'Python Developer'   THEN 2
                         WHEN 'Software Developer' THEN 3
                         WHEN 'Data Analyst'       THEN 4
                         ELSE display_order END
 WHERE role_name IN ('Web Developer','Python Developer','Software Developer','Data Analyst');

-- 2. Legacy question snapshot -------------------------------------------------
INSERT INTO question_items (item_uid, bank, role_id, skill_id, legacy_question_id, status)
SELECT CONCAT('LEG-Q', LPAD(q.question_id, 5, '0')), 'legacy_v0', a.role_id, q.skill_id, q.question_id, 'archived'
  FROM questions q
  JOIN assessments a ON a.assessment_id = q.assessment_id
 WHERE NOT EXISTS (SELECT 1 FROM question_items i WHERE i.legacy_question_id = q.question_id);

INSERT INTO question_versions
       (item_id, version_no, question_text, option_a, option_b, option_c, option_d,
        correct_option, explanation, difficulty, question_type, marks, content_hash)
SELECT i.item_id, 1, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d,
       UPPER(q.correct_answer), q.explanation, q.difficulty_level, 'unclassified', q.marks,
       SHA2(CONCAT_WS(CHAR(10), q.question_text, q.option_a, q.option_b, q.option_c, q.option_d,
                      UPPER(q.correct_answer), IFNULL(q.explanation, ''), q.difficulty_level), 256)
  FROM question_items i
  JOIN questions q ON q.question_id = i.legacy_question_id
 WHERE i.bank = 'legacy_v0'
   AND NOT EXISTS (SELECT 1 FROM question_versions v WHERE v.item_id = i.item_id AND v.version_no = 1);

UPDATE question_items i
  JOIN question_versions v ON v.item_id = i.item_id AND v.version_no = 1
   SET i.current_version_id = v.version_id
 WHERE i.bank = 'legacy_v0' AND i.current_version_id IS NULL;

-- 3. Attempts: role, duration, deadline, legacy numbering ---------------------
UPDATE assessment_attempts aa
  JOIN assessments a ON a.assessment_id = aa.assessment_id
   SET aa.role_id          = COALESCE(aa.role_id, a.role_id),
       aa.duration_seconds = COALESCE(aa.duration_seconds, a.duration_minutes * 60),
       aa.deadline_at      = COALESCE(aa.deadline_at, aa.started_at + INTERVAL (a.duration_minutes * 60) SECOND)
 WHERE aa.question_model = 'legacy';

DROP TEMPORARY TABLE IF EXISTS tmp_legacy_attempt_no;
CREATE TEMPORARY TABLE tmp_legacy_attempt_no AS
SELECT attempt_id,
       ROW_NUMBER() OVER (PARTITION BY student_id, role_id ORDER BY started_at, attempt_id) AS rn
  FROM assessment_attempts
 WHERE question_model = 'legacy';

UPDATE assessment_attempts aa
  JOIN tmp_legacy_attempt_no t ON t.attempt_id = aa.attempt_id
   SET aa.attempt_no = t.rn
 WHERE aa.attempt_no IS NULL;

DROP TEMPORARY TABLE IF EXISTS tmp_legacy_attempt_no;

-- 4. Pin legacy attempt rows to the immutable snapshot (version 1) ------------
UPDATE attempt_questions aq
  JOIN question_items i    ON i.legacy_question_id = aq.question_id
  JOIN question_versions v ON v.item_id = i.item_id AND v.version_no = 1
   SET aq.question_version_id = v.version_id
 WHERE aq.question_version_id IS NULL;

UPDATE student_answers sa
  JOIN question_items i    ON i.legacy_question_id = sa.question_id
  JOIN question_versions v ON v.item_id = i.item_id AND v.version_no = 1
   SET sa.question_version_id = v.version_id
 WHERE sa.question_version_id IS NULL;

-- 5. Results: existing rows had no unanswered concept; derive it (>= 0) -------
UPDATE assessment_results
   SET unanswered_answers = GREATEST(total_questions - correct_answers - wrong_answers, 0)
 WHERE unanswered_answers = 0;

-- Existing results predate max_score. Backfill it from the exact questions assigned
-- to each legacy attempt so the historical result API can report the real denominator.
UPDATE assessment_results r
  JOIN assessment_attempts aa ON aa.attempt_id = r.attempt_id
   SET max_score = (
       SELECT SUM(q.marks)
         FROM attempt_questions aq
         JOIN questions q ON q.question_id = aq.question_id
        WHERE aq.attempt_id = r.attempt_id
   )
 WHERE aa.question_model = 'legacy' AND r.max_score IS NULL;

-- 6. Career selection history -------------------------------------------------
INSERT INTO career_selection_history (student_id, role_id, previous_role_id, action, selected_at)
SELECT sc.student_id, sc.role_id, NULL, 'selected', sc.selected_at
  FROM student_careers sc
 WHERE NOT EXISTS (SELECT 1 FROM career_selection_history h WHERE h.student_id = sc.student_id);

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('003', 'Backfill: role availability, legacy question snapshot, attempt metadata, version links, history', CURRENT_USER());
