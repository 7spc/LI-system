@echo off
cd /d "%~dp0"
docker compose run --build --rm --no-deps app --check-intake
set "result=%ERRORLEVEL%"
if "%result%"=="0" (echo Verification finished.) else (echo Verification failed. Check the last error above.)
pause
exit /b %result%
