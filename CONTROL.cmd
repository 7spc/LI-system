@echo off
setlocal
cd /d "%~dp0"
chcp 65001 >nul
choice /c AE /m "Arabic [A] or English [E]"
if errorlevel 2 (
 docker compose exec app python3 -B /app/local-dev/control43.py --en
) else (
 docker compose exec app python3 -B /app/local-dev/control43.py
)
pause
