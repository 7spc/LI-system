@echo off
cd /d "%~dp0"
docker info --format "{{.ServerVersion}}" >nul 2>&1 || (echo Start Docker Desktop first. & pause & exit /b 1)
docker compose down
pause
