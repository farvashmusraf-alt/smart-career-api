-- Run ONLY after you have reviewed post_migration_checks.sql and accepted the migration.
-- Removes the temporary helper objects created by pre_migration_checks.sql
-- (helper objects only; no original or project table is touched).
-- After this, tools\apply_migrations.bat will refuse to run again (its gate needs these objects),
-- which is intended: the migration is finished.
DROP VIEW  IF EXISTS v_migration_fingerprints;
DROP TABLE IF EXISTS migration_preflight_v2;
DROP TABLE IF EXISTS migration_baseline_attempts;
DROP TABLE IF EXISTS migration_baseline_v2;
