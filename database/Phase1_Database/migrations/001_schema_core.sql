-- =====================================================================
-- 001_schema_core.sql  |  Phase 1  |  MariaDB 10.4.x
-- Creates NEW tables only. No existing table is altered or touched.
-- All FK columns use signed INT to match the existing int(11) keys.
-- All tables: InnoDB, utf8mb4 / utf8mb4_general_ci (same as existing tables).
-- Parents are RESTRICT (never CASCADE) so content/history cannot vanish silently.
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('000');
CALL sc_begin_migration('001');

-- ---------------------------------------------------------------------
-- A. LEARNING CONTENT   (Career Role -> Module -> Topic -> Content)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS learning_modules (
  module_id   INT NOT NULL AUTO_INCREMENT,
  role_id     INT NOT NULL,
  module_no   INT NOT NULL,
  title       VARCHAR(150) NOT NULL,
  description TEXT NULL,
  status      ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (module_id),
  UNIQUE KEY uq_module_role_no (role_id, module_no),
  KEY idx_module_status (status),
  CONSTRAINT fk_module_role FOREIGN KEY (role_id) REFERENCES career_roles (role_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS learning_topics (
  topic_id   INT NOT NULL AUTO_INCREMENT,
  module_id  INT NOT NULL,
  topic_no   INT NOT NULL,
  title      VARCHAR(200) NOT NULL,
  summary    VARCHAR(500) NULL,
  status     ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (topic_id),
  UNIQUE KEY uq_topic_module_no (module_id, topic_no),
  KEY idx_topic_status (status),
  CONSTRAINT fk_topic_module FOREIGN KEY (module_id) REFERENCES learning_modules (module_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS learning_notes (
  note_id         INT NOT NULL AUTO_INCREMENT,
  topic_id        INT NOT NULL,
  section_type    ENUM('explanation','example','code_output','interview_qa','practice') NOT NULL,
  title           VARCHAR(200) NOT NULL,
  body            MEDIUMTEXT NULL,
  code_language   VARCHAR(30) NULL,
  code_snippet    MEDIUMTEXT NULL,
  expected_output TEXT NULL,
  answer_text     TEXT NULL,
  display_order   INT NOT NULL DEFAULT 0,
  status          ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (note_id),
  KEY idx_note_topic_order (topic_id, display_order),
  KEY idx_note_status (status),
  CONSTRAINT fk_note_topic FOREIGN KEY (topic_id) REFERENCES learning_topics (topic_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Topic progress. Module progress is DERIVED from this table (no duplicate table).
CREATE TABLE IF NOT EXISTS topic_progress (
  student_id   INT NOT NULL,
  topic_id     INT NOT NULL,
  status       ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
  started_at   DATETIME NULL,
  completed_at DATETIME NULL,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, topic_id),
  KEY idx_progress_topic_status (topic_id, status),
  CONSTRAINT fk_progress_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_progress_topic   FOREIGN KEY (topic_id)   REFERENCES learning_topics (topic_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- B. EXTERNAL RESOURCES (videos, books, links). No PDF/document type exists.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS youtube_resources (
  resource_id      INT NOT NULL AUTO_INCREMENT,
  role_id          INT NOT NULL,
  module_id        INT NULL,
  topic_id         INT NULL,
  title            VARCHAR(200) NOT NULL,
  video_url        VARCHAR(500) NOT NULL,
  channel_name     VARCHAR(150) NULL,
  description      TEXT NULL,
  display_order    INT NOT NULL DEFAULT 0,
  status           ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  url_check_status ENUM('unchecked','ok','broken') NOT NULL DEFAULT 'unchecked',
  url_checked_at   DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (resource_id),
  KEY idx_yt_role_status (role_id, status),
  KEY idx_yt_module (module_id),
  KEY idx_yt_topic (topic_id),
  CONSTRAINT fk_yt_role   FOREIGN KEY (role_id)   REFERENCES career_roles (role_id)       ON DELETE RESTRICT,
  CONSTRAINT fk_yt_module FOREIGN KEY (module_id) REFERENCES learning_modules (module_id) ON DELETE RESTRICT,
  CONSTRAINT fk_yt_topic  FOREIGN KEY (topic_id)  REFERENCES learning_topics (topic_id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS recommended_books (
  book_id          INT NOT NULL AUTO_INCREMENT,
  role_id          INT NOT NULL,
  module_id        INT NULL,
  topic_id         INT NULL,
  title            VARCHAR(200) NOT NULL,
  author           VARCHAR(200) NOT NULL,
  publisher        VARCHAR(150) NOT NULL,
  description      TEXT NULL,
  purchase_url     VARCHAR(500) NOT NULL,
  display_order    INT NOT NULL DEFAULT 0,
  status           ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  url_check_status ENUM('unchecked','ok','broken') NOT NULL DEFAULT 'unchecked',
  url_checked_at   DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (book_id),
  KEY idx_book_role_status (role_id, status),
  KEY idx_book_module (module_id),
  KEY idx_book_topic (topic_id),
  CONSTRAINT fk_book_role   FOREIGN KEY (role_id)   REFERENCES career_roles (role_id)       ON DELETE RESTRICT,
  CONSTRAINT fk_book_module FOREIGN KEY (module_id) REFERENCES learning_modules (module_id) ON DELETE RESTRICT,
  CONSTRAINT fk_book_topic  FOREIGN KEY (topic_id)  REFERENCES learning_topics (topic_id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS external_links (
  link_id          INT NOT NULL AUTO_INCREMENT,
  role_id          INT NOT NULL,
  module_id        INT NULL,
  topic_id         INT NULL,
  title            VARCHAR(200) NOT NULL,
  url              VARCHAR(500) NOT NULL,
  link_type        ENUM('documentation','article','practice','tool','other') NOT NULL DEFAULT 'documentation',
  description      TEXT NULL,
  display_order    INT NOT NULL DEFAULT 0,
  status           ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  url_check_status ENUM('unchecked','ok','broken') NOT NULL DEFAULT 'unchecked',
  url_checked_at   DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (link_id),
  KEY idx_link_role_status (role_id, status),
  KEY idx_link_module (module_id),
  KEY idx_link_topic (topic_id),
  CONSTRAINT fk_link_role   FOREIGN KEY (role_id)   REFERENCES career_roles (role_id)       ON DELETE RESTRICT,
  CONSTRAINT fk_link_module FOREIGN KEY (module_id) REFERENCES learning_modules (module_id) ON DELETE RESTRICT,
  CONSTRAINT fk_link_topic  FOREIGN KEY (topic_id)  REFERENCES learning_topics (topic_id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- C. OPTIONAL MINI-TESTS  (completely separate from the 50-question assessment)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mini_tests (
  mini_test_id INT NOT NULL AUTO_INCREMENT,
  topic_id     INT NOT NULL,
  title        VARCHAR(200) NOT NULL,
  status       ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (mini_test_id),
  KEY idx_minitest_topic_status (topic_id, status),
  CONSTRAINT fk_minitest_topic FOREIGN KEY (topic_id) REFERENCES learning_topics (topic_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mini_test_questions (
  mt_question_id INT NOT NULL AUTO_INCREMENT,
  mini_test_id   INT NOT NULL,
  question_text  TEXT NOT NULL,
  option_a       VARCHAR(500) NOT NULL,
  option_b       VARCHAR(500) NOT NULL,
  option_c       VARCHAR(500) NOT NULL,
  option_d       VARCHAR(500) NOT NULL,
  correct_option CHAR(1) NOT NULL,
  explanation    TEXT NULL,
  display_order  INT NOT NULL DEFAULT 0,
  status         ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (mt_question_id),
  KEY idx_mtq_test_order (mini_test_id, display_order),
  CONSTRAINT chk_mtq_correct CHECK (correct_option IN ('A','B','C','D')),
  CONSTRAINT fk_mtq_test FOREIGN KEY (mini_test_id) REFERENCES mini_tests (mini_test_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mini_test_attempts (
  mt_attempt_id   INT NOT NULL AUTO_INCREMENT,
  student_id      INT NOT NULL,
  mini_test_id    INT NOT NULL,
  total_questions INT NOT NULL,
  correct_answers INT NOT NULL,
  percentage      DECIMAL(5,2) NOT NULL,
  taken_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (mt_attempt_id),
  KEY idx_mta_student_test (student_id, mini_test_id, taken_at),
  CONSTRAINT fk_mta_student FOREIGN KEY (student_id)   REFERENCES students (student_id)       ON DELETE CASCADE,
  CONSTRAINT fk_mta_test    FOREIGN KEY (mini_test_id) REFERENCES mini_tests (mini_test_id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mini_test_attempt_answers (
  mt_attempt_id   INT NOT NULL,
  mt_question_id  INT NOT NULL,
  selected_option CHAR(1) NULL,
  is_correct      TINYINT(1) NULL,
  PRIMARY KEY (mt_attempt_id, mt_question_id),
  KEY idx_mtaa_question (mt_question_id),
  CONSTRAINT chk_mtaa_option CHECK (selected_option IS NULL OR selected_option IN ('A','B','C','D')),
  CONSTRAINT fk_mtaa_attempt  FOREIGN KEY (mt_attempt_id)  REFERENCES mini_test_attempts (mt_attempt_id)    ON DELETE CASCADE,
  CONSTRAINT fk_mtaa_question FOREIGN KEY (mt_question_id) REFERENCES mini_test_questions (mt_question_id)  ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- D. VERSIONED QUESTION BANK
--    question_items    = stable identity of a question (never changes)
--    question_versions = immutable content snapshot (trigger-protected in 006)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS question_items (
  item_id            INT NOT NULL AUTO_INCREMENT,
  item_uid           VARCHAR(40) NOT NULL,
  bank               ENUM('legacy_v0','v1') NOT NULL,
  role_id            INT NOT NULL,
  module_id          INT NULL,
  topic_id           INT NULL,
  skill_id           INT NULL,
  legacy_question_id INT NULL,
  status             ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  current_version_id INT NULL,
  created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id),
  UNIQUE KEY uq_item_uid (item_uid),
  UNIQUE KEY uq_item_legacy_question (legacy_question_id),
  UNIQUE KEY uq_item_id_role (item_id, role_id),
  KEY idx_item_role_bank_status (role_id, bank, status),
  KEY idx_item_module (module_id),
  KEY idx_item_topic (topic_id),
  KEY idx_item_skill (skill_id),
  CONSTRAINT fk_item_role   FOREIGN KEY (role_id)   REFERENCES career_roles (role_id)       ON DELETE RESTRICT,
  CONSTRAINT fk_item_module FOREIGN KEY (module_id) REFERENCES learning_modules (module_id) ON DELETE RESTRICT,
  CONSTRAINT fk_item_topic  FOREIGN KEY (topic_id)  REFERENCES learning_topics (topic_id)   ON DELETE RESTRICT,
  CONSTRAINT fk_item_skill  FOREIGN KEY (skill_id)  REFERENCES skills (skill_id)            ON DELETE RESTRICT,
  CONSTRAINT fk_item_legacy_question FOREIGN KEY (legacy_question_id) REFERENCES questions (question_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS question_versions (
  version_id          INT NOT NULL AUTO_INCREMENT,
  item_id             INT NOT NULL,
  version_no          INT NOT NULL,
  question_text       TEXT NOT NULL,
  option_a            VARCHAR(500) NOT NULL,
  option_b            VARCHAR(500) NOT NULL,
  option_c            VARCHAR(500) NOT NULL,
  option_d            VARCHAR(500) NOT NULL,
  correct_option      CHAR(1) NOT NULL,
  explanation         TEXT NULL,
  difficulty          ENUM('Easy','Medium','Hard') NOT NULL,
  question_type       ENUM('conceptual','code_output','programming_logic','debugging','scenario','application','unclassified') NOT NULL DEFAULT 'unclassified',
  marks               INT NOT NULL DEFAULT 1,
  content_hash        CHAR(64) NOT NULL,
  created_by_admin_id INT NULL,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version_id),
  UNIQUE KEY uq_version_item_no (item_id, version_no),
  KEY idx_version_difficulty (difficulty),
  KEY idx_version_admin (created_by_admin_id),
  CONSTRAINT chk_qv_correct CHECK (correct_option IN ('A','B','C','D')),
  CONSTRAINT chk_qv_marks   CHECK (marks > 0),
  CONSTRAINT fk_version_item  FOREIGN KEY (item_id) REFERENCES question_items (item_id) ON DELETE RESTRICT,
  CONSTRAINT fk_version_admin FOREIGN KEY (created_by_admin_id) REFERENCES admins (admin_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Circular reference (item -> its current version) is added after both tables exist.
CALL sc_add_fk('question_items', 'fk_item_current_version',
  'FOREIGN KEY (current_version_id) REFERENCES question_versions (version_id) ON DELETE RESTRICT');

-- ---------------------------------------------------------------------
-- E. FIXED ASSESSMENT SETS (A/B/C/D per role)
--    Composite FKs make the DATABASE enforce:
--      * an item can sit in only one set per bank_version  -> sets never overlap
--      * an item's role must equal its set's role
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS question_sets (
  set_id       INT NOT NULL AUTO_INCREMENT,
  role_id      INT NOT NULL,
  bank_version INT NOT NULL DEFAULT 1,
  set_code     CHAR(1) NOT NULL,
  status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
  published_at DATETIME NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (set_id),
  UNIQUE KEY uq_set_role_bank_code (role_id, bank_version, set_code),
  UNIQUE KEY uq_set_id_role_bank (set_id, role_id, bank_version),
  CONSTRAINT chk_set_code CHECK (set_code IN ('A','B','C','D')),
  CONSTRAINT fk_set_role FOREIGN KEY (role_id) REFERENCES career_roles (role_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS question_set_items (
  set_id       INT NOT NULL,
  role_id      INT NOT NULL,
  bank_version INT NOT NULL,
  item_id      INT NOT NULL,
  position     INT NOT NULL,
  PRIMARY KEY (set_id, item_id),
  UNIQUE KEY uq_item_once_per_bank (item_id, bank_version),
  UNIQUE KEY uq_set_position (set_id, position),
  KEY idx_si_set (set_id, role_id, bank_version),
  KEY idx_si_item (item_id, role_id),
  CONSTRAINT fk_si_set  FOREIGN KEY (set_id, role_id, bank_version)
        REFERENCES question_sets (set_id, role_id, bank_version) ON DELETE RESTRICT,
  CONSTRAINT fk_si_item FOREIGN KEY (item_id, role_id)
        REFERENCES question_items (item_id, role_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- F. CAREER HISTORY, ATTEMPT SEQUENCING, ADMIN AUDIT
-- ---------------------------------------------------------------------
-- student_careers keeps ONE row per student (UNIQUE student_id) = current role.
-- This table keeps the full history of selections/changes.
CREATE TABLE IF NOT EXISTS career_selection_history (
  history_id       INT NOT NULL AUTO_INCREMENT,
  student_id       INT NOT NULL,
  role_id          INT NOT NULL,
  previous_role_id INT NULL,
  action           ENUM('selected','changed') NOT NULL,
  selected_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (history_id),
  KEY idx_csh_student_time (student_id, selected_at),
  KEY idx_csh_role (role_id),
  KEY idx_csh_prev_role (previous_role_id),
  CONSTRAINT fk_csh_student FOREIGN KEY (student_id)       REFERENCES students (student_id)    ON DELETE CASCADE,
  CONSTRAINT fk_csh_role    FOREIGN KEY (role_id)          REFERENCES career_roles (role_id)   ON DELETE RESTRICT,
  CONSTRAINT fk_csh_prev    FOREIGN KEY (previous_role_id) REFERENCES career_roles (role_id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One row per (student, role, bank_version). The API locks this row (FOR UPDATE)
-- and increments it to assign attempt_no. Set = (attempt_no - 1) mod 4.
CREATE TABLE IF NOT EXISTS student_role_attempt_counter (
  student_id       INT NOT NULL,
  role_id          INT NOT NULL,
  bank_version     INT NOT NULL DEFAULT 1,
  attempts_started INT NOT NULL DEFAULT 0,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, role_id, bank_version),
  KEY idx_srac_role (role_id),
  CONSTRAINT chk_srac_nonneg CHECK (attempts_started >= 0),
  CONSTRAINT fk_srac_student FOREIGN KEY (student_id) REFERENCES students (student_id)  ON DELETE CASCADE,
  CONSTRAINT fk_srac_role    FOREIGN KEY (role_id)    REFERENCES career_roles (role_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS admin_audit_log (
  log_id      BIGINT NOT NULL AUTO_INCREMENT,
  admin_id    INT NULL,
  action      VARCHAR(60) NOT NULL,
  entity_type VARCHAR(60) NOT NULL,
  entity_id   VARCHAR(64) NULL,
  details     TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_admin_time (admin_id, created_at),
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES admins (admin_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('001', 'Create new tables: learning, resources, mini-tests, versioned questions, sets, history, counter, audit', CURRENT_USER());
