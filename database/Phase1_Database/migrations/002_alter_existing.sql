-- =====================================================================
-- 002_alter_existing.sql  |  Phase 1  |  MariaDB 10.4.x
-- Changes to EXISTING tables. Every change is additive or a widening:
--   * new nullable / defaulted columns
--   * attempt status enum gains one value ('abandoned'); no value removed
--   * attempt_questions.question_id and student_answers.question_id become NULLable
--     (new-bank questions have no row in the legacy `questions` table)
--   * the history foreign keys change from CASCADE to RESTRICT (data-loss fix)
-- No row is deleted. No existing column is dropped or renamed.
-- Existing PHP code keeps working: all new columns have defaults / allow NULL.
-- IMPORTANT: run with all application writes stopped (maintenance window).
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('001');
CALL sc_begin_migration('002');

-- ---------------------------------------------------------------------
-- career_roles: availability controlled from the database/admin panel
-- Default 'coming_soon' => roles created later are never selectable by accident.
-- ---------------------------------------------------------------------
ALTER TABLE career_roles
  ADD COLUMN IF NOT EXISTS availability  ENUM('available','coming_soon','hidden') NOT NULL DEFAULT 'coming_soon',
  ADD COLUMN IF NOT EXISTS display_order INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- ---------------------------------------------------------------------
-- assessment_attempts
--   question_model 'legacy'    = old model (attempt_questions -> questions)
--   question_model 'versioned' = new model (attempt_questions -> question_versions)
--   DEFAULT 'legacy' keeps old PHP INSERTs valid until the Phase 2 backend replaces them.
-- ---------------------------------------------------------------------
ALTER TABLE assessment_attempts
  MODIFY COLUMN status ENUM('in_progress','completed','timed_out','abandoned') NOT NULL DEFAULT 'in_progress',
  ADD COLUMN IF NOT EXISTS role_id          INT NULL AFTER assessment_id,
  ADD COLUMN IF NOT EXISTS attempt_no       INT NULL AFTER role_id,
  ADD COLUMN IF NOT EXISTS question_model   ENUM('legacy','versioned') NOT NULL DEFAULT 'legacy' AFTER attempt_no,
  ADD COLUMN IF NOT EXISTS set_id           INT NULL AFTER question_model,
  ADD COLUMN IF NOT EXISTS duration_seconds INT NULL AFTER set_id,
  ADD COLUMN IF NOT EXISTS deadline_at      DATETIME NULL AFTER duration_seconds,
  ADD COLUMN IF NOT EXISTS last_saved_at    DATETIME NULL AFTER deadline_at,
  ADD COLUMN IF NOT EXISTS finalize_reason  VARCHAR(60) NULL AFTER last_saved_at;

CREATE INDEX IF NOT EXISTS idx_attempt_status_deadline ON assessment_attempts (status, deadline_at);
CREATE INDEX IF NOT EXISTS idx_attempt_role            ON assessment_attempts (role_id);
CREATE INDEX IF NOT EXISTS idx_attempt_set             ON assessment_attempts (set_id);
CREATE INDEX IF NOT EXISTS idx_attempt_student_status  ON assessment_attempts (student_id, status);

-- ---------------------------------------------------------------------
-- attempt_questions
-- Original FK attempt_questions_ibfk_2 was ON DELETE CASCADE to `questions`:
-- deleting a question would silently delete assigned-question history.
-- Replaced by RESTRICT. Dropped and re-added in this same file (no gap in practice).
-- ---------------------------------------------------------------------
ALTER TABLE attempt_questions DROP FOREIGN KEY IF EXISTS attempt_questions_ibfk_2;

ALTER TABLE attempt_questions
  MODIFY COLUMN question_id INT NULL,
  ADD COLUMN IF NOT EXISTS question_version_id INT NULL AFTER question_id;

CALL sc_add_fk('attempt_questions', 'fk_aq_legacy_question',
  'FOREIGN KEY (question_id) REFERENCES questions (question_id) ON DELETE RESTRICT');
CALL sc_add_fk('attempt_questions', 'fk_aq_version',
  'FOREIGN KEY (question_version_id) REFERENCES question_versions (version_id) ON DELETE RESTRICT');

CREATE UNIQUE INDEX IF NOT EXISTS uq_aq_attempt_version ON attempt_questions (attempt_id, question_version_id);

-- ---------------------------------------------------------------------
-- student_answers
-- Unanswered question = row with selected_answer NULL and is_correct NULL.
-- ---------------------------------------------------------------------
ALTER TABLE student_answers DROP FOREIGN KEY IF EXISTS student_answers_ibfk_2;

ALTER TABLE student_answers
  MODIFY COLUMN question_id INT NULL,
  ADD COLUMN IF NOT EXISTS question_version_id INT NULL AFTER question_id;

CALL sc_add_fk('student_answers', 'fk_sa_legacy_question',
  'FOREIGN KEY (question_id) REFERENCES questions (question_id) ON DELETE RESTRICT');
CALL sc_add_fk('student_answers', 'fk_sa_version',
  'FOREIGN KEY (question_version_id) REFERENCES question_versions (version_id) ON DELETE RESTRICT');

CREATE UNIQUE INDEX IF NOT EXISTS uq_sa_attempt_version ON student_answers (attempt_id, question_version_id);

-- ---------------------------------------------------------------------
-- assessment_results: unanswered is a separate count (never counted as wrong)
-- ---------------------------------------------------------------------
ALTER TABLE assessment_results
  ADD COLUMN IF NOT EXISTS unanswered_answers INT NOT NULL DEFAULT 0 AFTER wrong_answers,
  ADD COLUMN IF NOT EXISTS max_score          INT NULL AFTER total_score;

-- ---------------------------------------------------------------------
-- student_careers (one row per student = CURRENT role) gets the role lock.
-- Lock is changed only inside the same transaction that starts / finishes an attempt.
-- ---------------------------------------------------------------------
ALTER TABLE student_careers
  ADD COLUMN IF NOT EXISTS is_locked          TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS locking_attempt_id INT NULL,
  ADD COLUMN IF NOT EXISTS updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CALL sc_add_fk('student_careers', 'fk_sc_locking_attempt',
  'FOREIGN KEY (locking_attempt_id) REFERENCES assessment_attempts (attempt_id) ON DELETE SET NULL');

CREATE UNIQUE INDEX IF NOT EXISTS uq_sc_locking_attempt ON student_careers (locking_attempt_id);

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('002', 'Alter existing tables: availability, attempt model/deadline/status, nullable question_id, version links, lock columns', CURRENT_USER());
