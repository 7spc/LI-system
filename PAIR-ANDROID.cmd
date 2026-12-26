@echo off
setlocal
cd /d "%~dp0"
where adb >nul 2>&1 || set "PATH=%LOCALAPPDATA%\Android\Sdk\platform-tools;%PATH%"
adb reverse tcp:8090 tcp:8090 || (echo Connect one Android device and authorise USB debugging. & pause & exit /b 1)
docker compose exec -T app python3 /app/local-dev/run.py pair
pause
