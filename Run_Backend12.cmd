@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>&1 || goto fail
php backend12_verify.php
set "RESULT=%ERRORLEVEL%"
pause
exit /b %RESULT%
:fail
echo PHP not found on PATH.
pause
exit /b 1
