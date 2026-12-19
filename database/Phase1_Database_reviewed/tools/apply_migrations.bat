@echo off
REM =====================================================================================
REM apply_migrations.bat  -  applies migrations 000-007 to an EXPLICITLY NAMED database.
REM
REM Usage:  apply_migrations.bat TARGET_DB [start_from] [resume_partial]
REM   target_db       REQUIRED, no default. Rehearse first on the restored copy:
REM                       apply_migrations.bat smart_career_db_restore_test      (or apply_to_restore_test.bat)
REM   start_from      optional 3-digit safety assertion. The script ALWAYS starts at the first migration that is
REM                   not recorded in the ledger (schema_migrations). A start_from LOWER than that is harmless
REM                   (those migrations are skipped); a start_from HIGHER would skip a required migration and is REFUSED.
REM   resume_partial  optional 3-digit number. Needed ONLY when the next migration left objects behind
REM                   (see "safe recovery" below); must equal the next unrecorded migration.
REM
REM What it does, in this order, and stops at the first problem:
REM   1. validates names, connects, requires that the target database already exists (never creates or drops one)
REM   2. READS THE LEDGER. Refuses an unknown version or a gap (e.g. 003 recorded but 002 not)
REM   3. skips every migration already recorded; refuses a start_from that would skip an unrecorded one
REM   4. PRE-MIGRATION GATE: runs validation\preflight_gate_pre.sql / _post.sql, which checks the RECORDED
REM      preflight results (all 16 checks passed, baseline complete) and that every original table still equals
REM      the baseline fingerprint, attempt statuses included. Not merely "a table exists".
REM   5. STATE PROBES: the next migration must find the database in the clean state it expects (NONE). A
REM      PARTIAL or COMPLETE-but-unrecorded state (an earlier run failed half-way) is NOT re-run blindly.
REM      Later migrations must also be clean.
REM   6. LIVE DATABASE ONLY (smart_career_db): needs a verified-backup marker that is still valid (the backup file
REM      still exists with the same SHA-256, the marker is for this database and, on a fresh start, the live data is
REM      byte-for-byte the data that was verified) AND the typed phrase APPLY TO LIVE smart_career_db.
REM   7. applies each migration; after EACH one the ledger is re-read and must contain exactly the migrations
REM      applied so far; any failure stops immediately. At the end the ledger must equal 000..007 exactly.
REM
REM SAFE RECOVERY after a failed migration (never just re-run):
REM   - run this script again: it prints the state of the failed migration, e.g. 003:PARTIAL
REM   - preferred: discard that database copy and rehearse again from a fresh verify_backup.bat run; for the live
REM     database restore the verified backup yourself (this tooling never drops or restores the live database)
REM   - only if you decide to continue: apply_migrations.bat ^<db^> ^<NNN^> ^<NNN^> and type the confirmation phrase.
REM Run with the Android app / web server not writing to the database.
REM Batch style: one command per line, no parenthesised blocks, no command chaining, an explicit "if errorlevel 1 goto"
REM after every external command ^(checked by tools\static_check.py, simulated by tools\batch_tests.py - neither is
REM a Windows run^).  NOTE: this script has NOT been executed on Windows.
REM Exit codes: 0 ok, 1 refused or failed (nothing further was attempted)
REM =====================================================================================
setlocal EnableExtensions
set "LIVE_DB=smart_career_db"
set "MYSQLBIN=E:\xampp\mysql\bin"
set "CNF=%~dp0my_migration.cnf"
set "MIG=%~dp0..\migrations"
set "VAL=%~dp0..\validation"
set "BKDIR=%~dp0..\backups"
set "MARKER=%BKDIR%\last_verified_backup.txt"
set "MARKSHA=%BKDIR%\last_verified_backup.sha256"
set "MARKSRC=%BKDIR%\last_verified_source_db.txt"
set "MARKFP=%BKDIR%\last_verified_fingerprints.txt"
set "DB=%~1"
set "FROM=%~2"
set "RESUME=%~3"
set "WORK=%TEMP%\sc_am_%RANDOM%%RANDOM%"
set "TMPF=%WORK%_out.txt"
set "LEDGER=%WORK%_ledger_raw.txt"
set "LEDGERN=%WORK%_ledger.txt"
set "LEDGERNOW=%WORK%_ledger_now.txt"
set "EXPECTED=%WORK%_expected.txt"
set "FULLSET=%WORK%_full.txt"
set "PROBE=%WORK%_probe.txt"
set "GATEOUT=%WORK%_gate.txt"
set "FPNOW=%WORK%_fp_live.txt"
set "HASHF=%WORK%_hash.txt"

if "%DB%"=="" goto :usage
if not exist "%CNF%" goto :nocnf
set DB | findstr /R /X /C:"DB=[A-Za-z0-9_][A-Za-z0-9_]*" >nul
if errorlevel 1 goto :badname
for %%D in (mysql information_schema performance_schema sys phpmyadmin test) do if /I "%DB%"=="%%D" goto :badname
if "%FROM%"=="" goto :fromdone
set FROM | findstr /R /X /C:"FROM=[0-9][0-9][0-9]" >nul
if errorlevel 1 goto :badfrom
:fromdone
if "%RESUME%"=="" goto :resumedone
set RESUME | findstr /R /X /C:"RESUME=[0-9][0-9][0-9]" >nul
if errorlevel 1 goto :badresume
:resumedone

"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='%DB%'" > "%TMPF%" 2>nul
if errorlevel 1 goto :noconnect
set "N="
set /p N=<"%TMPF%"
if not "%N%"=="1" goto :nodb

REM ---- 2. read the ledger -------------------------------------------------------------
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='%DB%' AND TABLE_NAME='schema_migrations'" > "%TMPF%" 2>nul
if errorlevel 1 goto :noconnect
set "N="
set /p N=<"%TMPF%"
type nul > "%LEDGER%"
if not "%N%"=="1" goto :ledgerread
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% -e "SELECT version FROM schema_migrations ORDER BY version" > "%LEDGER%"
if errorlevel 1 goto :ledgerfail
:ledgerread
findstr /R "." "%LEDGER%" > "%LEDGERN%"
findstr /V /X /C:"000" /C:"001" /C:"002" /C:"003" /C:"004" /C:"005" /C:"006" /C:"007" "%LEDGERN%" > "%TMPF%"
for %%A in ("%TMPF%") do set "SZ=%%~zA"
if not "%SZ%"=="0" goto :ledgerunknown

call :flag 000
call :flag 001
call :flag 002
call :flag 003
call :flag 004
call :flag 005
call :flag 006
call :flag 007
set "NEXT=008"
if "%R007%"=="0" set "NEXT=007"
if "%R006%"=="0" set "NEXT=006"
if "%R005%"=="0" set "NEXT=005"
if "%R004%"=="0" set "NEXT=004"
if "%R003%"=="0" set "NEXT=003"
if "%R002%"=="0" set "NEXT=002"
if "%R001%"=="0" set "NEXT=001"
if "%R000%"=="0" set "NEXT=000"
if "%R001%"=="1" if "%NEXT%" LSS "001" goto :ledgergap
if "%R002%"=="1" if "%NEXT%" LSS "002" goto :ledgergap
if "%R003%"=="1" if "%NEXT%" LSS "003" goto :ledgergap
if "%R004%"=="1" if "%NEXT%" LSS "004" goto :ledgergap
if "%R005%"=="1" if "%NEXT%" LSS "005" goto :ledgergap
if "%R006%"=="1" if "%NEXT%" LSS "006" goto :ledgergap
if "%R007%"=="1" if "%NEXT%" LSS "007" goto :ledgergap
if "%NEXT%"=="008" goto :alldone
echo Ledger of %DB% read: next migration to apply is %NEXT%.

REM ---- 3. start_from / resume_partial sanity --------------------------------------------
if "%FROM%"=="" goto :fromok
if "%FROM%" GTR "%NEXT%" goto :fromskips
:fromok
if "%RESUME%"=="" goto :resumeok
if not "%RESUME%"=="%NEXT%" goto :resumewrong
:resumeok

REM ---- 4. pre-migration gate (recorded status + data still equals the baseline) -----------
if "%R002%"=="1" goto :gatepost
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% < "%VAL%\preflight_gate_pre.sql" > "%GATEOUT%"
if errorlevel 1 goto :gatefail
goto :gatecheck
:gatepost
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% < "%VAL%\preflight_gate_post.sql" > "%GATEOUT%"
if errorlevel 1 goto :gatefail
:gatecheck
for %%A in ("%GATEOUT%") do set "SZ=%%~zA"
if not "%SZ%"=="0" goto :gatereasons

REM ---- 5. actual schema state ---------------------------------------------------------
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% < "%VAL%\state_probe_structure.sql" > "%PROBE%"
if errorlevel 1 goto :probefail
if not "%NEXT%"=="003" goto :probe004
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% < "%VAL%\state_probe_003.sql" >> "%PROBE%"
if errorlevel 1 goto :probefail
:probe004
if not "%NEXT%"=="004" goto :probedone
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% < "%VAL%\state_probe_004.sql" >> "%PROBE%"
if errorlevel 1 goto :probefail
:probedone
call :latercheck 000
if errorlevel 1 goto :laterstate
call :latercheck 001
if errorlevel 1 goto :laterstate
call :latercheck 002
if errorlevel 1 goto :laterstate
call :latercheck 005
if errorlevel 1 goto :laterstate
call :latercheck 006
if errorlevel 1 goto :laterstate
call :latercheck 007
if errorlevel 1 goto :laterstate
findstr /X /C:"%NEXT%:NONE" "%PROBE%" >nul
if errorlevel 1 goto :statenotnone
echo State of migration %NEXT%: clean ^(NONE^).
goto :livecheck

:statenotnone
if "%RESUME%"=="%NEXT%" goto :resumeconfirm
goto :partialstop
:resumeconfirm
echo State report:
type "%PROBE%"
set "RCONF="
set /p "RCONF=Type exactly  RESUME PARTIAL %NEXT% ON %DB%  to re-run this migration anyway: "
if not "%RCONF%"=="RESUME PARTIAL %NEXT% ON %DB%" goto :cancelled

REM ---- 6. live database safeguards -------------------------------------------------------
:livecheck
if /I "%DB%"=="%LIVE_DB%" goto :livechecks
echo Target: %DB% ^(not the live database^)
goto :plan
:livechecks
echo.
echo ================  TARGET IS THE LIVE DATABASE: %DB%  ================
if not exist "%MARKER%" goto :nomarker
if not exist "%MARKSHA%" goto :nomarker
if not exist "%MARKSRC%" goto :nomarker
if not exist "%MARKFP%" goto :nomarker
set "VB="
set /p VB=<"%MARKER%"
set "VB=%VB:"=%"
if "%VB%"=="" goto :nomarker
if not exist "%VB%" goto :backupgone
set "VSRC="
set /p VSRC=<"%MARKSRC%"
if /I "%VSRC%"=="%DB%" goto :srcok
goto :markerother
:srcok
set "VSHA="
set /p VSHA=<"%MARKSHA%"
call :readsha "%VB%"
if errorlevel 1 goto :hashfail
if /I "%SHA_OUT%"=="%VSHA%" goto :shaok
goto :backupchanged
:shaok
if not "%NEXT%"=="000" goto :liveconfirm
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -B %DB% < "%~dp0verify_restore_fingerprints.sql" > "%FPNOW%"
if errorlevel 1 goto :fpfail
fc "%FPNOW%" "%MARKFP%" >nul
if errorlevel 1 goto :livechanged
:liveconfirm
echo Verified backup on record: "%VB%"
echo The live data matches that backup ^(or the migration was already started and passed the gate^).
echo This will CHANGE the live database structure. Confirm that you rehearsed on the restored copy
echo and that post_migration_checks.sql showed PASS there.
set "CONFIRM="
set /p "CONFIRM=Type exactly  APPLY TO LIVE smart_career_db  to continue ^(anything else cancels^): "
if not "%CONFIRM%"=="APPLY TO LIVE smart_career_db" goto :cancelled

REM ---- 7. apply, verifying the ledger after every migration ----------------------------------
:plan
copy /y "%LEDGERN%" "%EXPECTED%" >nul
if errorlevel 1 goto :failed
call :step 000 000_helpers
if errorlevel 1 goto :failed
call :step 001 001_schema_core
if errorlevel 1 goto :failed
call :step 002 002_alter_existing
if errorlevel 1 goto :failed
call :step 003 003_backfill_legacy
if errorlevel 1 goto :failed
call :step 004 004_legacy_attempt_resolution
if errorlevel 1 goto :failed
call :step 005 005_constraints
if errorlevel 1 goto :failed
call :step 006 006_triggers
if errorlevel 1 goto :failed
call :step 007 007_legacy_bridge
if errorlevel 1 goto :failed
call :readledger
if errorlevel 1 goto :ledgerfail
> "%FULLSET%" echo 000
>> "%FULLSET%" echo 001
>> "%FULLSET%" echo 002
>> "%FULLSET%" echo 003
>> "%FULLSET%" echo 004
>> "%FULLSET%" echo 005
>> "%FULLSET%" echo 006
>> "%FULLSET%" echo 007
fc "%LEDGERNOW%" "%FULLSET%" >nul
if errorlevel 1 goto :finalmismatch
echo.
echo All migrations applied to %DB%. The ledger contains exactly 000-007.
echo Now run validation\post_migration_checks.sql on %DB%.
del "%TMPF%" "%LEDGER%" "%LEDGERN%" "%LEDGERNOW%" "%EXPECTED%" "%FULLSET%" "%PROBE%" "%GATEOUT%" "%FPNOW%" "%HASHF%" >nul 2>&1
endlocal
exit /b 0

:alldone
echo Nothing to do: the ledger of %DB% already contains exactly 000-007.
endlocal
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

:flag
set "R%1=0"
findstr /X /C:"%1" "%LEDGERN%" >nul
if errorlevel 1 exit /b 0
set "R%1=1"
exit /b 0

:latercheck
if not "%NEXT%" LSS "%1" exit /b 0
findstr /X /C:"%1:NONE" "%PROBE%" >nul
if errorlevel 1 exit /b 1
exit /b 0

:readledger
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --init-command="SET SESSION TRANSACTION READ ONLY" -N -B %DB% -e "SELECT version FROM schema_migrations ORDER BY version" > "%LEDGER%"
if errorlevel 1 exit /b 1
findstr /R "." "%LEDGER%" > "%LEDGERNOW%"
exit /b 0

:step
findstr /X /C:"%1" "%LEDGERN%" >nul
if errorlevel 1 goto :steprun
echo Skipping %1 ^(already recorded in the ledger^)
exit /b 0
:steprun
echo === Applying %1 to %DB% ===
"%MYSQLBIN%\mysql.exe" --defaults-extra-file="%CNF%" --show-warnings %DB% < "%MIG%\%2.sql"
if errorlevel 1 exit /b 1
call :readledger
if errorlevel 1 goto :stepledgerfail
findstr /X /C:"%1" "%LEDGERNOW%" >nul
if errorlevel 1 goto :stepnotrecorded
>> "%EXPECTED%" echo %1
fc "%LEDGERNOW%" "%EXPECTED%" >nul
if errorlevel 1 goto :stepledgerdiff
echo Applied %1 and confirmed it in the ledger.
exit /b 0
:stepledgerfail
echo ERROR: could not re-read the ledger after %1.
exit /b 1
:stepnotrecorded
echo ERROR: migration %1 finished without an error but is NOT recorded in the ledger. Stopping.
exit /b 1
:stepledgerdiff
echo ERROR: the ledger does not equal the migrations applied so far. Stopping.
type "%LEDGERNOW%"
exit /b 1

:failed
echo.
echo STOPPED: a migration failed or could not be verified. No later migration was attempted.
call :readledger
if errorlevel 1 goto :failedend
echo Ledger of %DB% now:
type "%LEDGERNOW%"
:failedend
echo Do NOT simply re-run. Run this script again to see the state of the failed migration, then follow the
echo safe-recovery steps in the header of this script and in docs\MIGRATION_GUIDE.md.
exit /b 1

:usage
echo Usage: apply_migrations.bat ^<target_db^> [start_from] [resume_partial]
echo   There is no default target. Rehearse first:  apply_migrations.bat smart_career_db_restore_test
exit /b 1
:nocnf
echo ERROR: create tools\my_migration.cnf first ^(copy my_migration.cnf.sample^)
exit /b 1
:badname
echo ERROR: invalid or refused database name.
exit /b 1
:badfrom
echo ERROR: start_from must be exactly three digits, for example 003.
exit /b 1
:badresume
echo ERROR: resume_partial must be exactly three digits, for example 003.
exit /b 1
:noconnect
echo ERROR: cannot connect to MariaDB. Is XAMPP MySQL running and my_migration.cnf correct?
exit /b 1
:nodb
echo ERROR: database %DB% does not exist. This script never creates databases.
exit /b 1
:ledgerfail
echo ERROR: could not read the migration ledger of %DB%.
exit /b 1
:ledgerunknown
echo STOPPED: the ledger of %DB% contains versions this script does not know:
type "%TMPF%"
exit /b 1
:ledgergap
echo STOPPED: the ledger of %DB% has a gap: a later migration is recorded but an earlier one is not.
type "%LEDGERN%"
exit /b 1
:fromskips
echo STOPPED: start_from %FROM% would skip required migration %NEXT%, which is not recorded in the ledger.
echo Omit start_from, or use a value not higher than %NEXT%.
exit /b 1
:resumewrong
echo STOPPED: resume_partial %RESUME% must equal the next unrecorded migration, which is %NEXT%.
exit /b 1
:gatefail
echo STOPPED: the pre-migration gate query failed. Has validation\pre_migration_checks.sql been run on %DB%?
exit /b 1
:gatereasons
echo STOPPED: the pre-migration validation does not currently hold for %DB%:
type "%GATEOUT%"
echo Re-run validation\pre_migration_checks.sql only if no migration has started; otherwise investigate.
exit /b 1
:probefail
echo ERROR: could not run the schema-state probe on %DB%.
exit /b 1
:laterstate
echo STOPPED: a LATER migration already has objects in %DB% although an earlier one is not recorded.
type "%PROBE%"
exit /b 1
:partialstop
echo.
echo STOPPED: migration %NEXT% is NOT recorded in the ledger, but %DB% is not in the clean state it expects.
echo State report ^(NNN:PARTIAL = some objects exist, NNN:COMPLETE = all exist but it was never recorded^):
type "%PROBE%"
echo This usually means an earlier run failed half-way. Do NOT simply re-run.
echo Safe recovery:
echo   1. PREFERRED: discard this database copy and rehearse again from a fresh verify_backup.bat run.
echo      For the live database restore the verified backup yourself; this tooling never drops or restores it.
echo   2. Only if you have decided to continue: apply_migrations.bat %DB% %NEXT% %NEXT%
echo      and type the confirmation phrase. The migration files are written to be re-runnable, but you must confirm.
exit /b 1
:nomarker
echo STOPPED: no valid verified-backup marker for the live database.
echo Run backup_db.bat, then verify_backup.bat ^<backup.sql^>, and make sure it ends with ALL ... IDENTICAL.
exit /b 1
:backupgone
echo STOPPED: the verified backup named in the marker no longer exists. The marker is stale. Verify a backup again.
exit /b 1
:markerother
echo STOPPED: the marker was written for database "%VSRC%", not for %DB%. Verify a backup of %DB%.
exit /b 1
:hashfail
echo ERROR: could not compute a valid SHA-256 ^(exactly 64 hexadecimal characters^) of the backup with certutil ^(Windows 10 or later is required^).
exit /b 1
:backupchanged
echo STOPPED: the backup file has changed since it was verified. The marker is stale. Verify a backup again.
exit /b 1
:fpfail
echo ERROR: could not compute the live fingerprints.
exit /b 1
:livechanged
echo STOPPED: the live database no longer matches the verified backup ^(data changed after verification^).
echo The marker is stale. Stop all writes, take a new backup and run verify_backup.bat again.
exit /b 1
:finalmismatch
echo ERROR: the final ledger is not exactly 000-007:
type "%LEDGERNOW%"
exit /b 1
:cancelled
echo Cancelled. Nothing was changed.
exit /b 1
