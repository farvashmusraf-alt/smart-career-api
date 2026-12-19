-- =====================================================================
-- cascade_delete_test.sql  |  RUN ONLY ON A SCRATCH COPY (e.g. smart_career_db_restore_test)
-- AFTER migrations 000-007. NEVER run on the live database.   MariaDB 10.4.x
-- Question answered: does the result-delete protection (trigger trg_result_no_delete)
-- leave the ORIGINAL cascading cleanup (student -> attempts -> results) working?
-- Everything happens inside one transaction that is ROLLED BACK at the end, so no row remains
-- (AUTO_INCREMENT counters may advance, which is harmless on a scratch copy).
--
-- PART A  (must SUCCEED): deleting a test student cascades to its attempt and result.
-- PART B  (must FAIL with ERROR 1644): a direct DELETE of a result is refused.
-- PART C  (must SUCCEED): the deliberate-cleanup switch allows a direct DELETE.
-- Run each part on its own (mysql stops at the first error, which is expected in PART B).
-- If PART A fails with error 1644, this server fires triggers on cascades: delete students
-- only in a session where  SET @sc_allow_result_delete = 1;  has been executed.
-- =====================================================================
SET NAMES utf8mb4;

-- ---------- PART A: cascade cleanup must still work ----------
START TRANSACTION;
INSERT INTO students (student_name, email, password) VALUES ('CASCADE TEST', 'cascade-test@invalid.example', 'not-a-real-hash');
SET @s = LAST_INSERT_ID();
INSERT INTO assessment_attempts (student_id, assessment_id, status, submitted_at) VALUES (@s, 2, 'completed', NOW());
SET @a = LAST_INSERT_ID();
INSERT INTO assessment_results (attempt_id, total_questions, correct_answers, wrong_answers, total_score, percentage, time_taken, completed_at)
VALUES (@a, 50, 10, 40, 10, 20.00, 100, NOW());
SELECT 'before delete' AS step,
       (SELECT COUNT(*) FROM students WHERE student_id=@s) AS students,
       (SELECT COUNT(*) FROM assessment_attempts WHERE attempt_id=@a) AS attempts,
       (SELECT COUNT(*) FROM assessment_results WHERE attempt_id=@a) AS results;      -- expected 1,1,1
DELETE FROM students WHERE student_id = @s;                                          -- expected: succeeds
SELECT 'after student delete' AS step,
       (SELECT COUNT(*) FROM students WHERE student_id=@s) AS students,
       (SELECT COUNT(*) FROM assessment_attempts WHERE attempt_id=@a) AS attempts,
       (SELECT COUNT(*) FROM assessment_results WHERE attempt_id=@a) AS results;      -- expected 0,0,0
ROLLBACK;

-- ---------- PART B: direct delete must be refused (expected: ERROR 1644 45000) ----------
-- START TRANSACTION;
-- INSERT INTO students (student_name, email, password) VALUES ('DELETE TEST', 'delete-test@invalid.example', 'x');
-- SET @s = LAST_INSERT_ID();
-- INSERT INTO assessment_attempts (student_id, assessment_id, status, submitted_at) VALUES (@s, 2, 'completed', NOW());
-- SET @a = LAST_INSERT_ID();
-- INSERT INTO assessment_results (attempt_id, total_questions, correct_answers, wrong_answers, total_score, percentage, time_taken, completed_at)
-- VALUES (@a, 50, 1, 49, 1, 2.00, 100, NOW());
-- DELETE FROM assessment_results WHERE attempt_id = @a;      -- MUST FAIL
-- ROLLBACK;

-- ---------- PART C: deliberate cleanup switch (expected: succeeds) ----------
-- (same inserts as PART B, then:)
-- SET @sc_allow_result_delete = 1;
-- DELETE FROM assessment_results WHERE attempt_id = @a;      -- succeeds
-- SET @sc_allow_result_delete = NULL;
-- ROLLBACK;
