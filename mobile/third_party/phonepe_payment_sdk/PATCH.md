# Local copy of `phonepe_payment_sdk` 3.0.2 (MIT, see LICENSE)

Vendored because the published package does not build with this project's Android Gradle Plugin (9.x): its
`android/build.gradle` calls `getDefaultProguardFile('proguard-android.txt')`, which AGP now rejects
("... is no longer supported since it includes -dontoptimize").

The ONLY change is in `android/build.gradle` (release build type):

    - proguardFiles getDefaultProguardFile('proguard-android.txt'), 'proguard-rules.pro'
    + proguardFiles getDefaultProguardFile('proguard-android-optimize.txt'), 'proguard-rules.pro'

Everything else is byte-for-byte the upstream package. Remove this folder and the `path:` dependency in
`app/pubspec.yaml` once upstream ships the fix (check pub.dev for a version newer than 3.0.2).
