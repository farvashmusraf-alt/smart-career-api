-- =====================================================================
-- pre_migration_checks.sql  |  READ-ONLY except the baseline snapshot table.
-- Run BEFORE migration 000, after taking the backup, with application writes stopped.
-- MariaDB 10.4.x. "expected" values come from the supplied dump (smart_career_db.sql);
-- your live database may legitimately differ if students used the app since the export.
-- Section 0 stores a baseline (row counts + content checksums) that
-- post_migration_checks.sql compares against. The baseline is only written once.
-- =====================================================================
SET NAMES utf8mb4;

-- 0. Baseline snapshot -------------------------------------------------------
-- Fingerprint = SHA-256 over the ordered list of per-row SHA-256 hashes of EVERY original column
-- (all 14 original tables, including admin_tokens and student_tokens). It detects any change to
-- any stored value. It is an integrity comparison made by SQL on this server, not a signed
-- or independently authenticated proof. Row counts are stored beside it.
-- assessment_attempts.status is excluded from the fingerprint and compared row by row
-- (migration_baseline_attempts) because attempt 4 is the one approved status change.
SET SESSION group_concat_max_len = 67108864;
SET SESSION time_zone = '+00:00';   -- TIMESTAMP columns are rendered identically in pre and post runs

CREATE TABLE IF NOT EXISTS migration_baseline_v2 (
  table_name  VARCHAR(64) NOT NULL,
  row_count   BIGINT NOT NULL,
  fingerprint CHAR(64) NOT NULL,
  complete    TINYINT(1) NOT NULL,
  taken_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS migration_baseline_attempts (
  attempt_id INT NOT NULL,
  status     VARCHAR(20) NOT NULL,
  taken_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- BEGIN GENERATED FINGERPRINT VIEW (tools/generate_fingerprint_view.py)
CREATE OR REPLACE VIEW v_migration_fingerprints AS
SELECT 'admin_tokens' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`token_id` AS CHAR),'<NULL>'), IFNULL(CAST(`admin_id` AS CHAR),'<NULL>'), IFNULL(CAST(`token_hash` AS CHAR),'<NULL>'), IFNULL(CAST(`expires_at` AS CHAR),'<NULL>'), IFNULL(CAST(`revoked_at` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `token_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`token_id` AS CHAR),'<NULL>'), IFNULL(CAST(`admin_id` AS CHAR),'<NULL>'), IFNULL(CAST(`token_hash` AS CHAR),'<NULL>'), IFNULL(CAST(`expires_at` AS CHAR),'<NULL>'), IFNULL(CAST(`revoked_at` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `token_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `admin_tokens`
UNION ALL SELECT 'admins' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`admin_id` AS CHAR),'<NULL>'), IFNULL(CAST(`username` AS CHAR),'<NULL>'), IFNULL(CAST(`password` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `admin_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`admin_id` AS CHAR),'<NULL>'), IFNULL(CAST(`username` AS CHAR),'<NULL>'), IFNULL(CAST(`password` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `admin_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `admins`
UNION ALL SELECT 'assessment_attempts' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`started_at` AS CHAR),'<NULL>'), IFNULL(CAST(`submitted_at` AS CHAR),'<NULL>')), 256) ORDER BY `attempt_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`started_at` AS CHAR),'<NULL>'), IFNULL(CAST(`submitted_at` AS CHAR),'<NULL>')), 256) ORDER BY `attempt_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `assessment_attempts`
UNION ALL SELECT 'assessment_results' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`result_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`total_questions` AS CHAR),'<NULL>'), IFNULL(CAST(`correct_answers` AS CHAR),'<NULL>'), IFNULL(CAST(`wrong_answers` AS CHAR),'<NULL>'), IFNULL(CAST(`total_score` AS CHAR),'<NULL>'), IFNULL(CAST(`percentage` AS CHAR),'<NULL>'), IFNULL(CAST(`time_taken` AS CHAR),'<NULL>'), IFNULL(CAST(`completed_at` AS CHAR),'<NULL>')), 256) ORDER BY `result_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`result_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`total_questions` AS CHAR),'<NULL>'), IFNULL(CAST(`correct_answers` AS CHAR),'<NULL>'), IFNULL(CAST(`wrong_answers` AS CHAR),'<NULL>'), IFNULL(CAST(`total_score` AS CHAR),'<NULL>'), IFNULL(CAST(`percentage` AS CHAR),'<NULL>'), IFNULL(CAST(`time_taken` AS CHAR),'<NULL>'), IFNULL(CAST(`completed_at` AS CHAR),'<NULL>')), 256) ORDER BY `result_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `assessment_results`
UNION ALL SELECT 'assessments' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_name` AS CHAR),'<NULL>'), IFNULL(CAST(`total_questions` AS CHAR),'<NULL>'), IFNULL(CAST(`duration_minutes` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `assessment_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_name` AS CHAR),'<NULL>'), IFNULL(CAST(`total_questions` AS CHAR),'<NULL>'), IFNULL(CAST(`duration_minutes` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `assessment_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `assessments`
UNION ALL SELECT 'attempt_questions' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`attempt_question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`display_order` AS CHAR),'<NULL>')), 256) ORDER BY `attempt_question_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`attempt_question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`display_order` AS CHAR),'<NULL>')), 256) ORDER BY `attempt_question_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `attempt_questions`
UNION ALL SELECT 'career_roles' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_name` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `role_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_name` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `role_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `career_roles`
UNION ALL SELECT 'learning_resources' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`resource_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_title` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_type` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_url` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `resource_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`resource_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_title` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_type` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>'), IFNULL(CAST(`resource_url` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>')), 256) ORDER BY `resource_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `learning_resources`
UNION ALL SELECT 'questions' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_text` AS CHAR),'<NULL>'), IFNULL(CAST(`option_a` AS CHAR),'<NULL>'), IFNULL(CAST(`option_b` AS CHAR),'<NULL>'), IFNULL(CAST(`option_c` AS CHAR),'<NULL>'), IFNULL(CAST(`option_d` AS CHAR),'<NULL>'), IFNULL(CAST(`correct_answer` AS CHAR),'<NULL>'), IFNULL(CAST(`difficulty_level` AS CHAR),'<NULL>'), IFNULL(CAST(`explanation` AS CHAR),'<NULL>'), IFNULL(CAST(`marks` AS CHAR),'<NULL>')), 256) ORDER BY `question_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`assessment_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_text` AS CHAR),'<NULL>'), IFNULL(CAST(`option_a` AS CHAR),'<NULL>'), IFNULL(CAST(`option_b` AS CHAR),'<NULL>'), IFNULL(CAST(`option_c` AS CHAR),'<NULL>'), IFNULL(CAST(`option_d` AS CHAR),'<NULL>'), IFNULL(CAST(`correct_answer` AS CHAR),'<NULL>'), IFNULL(CAST(`difficulty_level` AS CHAR),'<NULL>'), IFNULL(CAST(`explanation` AS CHAR),'<NULL>'), IFNULL(CAST(`marks` AS CHAR),'<NULL>')), 256) ORDER BY `question_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `questions`
UNION ALL SELECT 'skills' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_name` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>')), 256) ORDER BY `skill_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`skill_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`skill_name` AS CHAR),'<NULL>'), IFNULL(CAST(`description` AS CHAR),'<NULL>')), 256) ORDER BY `skill_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `skills`
UNION ALL SELECT 'student_answers' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`answer_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`selected_answer` AS CHAR),'<NULL>'), IFNULL(CAST(`is_correct` AS CHAR),'<NULL>'), IFNULL(CAST(`answered_at` AS CHAR),'<NULL>')), 256) ORDER BY `answer_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`answer_id` AS CHAR),'<NULL>'), IFNULL(CAST(`attempt_id` AS CHAR),'<NULL>'), IFNULL(CAST(`question_id` AS CHAR),'<NULL>'), IFNULL(CAST(`selected_answer` AS CHAR),'<NULL>'), IFNULL(CAST(`is_correct` AS CHAR),'<NULL>'), IFNULL(CAST(`answered_at` AS CHAR),'<NULL>')), 256) ORDER BY `answer_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `student_answers`
UNION ALL SELECT 'student_careers' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`student_career_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`selected_at` AS CHAR),'<NULL>')), 256) ORDER BY `student_career_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`student_career_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`role_id` AS CHAR),'<NULL>'), IFNULL(CAST(`selected_at` AS CHAR),'<NULL>')), 256) ORDER BY `student_career_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `student_careers`
UNION ALL SELECT 'student_tokens' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`token_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`token_hash` AS CHAR),'<NULL>'), IFNULL(CAST(`expires_at` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>'), IFNULL(CAST(`revoked_at` AS CHAR),'<NULL>')), 256) ORDER BY `token_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`token_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`token_hash` AS CHAR),'<NULL>'), IFNULL(CAST(`expires_at` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>'), IFNULL(CAST(`revoked_at` AS CHAR),'<NULL>')), 256) ORDER BY `token_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `student_tokens`
UNION ALL SELECT 'students' AS table_name, COUNT(*) AS row_count,
       SHA2(IFNULL(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_name` AS CHAR),'<NULL>'), IFNULL(CAST(`email` AS CHAR),'<NULL>'), IFNULL(CAST(`password` AS CHAR),'<NULL>'), IFNULL(CAST(`phone` AS CHAR),'<NULL>'), IFNULL(CAST(`department` AS CHAR),'<NULL>'), IFNULL(CAST(`year_of_study` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>'), IFNULL(CAST(`account_status` AS CHAR),'<NULL>')), 256) ORDER BY `student_id` SEPARATOR ''), ''), 256) AS fingerprint,
       (IFNULL(LENGTH(GROUP_CONCAT(SHA2(CONCAT_WS(CHAR(31 USING utf8mb4), IFNULL(CAST(`student_id` AS CHAR),'<NULL>'), IFNULL(CAST(`student_name` AS CHAR),'<NULL>'), IFNULL(CAST(`email` AS CHAR),'<NULL>'), IFNULL(CAST(`password` AS CHAR),'<NULL>'), IFNULL(CAST(`phone` AS CHAR),'<NULL>'), IFNULL(CAST(`department` AS CHAR),'<NULL>'), IFNULL(CAST(`year_of_study` AS CHAR),'<NULL>'), IFNULL(CAST(`created_at` AS CHAR),'<NULL>'), IFNULL(CAST(`account_status` AS CHAR),'<NULL>')), 256) ORDER BY `student_id` SEPARATOR '')), 0) = 64 * COUNT(*)) AS complete
  FROM `students`;
-- END GENERATED FINGERPRINT VIEW

INSERT IGNORE INTO migration_baseline_v2 (table_name, row_count, fingerprint, complete)
SELECT table_name, row_count, fingerprint, complete FROM v_migration_fingerprints;

INSERT IGNORE INTO migration_baseline_attempts (attempt_id, status)
SELECT attempt_id, status FROM assessment_attempts;

SELECT 'baseline saved (first run wins); complete must be 1 for all 14' AS info,
       table_name, row_count, fingerprint, complete, taken_at
  FROM migration_baseline_v2 ORDER BY table_name;
SELECT 'attempt statuses saved' AS info, attempt_id, status FROM migration_baseline_attempts ORDER BY attempt_id;

-- 1. Server and settings (expected: 10.4.x MariaDB; 10.4.32 confirmed by owner) ------
SELECT VERSION() AS server_version, @@sql_mode AS sql_mode, @@character_set_server AS charset_server,
       @@collation_server AS collation_server, @@default_storage_engine AS default_engine, @@time_zone AS tz, NOW() AS server_now;

-- 2. Database and table engines (expected: every table InnoDB) ---------------
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
 ORDER BY TABLE_NAME;

SELECT 'NON-InnoDB TABLES (expected 0 rows below)' AS check_name;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB';

-- 2b. `questions` and `student_answers` have NO ENGINE/CHARSET clause in the supplied dump
--     (a phpMyAdmin export quirk). Confirm their REAL engine/collation on the live server.
--     Expected: ENGINE InnoDB. Collation may be latin1_swedish_ci or utf8mb4_general_ci;
--     both work (text is converted when copied into the utf8mb4 snapshot tables).
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('questions','student_answers');
-- CHECK constraints that exist on the live database (informational; MariaDB >= 10.2.22)
SELECT TABLE_NAME, CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE();

-- 3. Row counts. Expected on the supplied dump:
--    admins 1, admin_tokens 10, assessments 4, assessment_attempts 4, assessment_results 3,
--    attempt_questions 100, career_roles 4, learning_resources 3, questions 200, skills 36,
--    students 5, student_answers 60, student_careers 2, student_tokens 13
SELECT table_name, row_count FROM v_migration_fingerprints ORDER BY table_name;

-- 4. Existing foreign keys that will be replaced (expected: 2 rows, both CASCADE / RESTRICT as shown)
SELECT rc.CONSTRAINT_NAME, rc.TABLE_NAME, rc.REFERENCED_TABLE_NAME, rc.DELETE_RULE
  FROM information_schema.REFERENTIAL_CONSTRAINTS rc
 WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
   AND rc.CONSTRAINT_NAME IN ('attempt_questions_ibfk_2','student_answers_ibfk_2');
-- expected: attempt_questions_ibfk_2 -> questions CASCADE ; student_answers_ibfk_2 -> questions RESTRICT

-- 5. Legacy question bank (expected: 4 assessments x (15 Easy, 25 Medium, 10 Hard) = 200 rows)
SELECT assessment_id, difficulty_level, COUNT(*) AS n FROM questions GROUP BY assessment_id, difficulty_level ORDER BY assessment_id, difficulty_level;

-- 6. Attempt status overview (expected on dump: completed 3, in_progress 1)
SELECT status, COUNT(*) AS n FROM assessment_attempts GROUP BY status;

-- 7. Interrupted attempts that migration 004 would mark 'abandoned'.
--    Expected on the supplied dump: attempt_id 4 only (student 1, assessment 1, started 2026-11-05 12:36:02,
--    50 assigned questions, 0 saved answers, 0 result rows).
SELECT aa.attempt_id, aa.student_id, aa.assessment_id, aa.started_at, a.duration_minutes,
       aa.started_at + INTERVAL (a.duration_minutes * 60) SECOND AS deadline_would_be,
       NOW() AS now_db,
       (aa.started_at + INTERVAL (a.duration_minutes * 60) SECOND < NOW()) AS is_expired,
       (SELECT COUNT(*) FROM attempt_questions q  WHERE q.attempt_id  = aa.attempt_id) AS assigned_questions,
       (SELECT COUNT(*) FROM student_answers   sa WHERE sa.attempt_id = aa.attempt_id) AS saved_answers,
       (SELECT COUNT(*) FROM assessment_results r WHERE r.attempt_id  = aa.attempt_id) AS result_rows
  FROM assessment_attempts aa JOIN assessments a ON a.assessment_id = aa.assessment_id
 WHERE aa.status = 'in_progress';

-- 8. Data-quality checks that would make a migration step fail. ALL must return 0 rows.
SELECT 'attempt with NULL status' AS problem, attempt_id FROM assessment_attempts WHERE status IS NULL;
SELECT 'orphan attempt (no assessment)' AS problem, aa.attempt_id FROM assessment_attempts aa LEFT JOIN assessments a ON a.assessment_id=aa.assessment_id WHERE a.assessment_id IS NULL;
SELECT 'question without assessment' AS problem, q.question_id FROM questions q LEFT JOIN assessments a ON a.assessment_id=q.assessment_id WHERE a.assessment_id IS NULL;
SELECT 'question without skill' AS problem, q.question_id FROM questions q LEFT JOIN skills s ON s.skill_id=q.skill_id WHERE s.skill_id IS NULL;
SELECT 'bad correct_answer' AS problem, question_id FROM questions WHERE UPPER(correct_answer) NOT IN ('A','B','C','D');
SELECT 'bad marks' AS problem, question_id FROM questions WHERE marks <= 0;
SELECT 'option longer than 500' AS problem, question_id FROM questions WHERE CHAR_LENGTH(option_a)>500 OR CHAR_LENGTH(option_b)>500 OR CHAR_LENGTH(option_c)>500 OR CHAR_LENGTH(option_d)>500;
SELECT 'duplicate result per attempt' AS problem, attempt_id FROM assessment_results GROUP BY attempt_id HAVING COUNT(*)>1;
SELECT 'student with >1 in-progress attempt' AS problem, student_id FROM assessment_attempts WHERE status='in_progress' GROUP BY student_id HAVING COUNT(*)>1;
SELECT 'career row for missing role' AS problem, sc.student_id FROM student_careers sc LEFT JOIN career_roles r ON r.role_id=sc.role_id WHERE r.role_id IS NULL;
SELECT 'role names expected by migration 003 missing' AS problem, x.role_name
  FROM (SELECT 'Web Developer' AS role_name UNION ALL SELECT 'Python Developer' UNION ALL SELECT 'Software Developer' UNION ALL SELECT 'Data Analyst') x
  LEFT JOIN career_roles r ON r.role_name = x.role_name WHERE r.role_id IS NULL;
SELECT 'answer for question not in the questions table' AS problem, sa.answer_id FROM student_answers sa LEFT JOIN questions q ON q.question_id=sa.question_id WHERE q.question_id IS NULL;

-- 9. Name collisions: new tables must not exist yet (expected 0 rows)
SELECT 'ALREADY EXISTS' AS problem, TABLE_NAME FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
 ('learning_modules','learning_topics','learning_notes','topic_progress','youtube_resources','recommended_books',
  'external_links','mini_tests','mini_test_questions','mini_test_attempts','mini_test_attempt_answers',
  'question_items','question_versions','question_sets','question_set_items','career_selection_history',
  'student_role_attempt_counter','admin_audit_log','schema_migrations');

-- 10. PREFLIGHT STATUS RECORD (read by tools\apply_migrations.bat through validation\preflight_gate_*.sql) ----
--     Records the actual result of the data-quality / environment checks above, so "the pre-check was run"
--     is no longer inferred from the mere existence of a table. A check passes only when its problem count is 0.
--     Frozen once the migration ledger (schema_migrations) exists, so re-running this file later cannot
--     overwrite the status of a migration that has already started.
CREATE TABLE IF NOT EXISTS migration_preflight_v2 (
  check_name    VARCHAR(64) NOT NULL,
  problem_count BIGINT NOT NULL,
  passed        TINYINT(1) NOT NULL,
  checked_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (check_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @sc_ledger_exists = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations');

-- BEGIN PREFLIGHT RECORD
INSERT INTO migration_preflight_v2 (check_name, problem_count, passed)
SELECT check_name, problem_count, problem_count = 0 FROM (
  SELECT 'mariadb_10_4' AS check_name, (VERSION() NOT LIKE '10.4.%' OR VERSION() NOT LIKE '%MariaDB%') AS problem_count
  UNION ALL SELECT 'non_innodb_tables', (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB')
  UNION ALL SELECT 'attempt_null_status', (SELECT COUNT(*) FROM assessment_attempts WHERE status IS NULL)
  UNION ALL SELECT 'orphan_attempt', (SELECT COUNT(*) FROM assessment_attempts aa LEFT JOIN assessments a ON a.assessment_id = aa.assessment_id WHERE a.assessment_id IS NULL)
  UNION ALL SELECT 'question_without_assessment', (SELECT COUNT(*) FROM questions q LEFT JOIN assessments a ON a.assessment_id = q.assessment_id WHERE a.assessment_id IS NULL)
  UNION ALL SELECT 'question_without_skill', (SELECT COUNT(*) FROM questions q LEFT JOIN skills s ON s.skill_id = q.skill_id WHERE s.skill_id IS NULL)
  UNION ALL SELECT 'bad_correct_answer', (SELECT COUNT(*) FROM questions WHERE UPPER(correct_answer) NOT IN ('A','B','C','D'))
  UNION ALL SELECT 'bad_marks', (SELECT COUNT(*) FROM questions WHERE marks <= 0)
  UNION ALL SELECT 'option_longer_than_500', (SELECT COUNT(*) FROM questions WHERE CHAR_LENGTH(option_a) > 500 OR CHAR_LENGTH(option_b) > 500 OR CHAR_LENGTH(option_c) > 500 OR CHAR_LENGTH(option_d) > 500)
  UNION ALL SELECT 'duplicate_result_per_attempt', (SELECT COUNT(*) FROM (SELECT attempt_id FROM assessment_results GROUP BY attempt_id HAVING COUNT(*) > 1) z)
  UNION ALL SELECT 'students_multi_in_progress', (SELECT COUNT(*) FROM (SELECT student_id FROM assessment_attempts WHERE status = 'in_progress' GROUP BY student_id HAVING COUNT(*) > 1) z)
  UNION ALL SELECT 'career_row_missing_role', (SELECT COUNT(*) FROM student_careers sc LEFT JOIN career_roles r ON r.role_id = sc.role_id WHERE r.role_id IS NULL)
  UNION ALL SELECT 'expected_role_names_missing', 4 - (SELECT COUNT(*) FROM career_roles WHERE role_name IN ('Web Developer','Python Developer','Software Developer','Data Analyst'))
  UNION ALL SELECT 'answer_question_missing', (SELECT COUNT(*) FROM student_answers sa LEFT JOIN questions q ON q.question_id = sa.question_id WHERE q.question_id IS NULL)
  UNION ALL SELECT 'new_objects_already_exist', (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
        ('learning_modules','learning_topics','learning_notes','topic_progress','youtube_resources','recommended_books',
         'external_links','mini_tests','mini_test_questions','mini_test_attempts','mini_test_attempt_answers',
         'question_items','question_versions','question_sets','question_set_items','career_selection_history',
         'student_role_attempt_counter','admin_audit_log'))
  UNION ALL SELECT 'baseline_incomplete', 14 - (SELECT COUNT(*) FROM migration_baseline_v2 WHERE complete = 1)
) t
ON DUPLICATE KEY UPDATE
  problem_count = IF(@sc_ledger_exists = 0, VALUES(problem_count), problem_count),
  passed        = IF(@sc_ledger_exists = 0, VALUES(passed), passed),
  checked_at    = IF(@sc_ledger_exists = 0, NOW(), checked_at);
-- END PREFLIGHT RECORD

SELECT 'preflight status (every row must have passed = 1 before migrating)' AS info,
       check_name, problem_count, passed, checked_at
  FROM migration_preflight_v2 ORDER BY passed, check_name;
