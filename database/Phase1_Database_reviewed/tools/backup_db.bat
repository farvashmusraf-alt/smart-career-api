@echo off
REM Full logical backup of smart_career_db (XAMPP on Windows). Run BEFORE any migration.
REM Needs tools\my_migration.cnf (copy from my_migration.cnf.sample).
setlocal
set "MYSQLBIN=E:\xampp\mysql\bin"
set "DB=smart_career_db"
set "CNF=%~dp0my_migration.cnf"
if not exist "%CNF%" (echo Create tools\my_migration.cnf first & exit /b 1)
for /f "tokens=2 delims==" %%I in ('wmic os get localdatetime /value') do set "DT=%%I"
set "OUT=%~dp0..\backups\%DB%_%DT:~0,8%_%DT:~8,6%.sql"
if not exist "%~dp0..\backups" mkdir "%~dp0..\backups"
"%MYSQLBIN%\mysqldump.exe" --defaults-extra-file="%CNF%" --single-transaction --routines --triggers --events --default-character-set=utf8mb4 --result-file="%OUT%" %DB%
if errorlevel 1 (echo BACKUP FAILED & exit /b 1)
echo Backup written: %OUT%
echo Now run tools\verify_backup.bat to restore-test it into a scratch database.
endlocal
