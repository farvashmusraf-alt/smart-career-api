-- Rollback of 000_helpers.sql (MariaDB 10.4). Removes helper procedures and bookkeeping table.
SET NAMES utf8mb4;
-- Refuse if any later migration is still recorded (otherwise the ledger would be lost).
CALL sc_require_absent('001');
DROP PROCEDURE IF EXISTS sc_begin_migration;
DROP PROCEDURE IF EXISTS sc_require_migration;
DROP PROCEDURE IF EXISTS sc_require_absent;
DROP PROCEDURE IF EXISTS sc_add_fk;
DROP TABLE IF EXISTS schema_migrations;
