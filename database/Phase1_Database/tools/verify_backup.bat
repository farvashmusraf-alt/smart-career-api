@echo off
REM =====================================================================================
REM verify_backup.bat  -  restore-tests a backup into a NEW scratch database and compares the
REM source database with the restored copy: (1) all 14 original tables exist, (2) row counts of
REM all 14 tables, (3) a SHA-256 content fingerprint of EVERY column of all 14 tables.
REM
REM Usage:  verify_backup.bat BACKUP_FILE [scratch_db] [source_db]
REM   scratch_db  default: smart_career_db_restore_test   (must NOT exist yet)
REM   source_db   default: smart_career_db                (READ ONLY, see below)
REM
REM VERIFIED-BACKUP MARKER (used by apply_migrations.bat before it will touch the live database)
REM   * ALL marker files are deleted at the very start of every run, before anything else, so an
REM     old marker can never survive a new attempt.  They are re-created only after EVERY check passed.
REM   * Four files in ..\backups : last_verified_backup.txt (the backup path, written LAST),
REM     last_verified_backup.sha256, last_verified_source_db.txt, last_verified_fingerprints.txt.
REM   * Every failure path deletes them again.  The backup file is hashed (SHA-256) before the
REM     restore and again at the end; the marker is written only if the hash did not change.
REM
REM Safety rules built in:
REM   * NEVER drops or overwrites a database. If the scratch database already exists the script
REM     STOPS (exit 2) and asks you to choose another name or remove it yourself.
REM   * Refuses a scratch name equal to the source, to smart_career_db, or to a system database.
REM   * Refuses a backup file that contains USE or CREATE DATABASE lines.
REM   * The source database is read only: only SELECT/SET statements, and every connection that can
REM     read it starts with  --init-command="SET SESSION TRANSACTION READ ONLY"  ^(server-side enforcement^).
REM   * Backup paths with spaces or special characters: every use of the path is inside double quotes.
REM
REM SQL helper files are run ONLY by input redirection ^(mysql.exe ... ^< file.sql^); the mysql client
REM command SOURCE is not used.  Parameters are passed by writing a temp .sql file that starts with SET lines.
REM
REM Exit codes: 0 all passed, 1 usage/connection/restore error, 2 scratch exists, 3 table missing,
REM             4 row-count mismatch, 5 content-fingerprint problem, 6 marker could not be reset or written
REM Batch style: one command per line, no parenthesised blocks, no command chaining, an explicit
REM "if errorlevel 1 goto" after every external command ^(checked by tools\static_check.py and simulated by
REM tools\batch_tests.py - neither is a Windows run^).
REM NOTE: this script has NOT been executed on Windows.
REM =====================================================================================
setlocal EnableExtensions
set "MYSQLBIN=E:\xampp\mysql\bin"
set "CNF=%~dp0my_migration.cnf"
set "BKDIR=%~dp0..\backups"
set "MARKER=%BKDIR%\last_verified_backup.txt"
set "MARKSHA=%BKDIR%\last_verified_backup.sha256"
set "MARKSRC=%BKDIR%\last_verified_source_db.txt"
set "MARKFP=%BKDIR%\last_verified_fingerprints.txt"

call :nomarkers
if exist "%MARKER%" goto :cannotreset
if exist "%MARKSHA%" goto :cannotreset
if exist "%MARKSRC%" goto :cannotreset
if exist "%MARKFP%" goto :cannotreset

set "BACKUP=%~1"
set "SCRATCH=%~2"
set "SOURCE=%~3"
if "%SCRATCH%"=="" set "SCRATCH=smart_career_db_restore_test"
if "%SOURCE%"=="" set "SOURCE=smart_career_db"
if "%BACKUP%"=="" goto :usage
if not exist "%BACKUP%" goto :nobackup
if not exist "%CNF%" goto :nocnf

set SCRATCH | findstr /R /X /C:"SCRATCH=[A-Za-z0-9_][A-Za-z0-9_]*" >nul
if errorlevel 1 goto :badname
set SOURCE | findstr /R /X /C:"SOURCE=[A-Za-z0-9_][A-Za-z0-9_]*" >nul
if errorlevel 1 goto :badname
if /I "%SCRATCH%"=="%SOURCE%" goto :samename
if /I "%SCRATCH%"=="smart_career_db" goto :samename
for %%D in (mysql information_schema performance_schema sys phpmyadmin test) do if /I "%SCRATCH%"=="%%D" goto :samename

findstr /I /R /C:"^USE " /C:"^CREATE DATABASE" "%BACKUP%" >nul
if not errorlevel 1 goto :unsafebackup

for %%I in ("%BACKUP%") do set "BACKUP_FULL=%%~fI"
set "WORK=%TEMP%\sc_vb_%RANDOM%%RANDOM%"
set "TMPF=%WORK%_out.txt"
set "SQLTMP=%WORK%_q.sql"
set "FPS=%WORK%_fp_source.txt"
set "FPD=%WORK%_fp_restored.txt"
set "HASHF=%WORK%_hash.txt"

call :readsha "%BACKUP_FULL%"
if errorlevel 1 goto :hashfail
set "BSHA=%SHA_OUT%"

"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='%SOURCE%'" > "%TMPF%" 2>nul
if errorlevel 1 goto :noconnect
set "N="
set /p N=<"%TMPF%"
if not "%N%"=="1" goto :nosource

"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='%SCRATCH%'" > "%TMPF%" 2>nul
if errorlevel 1 goto :noconnect
set "N="
set /p N=<"%TMPF%"
if not "%N%"=="0" goto :scratchexists

echo Creating NEW scratch database %SCRATCH% ...
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" -e "CREATE DATABASE %SCRATCH% CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
if errorlevel 1 goto :restorefail
echo Restoring "%BACKUP_FULL%" into %SCRATCH% ...
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" %SCRATCH% < "%BACKUP_FULL%"
if errorlevel 1 goto :restorefail

echo.
echo [1/3] Checking that all 14 original tables exist in %SCRATCH% ...
> "%SQLTMP%" echo SET @dst='%SCRATCH%';
type "%~dp0verify_restore_tables.sql" >> "%SQLTMP%"
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B < "%SQLTMP%" > "%TMPF%"
if errorlevel 1 goto :restorefail
for %%A in ("%TMPF%") do set "SZ=%%~zA"
if not "%SZ%"=="0" goto :missingtables
echo       all 14 tables present.

echo [2/3] Comparing row counts of all 14 tables: %SOURCE% ^(source, read only^) vs %SCRATCH% ^(restored^)
> "%SQLTMP%" echo SET @src='%SOURCE%'; SET @dst='%SCRATCH%';
type "%~dp0verify_restore_counts.sql" >> "%SQLTMP%"
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -t < "%SQLTMP%" > "%TMPF%"
if errorlevel 1 goto :restorefail
type "%TMPF%"
findstr /C:"MISMATCH" "%TMPF%" >nul
if not errorlevel 1 goto :mismatch
findstr /C:"MATCH" "%TMPF%" >nul
if errorlevel 1 goto :restorefail

echo.
echo [3/3] Comparing SHA-256 content fingerprints of every column of all 14 tables ...
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -B %SOURCE% < "%~dp0verify_restore_fingerprints.sql" > "%FPS%"
if errorlevel 1 goto :restorefail
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" -B %SCRATCH% < "%~dp0verify_restore_fingerprints.sql" > "%FPD%"
if errorlevel 1 goto :restorefail
findstr /C:"INCOMPLETE" "%FPS%" "%FPD%" >nul
if not errorlevel 1 goto :fpincomplete
set "ROWSMISSING="
for %%T in (admin_tokens admins assessment_attempts assessment_results assessments attempt_questions career_roles learning_resources questions skills student_answers student_careers student_tokens students) do call :needrow %%T
if defined ROWSMISSING goto :fpbad
fc "%FPS%" "%FPD%" >nul
if errorlevel 1 goto :fpmismatch
echo       fingerprints identical for all 14 tables.

call :readsha "%BACKUP_FULL%"
if errorlevel 1 goto :hashfail
set "BSHA2=%SHA_OUT%"
if /I "%BSHA2%"=="%BSHA%" goto :shasame
goto :backupchanged
:shasame

if not exist "%BKDIR%" mkdir "%BKDIR%"
copy /y "%FPS%" "%MARKFP%" >nul
if errorlevel 1 goto :markerfail
> "%MARKSRC%" echo %SOURCE%
if errorlevel 1 goto :markerfail
> "%MARKSHA%" echo %BSHA%
if errorlevel 1 goto :markerfail
> "%MARKER%.tmp" echo "%BACKUP_FULL%"
if errorlevel 1 goto :markerfail
move /y "%MARKER%.tmp" "%MARKER%" >nul
if errorlevel 1 goto :markerfail
if not exist "%MARKER%" goto :markerfail
echo.
echo RESULT: ALL 14 TABLES EXIST, ALL ROW COUNTS MATCH AND ALL CONTENT FINGERPRINTS ARE IDENTICAL.
echo The fingerprints are an integrity comparison computed by SQL on your server, not an independent proof.
echo Verified-backup marker written to "%BKDIR%"
echo Scratch database %SCRATCH% was left in place for rehearsing the migrations; drop it yourself when finished.
del "%TMPF%" "%SQLTMP%" "%FPS%" "%FPD%" "%HASHF%" >nul 2>&1
endlocal
exit /b 0

:nomarkers
del /f /q "%MARKER%" "%MARKSHA%" "%MARKSRC%" "%MARKFP%" "%MARKER%.tmp" >nul 2>&1
exit /b 0

:readsha
REM Sets SHA_OUT to the SHA-256 of the file in the first argument. Accepts upper- or lower-case hexadecimal
REM output of certutil and REQUIRES exactly 64 hexadecimal characters; anything else returns errorlevel 1.
set "SHA_OUT="
certutil -hashfile "%~1" SHA256 > "%TMPF%"
if errorlevel 1 exit /b 1
findstr /R /X "[0-9a-fA-F][0-9a-fA-F]*" "%TMPF%" > "%HASHF%"
if errorlevel 1 exit /b 1
set /p SHA_OUT=<"%HASHF%"
set SHA_OUT | findstr /R /X /C:"SHA_OUT=................................................................" >nul
if errorlevel 1 exit /b 1
exit /b 0

:needrow
findstr /B /L /C:"%1" "%FPS%" >nul
if errorlevel 1 set "ROWSMISSING=1"
findstr /B /L /C:"%1" "%FPD%" >nul
if errorlevel 1 set "ROWSMISSING=1"
exit /b 0

:cannotreset
echo ERROR: could not delete the previous verified-backup marker in "%BKDIR%". Close anything using it and retry.
exit /b 6
:usage
call :nomarkers
echo Usage: verify_backup.bat ^<backup.sql^> [scratch_db] [source_db]
exit /b 1
:nobackup
call :nomarkers
echo ERROR: backup file not found: "%BACKUP%"
exit /b 1
:nocnf
call :nomarkers
echo ERROR: create tools\my_migration.cnf first ^(copy my_migration.cnf.sample^)
exit /b 1
:badname
call :nomarkers
echo ERROR: database names may contain only letters, digits and underscore.
exit /b 1
:samename
call :nomarkers
echo ERROR: refusing scratch database name "%SCRATCH%" ^(must differ from the source, smart_career_db and system databases^).
exit /b 1
:unsafebackup
call :nomarkers
echo ERROR: the backup contains USE or CREATE DATABASE lines, so restoring it could write into another database.
echo Create the backup with backup_db.bat ^(single database, no USE line^) or remove those lines.
exit /b 1
:hashfail
call :nomarkers
echo ERROR: could not compute a valid SHA-256 ^(exactly 64 hexadecimal characters^) of the backup with certutil ^(Windows 10 or later is required^).
exit /b 1
:noconnect
call :nomarkers
echo ERROR: cannot connect to MariaDB. Is XAMPP MySQL running and my_migration.cnf correct?
exit /b 1
:nosource
call :nomarkers
echo ERROR: source database %SOURCE% was not found.
exit /b 1
:scratchexists
call :nomarkers
echo STOPPED: database %SCRATCH% ALREADY EXISTS. Nothing was changed and the verified-backup marker was removed.
echo This script never drops or overwrites a database. Choose another scratch name:
echo     verify_backup.bat "%BACKUP%" smart_career_db_restore_test2
echo or, if you are certain it is disposable, drop it yourself and run this script again.
exit /b 2
:restorefail
call :nomarkers
echo ERROR: restore or verification query failed ^(see the MariaDB message above^). The source database was not modified.
exit /b 1
:missingtables
call :nomarkers
echo ERROR: these original tables are MISSING in %SCRATCH%:
type "%TMPF%"
exit /b 3
:mismatch
call :nomarkers
echo.
echo RESULT: ROW-COUNT MISMATCH ^(see MISMATCH rows above^). Do NOT migrate. Make sure no application wrote to
echo %SOURCE% after the backup, take a new backup, and verify again.
exit /b 4
:fpincomplete
call :nomarkers
echo.
echo RESULT: a fingerprint is INCOMPLETE ^(GROUP_CONCAT was truncated^). Content could not be compared. Do NOT migrate.
exit /b 5
:fpbad
call :nomarkers
echo.
echo RESULT: a fingerprint output is missing a table row. Do NOT migrate.
type "%FPS%"
type "%FPD%"
exit /b 5
:fpmismatch
call :nomarkers
echo.
echo RESULT: CONTENT FINGERPRINT MISMATCH between %SOURCE% and %SCRATCH%. Do NOT migrate.
echo --- source fingerprints ---
type "%FPS%"
echo --- restored fingerprints ---
type "%FPD%"
exit /b 5
:backupchanged
call :nomarkers
echo ERROR: the backup file changed while it was being verified. No marker was written. Verify again.
exit /b 1
:markerfail
call :nomarkers
echo ERROR: could not write the verified-backup marker. No marker is left in place. Check that "%BKDIR%" is writable.
exit /b 6
