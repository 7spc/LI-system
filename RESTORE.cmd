@echo off
setlocal
cd /d "%~dp0"
docker volume ls --filter name=li-backup- --format "{{.Name}}  {{.CreatedAt}}"
set "LI_SOURCE="
set /p "LI_SOURCE=Backup name (li-backup-...): "
powershell -NoProfile -Command "if ($env:LI_SOURCE -cnotmatch '^li-backup-[0-9]+-[0-9]+$') {exit 1}" || exit /b 1
set "LI_DEST=li-restored-%RANDOM%-%RANDOM%"
docker compose -f copy.yaml run --rm --build copy --restore || (pause & exit /b 1)
echo Restored to %LI_DEST%. Original data is untouched.
echo In cmd.exe run set LI_PILOT_VOLUME=%LI_DEST% then START.cmd in the same window.
pause
