# V27 · Optional Firebase transport

Local synthetic development only. No APK or live Firebase delivery verified. START.cmd and an Android build without google-services.json use USB events. The distinct FCM build requires the following setup.

1. Register iq.li.care.local in a Firebase project. Enable Cloud Messaging HTTP v1. Copy the Android configuration to android/app/google-services.json. Do not use the service account JSON here.
2. Install Android Studio and SDK Platform 35. Run android/BUILD-APK.cmd or assembleDebug from Android Studio. The Windows helper downloads Gradle 8.11.1 and compares its SHA256 to the published checksum. No signing secret included.
3. Keep the sender credential outside the source tree. Set LI_FCM_KEY to the absolute host path of the service account JSON with messaging send permission for the same project. Use START-FCM.cmd. Never commit this credential or send it in chat.
4. Pair using PAIR-ANDROID.cmd and sign in. Enable notifications under Health. Registration after authenticated refresh uses the in-memory pairing, not a supplied account ID. Only a generic refresh event goes to Firebase. No results or booking identifiers are sent. The Android app still needs local pairing for records. Pairing expires after two hours or a server restart. Explicit logout detaches the token when connected. Offline sign-out cannot revoke the server registration until expiry. Generic notices can still arrive during that interval.

Review covered the V25 booking transitions, V21 sample receipt, V23 report issue, V26 patient channel binding, optional sender and Android receiver. Existing USB alerts remain enabled and can overlap cloud delivery. No durable queue, remote login, production signing, guaranteed background delivery or real-patient clearance. Token refresh occurs on the next authenticated sync. Tests and runtime checks deferred.
