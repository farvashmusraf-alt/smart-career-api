-- Rollback of 005_constraints.sql (MariaDB 10.4). Removes constraints only. No data changes.
SET NAMES utf8mb4;
CALL sc_require_absent('006');
ALTER TABLE assessment_attempts DROP FOREIGN KEY IF EXISTS fk_attempt_role;
ALTER TABLE assessment_attempts DROP FOREIGN KEY IF EXISTS fk_attempt_set;
DROP INDEX IF EXISTS uq_attempt_student_role_model_no ON assessment_attempts;
DELETE FROM schema_migrations WHERE version = '005';
