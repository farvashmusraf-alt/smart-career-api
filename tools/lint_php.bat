@echo off
setlocal EnableExtensions EnableDelayedExpansion
set "PHP_EXE=E:\xampp\php\php.exe"
if not exist "%PHP_EXE%" (
  echo ERROR: PHP CLI not found at "%PHP_EXE%".
  echo This package is configured for E:\xampp. Update PHP_EXE if XAMPP is installed elsewhere.
  exit /b 2
)
set "ROOT=%~dp0.."
set /a TOTAL=0
set /a FAILED=0
for /r "%ROOT%" %%F in (*.php) do (
  set /a TOTAL+=1
  "%PHP_EXE%" -l "%%F" >nul 2>&1
  if errorlevel 1 (
    echo FAIL: %%F
    "%PHP_EXE%" -l "%%F"
    set /a FAILED+=1
  )
)
echo.
echo PHP files checked: !TOTAL!
echo Syntax failures: !FAILED!
if not "!FAILED!"=="0" exit /b 1
echo PHP syntax check passed.
exit /b 0
