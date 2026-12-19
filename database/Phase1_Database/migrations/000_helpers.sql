-- =====================================================================
-- 000_helpers.sql  |  Smart Career Assessment System  |  Phase 1
-- Target: MariaDB 10.4.x  (NOT MySQL 8)
-- Purpose: migration bookkeeping + small idempotency helper procedures.
-- Additive only. Touches no existing table.
-- Apply with the mysql CLI or phpMyAdmin "Import" (both understand DELIMITER).
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS schema_migrations (
  version      VARCHAR(20)  NOT NULL,
  description  VARCHAR(255) NOT NULL,
  applied_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  applied_by   VARCHAR(100) NULL,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DELIMITER //

-- Stops the script if this migration was already recorded (prevents double-run).
DROP PROCEDURE IF EXISTS sc_begin_migration//
CREATE PROCEDURE sc_begin_migration(IN p_version VARCHAR(20))
BEGIN
  DECLARE v_msg VARCHAR(120);
  IF EXISTS (SELECT 1 FROM schema_migrations WHERE BINARY version = BINARY p_version) THEN
    SET v_msg = CONCAT('Migration ', p_version, ' is already applied. Refusing to run twice.');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
  END IF;
END//

-- Stops the script if a prerequisite migration is missing (enforces order).
DROP PROCEDURE IF EXISTS sc_require_migration//
CREATE PROCEDURE sc_require_migration(IN p_version VARCHAR(20))
BEGIN
  DECLARE v_msg VARCHAR(120);
  IF NOT EXISTS (SELECT 1 FROM schema_migrations WHERE BINARY version = BINARY p_version) THEN
    SET v_msg = CONCAT('Migration ', p_version, ' must be applied first.');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
  END IF;
END//

-- Rollback helper: stops if a LATER migration is still applied (enforces reverse order).
DROP PROCEDURE IF EXISTS sc_require_absent//
CREATE PROCEDURE sc_require_absent(IN p_version VARCHAR(20))
BEGIN
  DECLARE v_msg VARCHAR(120);
  IF EXISTS (SELECT 1 FROM schema_migrations WHERE BINARY version = BINARY p_version) THEN
    SET v_msg = CONCAT('Roll back migration ', p_version, ' first.');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
  END IF;
END//

-- Adds a foreign key only when a constraint of that name does not exist yet.
-- p_definition example:
--   'FOREIGN KEY (role_id) REFERENCES career_roles(role_id) ON DELETE RESTRICT'
DROP PROCEDURE IF EXISTS sc_add_fk//
CREATE PROCEDURE sc_add_fk(IN p_table VARCHAR(64), IN p_name VARCHAR(64), IN p_definition TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
     WHERE BINARY CONSTRAINT_SCHEMA = BINARY DATABASE()
       AND BINARY TABLE_NAME = BINARY p_table
       AND BINARY CONSTRAINT_NAME = BINARY p_name
       AND BINARY CONSTRAINT_TYPE = BINARY 'FOREIGN KEY'
  ) THEN
    SET @sc_sql = CONCAT('ALTER TABLE `', p_table, '` ADD CONSTRAINT `', p_name, '` ', p_definition);
    PREPARE sc_stmt FROM @sc_sql;
    EXECUTE sc_stmt;
    DEALLOCATE PREPARE sc_stmt;
  END IF;
END//

DELIMITER ;

INSERT IGNORE INTO schema_migrations (version, description, applied_by)
VALUES ('000', 'Migration bookkeeping and helper procedures', CURRENT_USER());

