@echo off
setlocal
cd /d "%~dp0"
set "LI_INBOX_URL="
for /f "delims=" %%L in ('docker compose exec -T app python3 /app/local-dev/run.py inbox 2^>nul') do set "LI_INBOX_URL=%%L"
if not defined LI_INBOX_URL (
  echo Start with START.cmd and wait for LOCAL READY.
  pause
  exit /b 1
)
start "" "%LI_INBOX_URL%"
