@echo off
REM Rehearsal shortcut: applies migrations to the RESTORED COPY smart_career_db_restore_test, never to the live database.
REM Usage: apply_to_restore_test.bat [start_from] [resume_partial]      (3 digits each, both optional)
REM Create the copy first with verify_backup.bat, and run validation\pre_migration_checks.sql on the copy.
call "%~dp0apply_migrations.bat" smart_career_db_restore_test %1 %2
exit /b %ERRORLEVEL%
