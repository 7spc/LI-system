# LI Care 0.26 · Local Android client

Native Java application, min API 26, target and compile API 35, AGP 8.9.1, Gradle 8.11.1 and JDK 17 or 21. Open this folder in Android Studio with a local Gradle distribution or run BUILD-APK.cmd with Gradle on PATH and Android SDK Platform 35 installed. No Gradle wrapper binary or signing key included. AssembleDebug is a development build only.

1. Back up Docker storage and application key. Start V26 using the main START.cmd. Use the locally gated browser to activate a synthetic laboratory, catalogue, appointments and optional public map coordinates.
2. Install the debug app on a development device. Enable USB debugging for that trusted computer. Run PAIR-ANDROID.cmd from the package root with one device connected. Enter the ten digits. A new code is available every two minutes. Accepted once per time window. Pair again after process restart, rotation that recreates the activity, timeout or logout. Remove the tunnel after use with adb reverse --remove tcp:8090 and revoke debugging access.
3. Register a synthetic patient or sign in using V25 credentials. Search by name or region. Request location only through the nearest button. Rank by straight-line distance with unpinned laboratories last. Returning to plan order clears the location. Select an appointment and tests. A confirmed visit exposes its code in a protected dialog.
4. Enable notifications from the health tab. The local channel needs the running process and USB tunnel. It is not a cloud push service. Refresh appointments manually after reconnecting. Health notes are personal, optional and not sent to staff. Clearing notes does not delete reports, accounts or older backups.

No APK was built or tests executed in the authoring environment. Use only synthetic accounts. No real clinical use.
