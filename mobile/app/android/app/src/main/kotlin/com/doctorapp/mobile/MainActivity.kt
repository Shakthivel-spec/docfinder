package com.doctorapp.mobile

import io.flutter.embedding.android.FlutterFragmentActivity

// FlutterFragmentActivity (not FlutterActivity): the PhonePe checkout SDK opens its pay page as a fragment over the app,
// which is what keeps payment inside the app instead of an external browser.
class MainActivity : FlutterFragmentActivity()
