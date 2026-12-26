@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -File "%~dp0build-local.ps1"
if errorlevel 1 echo Build did not finish. See the error above or open the project in Android Studio.
pause
