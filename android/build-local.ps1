$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
if (!$env:ANDROID_HOME) { $env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk" }
if (!$env:JAVA_HOME -and (Test-Path "$env:ProgramFiles\Android\Android Studio\jbr")) {
    $env:JAVA_HOME = "$env:ProgramFiles\Android\Android Studio\jbr"
}
if (!(Test-Path "$env:ANDROID_HOME\platforms\android-35\android.jar")) { throw "Install Android SDK Platform 35 in Android Studio." }
$tools = "$env:LOCALAPPDATA\LI-Care\tools"
$gradle = "$tools\gradle-8.11.1\bin\gradle.bat"
if (!(Test-Path $gradle)) {
    New-Item -ItemType Directory -Force -Path $tools | Out-Null
    $url = 'https://services.gradle.org/distributions/gradle-8.11.1-bin.zip'
    $zip = "$tools\gradle.zip"
    Invoke-WebRequest -UseBasicParsing -Uri $url -OutFile $zip
    $checksum = (Invoke-RestMethod -Uri "$url.sha256").Trim()
    if ((Get-FileHash -Algorithm SHA256 $zip).Hash -ne $checksum) { throw 'Gradle checksum mismatch' }
    Expand-Archive $zip $tools -Force
}
& $gradle --no-daemon :app:assembleDebug
if ($LASTEXITCODE -ne 0) { throw 'Build failed' }
Copy-Item 'app\build\outputs\apk\debug\app-debug.apk' 'LI-Care-v27-debug.apk' -Force
Write-Host "Created $PSScriptRoot\LI-Care-v27-debug.apk"
