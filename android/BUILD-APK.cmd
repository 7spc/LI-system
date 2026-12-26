@echo off
setlocal
cd /d "%~dp0"
if not defined ANDROID_HOME set "ANDROID_HOME=%LOCALAPPDATA%\Android\Sdk"
if not defined JAVA_HOME if exist "%ProgramFiles%\Android\Android Studio\jbr\bin\java.exe" set "JAVA_HOME=%ProgramFiles%\Android\Android Studio\jbr"
if not exist "%ANDROID_HOME%\platforms\android-35\android.jar" (
 echo Install Android SDK Platform 35 in Android Studio first.
 pause
 exit /b 1
)
where gradle >nul 2>&1 || (echo Use Android Studio or add Gradle 8.11.1 to PATH. & pause & exit /b 1)
call gradle --no-daemon :app:assembleDebug
if errorlevel 1 (pause & exit /b 1)
copy /y app\build\outputs\apk\debug\app-debug.apk LI-Care-v26-debug.apk
pause
