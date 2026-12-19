-- =====================================================================
-- 005_constraints.sql  |  Phase 1  |  MariaDB 10.4.x
-- Adds constraints that need the backfilled data from 003/004.
-- If any existing data violated a constraint, the statement fails WITHOUT changing
-- data (and 005 is not recorded). validation/pre_migration_checks.sql looks for such
-- violations beforehand. NOTE: no generated columns are used (see docs, section 6).
-- =====================================================================
SET NAMES utf8mb4;
CALL sc_require_migration('004');
CALL sc_begin_migration('005');

-- Informational: duplicates that would block the unique index (expected: no rows)
SELECT student_id, role_id, question_model, attempt_no, COUNT(*) AS duplicates
  FROM assessment_attempts
 WHERE attempt_no IS NOT NULL
 GROUP BY student_id, role_id, question_model, attempt_no
HAVING COUNT(*) > 1;

-- Attempt sequencing: one attempt number per (student, role, model)
CREATE UNIQUE INDEX IF NOT EXISTS uq_attempt_student_role_model_no
    ON assessment_attempts (student_id, role_id, question_model, attempt_no);

-- Attempts must reference a real role and (for new model) a real set
CALL sc_add_fk('assessment_attempts', 'fk_attempt_role',
  'FOREIGN KEY (role_id) REFERENCES career_roles (role_id) ON DELETE RESTRICT');
CALL sc_add_fk('assessment_attempts', 'fk_attempt_set',
  'FOREIGN KEY (set_id) REFERENCES question_sets (set_id) ON DELETE RESTRICT');

INSERT INTO schema_migrations (version, description, applied_by)
VALUES ('005', 'Unique attempt numbering; attempt role/set foreign keys', CURRENT_USER());
