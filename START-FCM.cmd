@echo off
cd /d "%~dp0"
if not exist "%LI_FCM_KEY%" (echo Set LI_FCM_KEY to the private JSON path outside the repository. & pause & exit /b 1)
docker compose -f compose.yaml -f compose.fcm.yaml up --build -d && docker compose logs -f app
