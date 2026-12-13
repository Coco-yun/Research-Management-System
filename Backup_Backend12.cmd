@echo off
setlocal
cd /d "%~dp0"
echo Stop the PHP web server and all other application writers first. Keep MySQL running.
choice /C YN /M "Confirm application writes are stopped and create a private backup"
if errorlevel 2 exit /b 1
powershell -NoProfile -File "%~dp0backend12_backup.ps1"
set "RESULT=%ERRORLEVEL%"
pause
exit /b %RESULT%
