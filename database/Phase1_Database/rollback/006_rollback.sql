-- Rollback of 006_triggers.sql (MariaDB 10.4). Removes triggers only. No data changes.
SET NAMES utf8mb4;
CALL sc_require_absent('007');
DELIMITER //
DROP TRIGGER IF EXISTS trg_qv_no_update//
DROP TRIGGER IF EXISTS trg_qv_no_delete//
DROP TRIGGER IF EXISTS trg_attempt_one_active_bi//
DROP TRIGGER IF EXISTS trg_attempt_terminal_bu//
DROP TRIGGER IF EXISTS trg_result_no_update//
DROP TRIGGER IF EXISTS trg_result_no_delete//
DELIMITER ;
DELETE FROM schema_migrations WHERE version = '006';
