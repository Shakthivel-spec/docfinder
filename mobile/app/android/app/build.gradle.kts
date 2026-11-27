import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Firebase: applied ONLY when android/app/google-services.json exists (downloaded from your Firebase project; never
// committed). Without it the app builds and runs normally and push is simply unavailable.
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
}

// Release signing comes from android/key.properties, which is git-ignored and never committed:
//   storeFile=C:/path/to/upload-keystore.jks
//   storePassword=...
//   keyAlias=upload
//   keyPassword=...
val keystoreProperties = Properties()
val keystorePropertiesFile = rootProject.file("key.properties")
val hasReleaseKey = keystorePropertiesFile.exists()
if (hasReleaseKey) {
    keystorePropertiesFile.inputStream().use { keystoreProperties.load(it) }
}

android {
    namespace = "com.doctorapp.mobile"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // Required by flutter_local_notifications (foreground push display).
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        applicationId = "com.doctorapp.mobile"
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName

        // Optional: ship ONE CPU type (e.g. APK_ABI=arm64-v8a for a test APK to put on a phone). Agora's AAR carries
        // arm64, armv7 and x86_64 libraries that Flutter's --target-platform does not filter. Unset = all ABIs.
        System.getenv("APK_ABI")?.takeIf { it.isNotBlank() }?.let { abi ->
            ndk { abiFilters += listOf(abi) }
        }
    }

    packaging {
        jniLibs {
            // Same idea, enforced at packaging time (Flutter's Gradle plugin can reset abiFilters).
            System.getenv("APK_ABI")?.takeIf { it.isNotBlank() }?.let { keep ->
                listOf("arm64-v8a", "armeabi-v7a", "x86_64", "x86").filter { it != keep }.forEach { other ->
                    excludes += "lib/$other/**"
                }
            }
            // Store native libraries compressed: a much smaller download (they are unpacked at install time).
            useLegacyPackaging = true
            // Agora extensions for AI effects the app never uses (it only does plain video calls): face capture,
            // lip sync, virtual background, beauty, AI noise/echo, spatial audio, clear vision, content inspection,
            // AV1 and quality analysis. The core SDK, the video encoder/decoder and ffmpeg stay.
            excludes += listOf(
                "**/libagora_ai_echo_cancellation_extension.so",
                "**/libagora_ai_noise_suppression_extension.so",
                "**/libagora_audio_beauty_extension.so",
                "**/libagora_clear_vision_extension.so",
                "**/libagora_content_inspect_extension.so",
                "**/libagora_face_capture_extension.so",
                "**/libagora_face_detection_extension.so",
                "**/libagora_lip_sync_extension.so",
                "**/libagora_screen_capture_extension.so",
                "**/libagora_segmentation_extension.so",
                "**/libagora_spatial_audio_extension.so",
                "**/libagora_video_av1_encoder_extension.so",
                "**/libagora_video_quality_analyzer_extension.so",
            )
        }
    }

    signingConfigs {
        if (hasReleaseKey) {
            create("release") {
                storeFile = file(keystoreProperties.getProperty("storeFile"))
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            if (hasReleaseKey) {
                signingConfig = signingConfigs.getByName("release")
            } else {
                // No key.properties: sign with the DEBUG key so the release build can still be installed and
                // tested locally. Such an APK must never be distributed or uploaded to a store.
                logger.warn("WARNING: android/key.properties not found; signing the release build with the DEBUG key. NOT FOR DISTRIBUTION.")
                signingConfig = signingConfigs.getByName("debug")
            }
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}

flutter {
    source = "../.."
}
