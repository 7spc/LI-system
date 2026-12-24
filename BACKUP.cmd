@echo off
setlocal
cd /d "%~dp0"
set "LI_SOURCE=li-system-pilot-v13"
if defined LI_PILOT_VOLUME set "LI_SOURCE=%LI_PILOT_VOLUME%"
set "LI_DEST=li-backup-%RANDOM%-%RANDOM%"
docker compose stop app || exit /b 1
docker compose -f copy.yaml run --rm --build copy && echo Save this backup name: %LI_DEST%
pause
