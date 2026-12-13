@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>&1 || goto fail
powershell -NoProfile -Command "$c=New-Object System.Net.Sockets.TcpClient; try {$c.Connect('127.0.0.1',8088);exit 0} catch {exit 1} finally {$c.Dispose()}"
if not errorlevel 1 goto existing
start "ResearchSystem PHP 8088" cmd /k "php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8088 -t public"
powershell -NoProfile -Command "for($i=0;$i -lt 15;$i++){try{Invoke-RestMethod -Uri 'http://127.0.0.1:8088/api/v1/health' -TimeoutSec 2 | Out-Null;exit 0}catch{};Start-Sleep -Milliseconds 500};exit 1"
if errorlevel 1 goto fail
goto open
:existing
powershell -NoProfile -Command "try{Invoke-RestMethod -Uri 'http://127.0.0.1:8088/api/v1/health' -TimeoutSec 3 | Out-Null;exit 0}catch{exit 1}"
if errorlevel 1 goto fail
echo Port 8088 is already serving the health endpoint. Reusing existing listener.
:open
start "" "http://127.0.0.1:8088/frontend/index.html"
exit /b 0
:fail
echo Cannot confirm local service. Check PHP, MySQL, and port 8088. No process was killed.
pause
exit /b 1
