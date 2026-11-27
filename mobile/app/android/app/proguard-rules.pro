# Agora RTC engine uses JNI and reflection; stripping or renaming it breaks calls at runtime.
-keep class io.agora.**{*;}
-dontwarn io.agora.**

# Firebase Messaging (optional push) and Play Core references that R8 cannot always see.
-dontwarn com.google.android.play.core.**
