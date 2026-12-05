# Engal Doctor mobile (Flutter)

One Flutter app for **admins, patients and doctors**. The first screen is "Choose Your Login" (Admin / Patient /
Doctor). The picked role is sent with the sign-in as a hint only: the server refuses a mismatch with the usual
"credentials do not match" message, and the app navigates by the role the server returns. Doctors and admins cannot
register in the app: an administrator creates the account (doctors activate it from the emailed invitation). The
admin area is a read-only view (dashboard and appointment list); full administration stays in the Laravel web console.

```
mobile/
  packages/doctor_core/   Pure Dart: models, API client, repositories, session, route guard, validators.
                          Analysed and tested with the Dart SDK alone (no Flutter needed).
  app/                    Flutter UI (Riverpod + go_router) built on doctor_core, with the android/ project.
  AUDIT.md                Feature checklist: Implemented / Partially implemented / Missing.
```

## Verification status (read this first)

| Check | Result |
|---|---|
| `dart analyze` (doctor_core) | clean |
| `dart test` (doctor_core): models, HTTP client incl. timeouts, session, routing/onboarding guard, validators, reset-link parser, video status/audit fields and the platform header | 77 pass; 7 live tests skip unless `LIVE_BASE_URL` is set (they passed against the real backend earlier) |
| `flutter analyze` (app) | clean |
| `flutter test` (app): splash routing, onboarding persistence, login validation, role navigation, loading/empty/error states, booking review (duplicate taps, timeout retry with the same idempotency key, slot conflict), config, **video room lobby** (waiting-room presence, join window, not-configured, retry) | 82 pass (role picker and per-role login forms, admin dashboard/appointments/menu, palette contrast; earlier suites updated for the picker). `doctor_core`: 88 pass, 6 live-API tests skipped |
| `flutter build apk --debug` | built 2026-11-03 after the retheme, role picker and admin area (same Gradle warnings as before); earlier: built after the video, theme and wakelock changes (365 MB: all ABIs plus Agora native libraries). Gradle warns that `wakelock_plus` and `package_info_plus` still use the Kotlin Gradle plugin, which a future Flutter will reject: upgrade them when updates ship |
| `flutter build apk --release --split-per-abi` | built **before** the video/theme changes (arm64-v8a 94 MB, armeabi-v7a 75 MB, x86_64 76 MB); **not rebuilt since**. R8 shrinking succeeded then. Manifest checked: not debuggable, cleartext traffic off, backups off |
| **iOS** | **NOT built.** The `ios/` project, `Info.plist` usage strings, the `audio` background mode and a `Podfile` with the `permission_handler` macros are in place, but this was developed on Windows: run `flutter build ios` on macOS with Xcode and check the camera/microphone prompts. |
| **Running on an emulator or a real device** | **NOT done.** The build machine has no hardware virtualization (so no emulator) and no device. No screen has been seen running; the widget tests drive the real widgets and router with faked repositories. |
| **A real video call** | **NOT done.** Needs Agora credentials on the server and two devices. |
| Push (FCM) | **NOT done.** Off by default; needs a Firebase project. |
| Release signing | The release APKs above are signed with the **debug key** because no `key.properties` exists. They are for local testing only, never for distribution. |

## Toolchain (what the build was verified with)

Flutter 3.47.8 (Dart 3.13.7), JDK 17, Android SDK platform 36 / build-tools 36.0.0, Gradle 9.3.1, AGP 9.1.0,
Kotlin 2.4.0. Application id `com.engaldoctor.app` (Kotlin namespace stays `com.doctorapp.mobile`), app name **Engal Doctor**.

```
cd mobile/app
flutter pub get
flutter analyze
flutter test
```

## Pointing the app at the backend

The URL is a build-time define; nothing secret lives in the app.

```
# Debug default is http://127.0.0.1:8000 (php artisan serve). Inside an emulator/phone 127.0.0.1 is the DEVICE,
# so forward the port once per device/emulator session, then run:
adb reverse tcp:8000 tcp:8000      # adb is in <Android SDK>/platform-tools
flutter run

# Or without adb reverse, on the EMULATOR (10.0.2.2 is its alias for your PC):
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000

# Real phone on the same Wi-Fi: make Laravel listen on the LAN and use your PC's IP:
#   (from web/)  serve-lan.bat        # or: php artisan serve --host=0.0.0.0 --port=8000
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000

# Release: there is NO default, and it must be https. Without it the app shows "App not configured".
flutter build apk --release --split-per-abi --dart-define=API_BASE_URL=https://api.example.com
```

`API_BASE_URL` may be the site root or end in `/api/v1`. Plain-http is only possible in debug/profile builds:
`android/app/src/debug` and `profile` manifests enable cleartext traffic; the main (release) manifest forbids it.
Certificate validation is never relaxed.

## Release signing

Create `mobile/app/android/key.properties` (git-ignored, never commit it or the keystore):

```
storeFile=C:/secure/doctorapp-upload.jks
storePassword=...
keyAlias=upload
keyPassword=...
```

With that file present `flutter build apk|appbundle --release` signs with your key. Without it Gradle warns
and falls back to the debug key.

## Permissions

Declared in the manifest, but **requested at runtime only when the user joins a video consultation** (camera and
microphone via `permission_handler`). Phones without a camera can still install the app and join with audio.
If only the camera is denied the user joins with audio only; if the microphone is denied the room says it is
required and to allow it in the device settings (there is no "open settings" button yet).

## App flow

Splash (restores the session, validates the token with the server, no wrong-dashboard flash) → first launch:
**Onboarding** (3 slides, Skip/Next/Get started, remembered on the device, replayable from Settings) →
**Choose Your Login** → role form (only patients can register; doctors and admins are told an administrator creates the account) → admin, patient or doctor
home. Signing out returns to Choose Your Login, never to onboarding. An expired or revoked session clears the stored
credentials and returns to Choose Your Login with an explanation. Offline at start-up keeps the credentials and offers Retry.

Forgot password: the app requests the email; the reset completes either in the browser (the emailed link) or
inside the app ("I have the link from the email", paste the link, choose a password). In-app deep links are not set up.

## Sign in with the development accounts

After `php artisan migrate:fresh --seed` on the backend (run in `web/`) (password from `DEV_SEED_PASSWORD`): `priya@doctorapp.test`
(patient), `asha@doctorapp.test` (doctor). Administrators do not sign in through the app: "Choose Your Login" offers Patient and Doctor only, and `/sign-in/admin` is not a route. Admin sign-in and the full console are on the web. (The API's admin endpoints, `GET /api/v1/admin/dashboard` and `/admin/appointments`, and the read-only admin screens from the earlier build are untouched but have no way in from the login screen.)

## Video consultations

The app asks the backend for a short-lived Agora token (`POST /api/v1/appointments/{id}/join-token`, only inside
the join window), joins, and only then calls `session-start` (the server refuses it without a prior token).
Until `AGORA_APP_ID` and `AGORA_APP_CERTIFICATE` are set on the server, the room shows **"Video is not set up yet"**
and never fakes a connection. Connection loss shows a reconnecting state; token renewal is wired to the SDK callback.

The room has a **lobby** (camera check with a live preview, mute / camera-off before joining, and whether the other
person is already in the room), a **waiting room** while you are alone, and a live call with picture-in-picture, mute,
camera, **switch camera**, **speaker** toggle, a network-quality indicator, "muted" / "camera off" indicators for the
other person, a reconnecting banner and the call duration. A doctor is asked to confirm leaving (it ends the call for
both); a summary follows. The screen stays awake during the call.

**Backgrounding:** when the app goes to the background video stops and the camera is released, the connection is kept,
and the room re-checks the server on return. There is **no Android foreground service**, so Android may still cut the
audio after a while; people are told to keep the app open. On iOS the `audio` background mode is declared.

The room is covered by widget tests for the lobby only (scripted repository, no Agora engine). The call itself, camera
and microphone permission prompts, camera switching, network drops and lifecycle behaviour have **not** been run on a
device. Architecture and the full test report: [`web/docs/VIDEO.md`](../web/docs/VIDEO.md).

## Look and feel

`lib/core/theme.dart` holds the design tokens and the component themes (buttons, fields, navigation bar, chips, dialogs,
snack bars), so screens should not hard-code hex values. **Poppins** everywhere (SIL OFL, `assets/fonts/POPPINS-OFL.txt`),
white cards with hairline borders and soft shadows, glass bottom bar, pill-shaped selected states.

### Role themes and animated backgrounds (2026-11-07)

The theme follows the role the **server** issued (`DoctorApp` watches `currentUserProvider`), so a doctor can never see
patient artwork or the reverse. `lib/core/role_theme.dart` defines `RolePalette` (a `ThemeExtension`, read with
`context.palette`) with three palettes:

| Role | Colours | Background art (`lib/core/role_backdrop.dart`) |
|---|---|---|
| Doctor | deep blue `#2563EB`, medical teal `#14B8A6`, light blue `#EFF6FF` | blue to teal gradient, floating stethoscope, medical crosses, pill / vials / vitals icons, rising particles, ECG trace with a sweeping pulse |
| Patient | purple `#8B5CF6` (fills use `#7C3AED`, white text on `#8B5CF6` is only 4.2:1), soft pink `#F472B6`, lavender `#F5F3FF` | lavender to pink gradient that slowly shifts, floating hearts / leaf / drop / shield / hands icons, a softly beating heart, bokeh particles, a gentle heartbeat line |
| Neutral (signed out, role picker, onboarding) | the original teal | none |

The art is **one custom painter per screen**, repainted at ~30 fps from one ticker, on its own repaint layer. The ticker
belongs to the route, so covered pages and inactive tabs stop animating by themselves; with the system "remove
animations" setting nothing moves (one still frame). Role themes make `Scaffold`s transparent and put the art under each
page through `RolePageTransitions` (which also gives the fade-and-rise page transition). `RoleWelcomeCard` and
`RoleIllustration` are the welcome banners / badges (stethoscope + ECG for doctors, heart + sparkles for patients).
The sign-in form for a role already wears that role's look. Also animated: `SectionCard` / `MenuGroup` entrances,
`EmptyState` (float + glow), pill navigation, press feedback on cards, the Take Notes button. **Not supported:** dark
mode (many surfaces are explicitly white), and Lottie / Reanimated (not needed: the app is Flutter).

Reusable pieces are in `lib/core/widgets.dart` (`ClayCard`, `ClayIconTile`, `GlassPanel` / `GlassBottomBar`,
`FloatingBadge`, `FadeSlideIn`, `PillNavBar`, `EmptyState`, ...). Text-on-fill contrast is pinned in `theme_test.dart`
and `role_theme_test.dart`.

Navigation is menu-driven. Patients get **Home | Appointments | Doctors | Reports | Profile**; doctors get **Today |
Schedule | Availability | Reports | Menu**. The Menu / Profile tab carries the unread-notifications count; notifications
and profile open full-screen from there. Doctors and admins never self-register.

## Consultation notes and Reports

* **Take Notes** (doctors, in the video room): a pill above the call controls opens `NoteEditorSheet`, a *bottom sheet*,
  so the call (audio, video, timer) keeps running underneath. It is also on the post-call summary and on the doctor's
  appointment screen. Section cards: details (date, patient, doctor, consultation id, filled in automatically), chief
  complaints*, symptoms, diagnosis*, clinical observations, treatment plan, medicines (add / remove), follow-up (date +
  instructions), additional notes. **Save draft** (private) / **Save notes** (final, visible to the patient) / Cancel.
* **Saving:** required fields are validated on the phone and again by the server (field errors are shown under the
  field). One save at a time, so a double tap cannot send two requests, and the server has a unique key per appointment
  as a backstop (`409 note_exists` makes the app update the existing note instead). Notes are stored **only on the
  server**; the phone keeps an *encrypted safety copy* (keystore via `flutter_secure_storage`) while typing, restores it
  after a dropped connection or restart, and wipes it after a successful save, on "Discard" and on sign-out.
* **Reports tab** (both roles; the server scopes it): timeline grouped by date, filters All time / Today / This week /
  This month / custom range, search (doctors search patients, patients search doctors; diagnosis and id work too),
  newest / oldest first, paging, pull to refresh, empty / error / no-match states, View, Edit (doctor, own notes), PDF.
* **Report detail**: header band, doctor and patient cards, each clinical section, medicines, follow-up, footer.
* **PDF**: rendered by the server from the saved note (dompdf), downloaded with the user's token to a private cache
  folder under `Consultation_Report_<PatientName>_<yyyy-mm-dd>.pdf` and handed to the system share sheet
  (Save to Files / Drive, Print, Share). There is one action, not separate "download" and "print" buttons, because
  Android and iOS offer both from the share sheet. Non-Latin scripts (Tamil, Hindi) print as empty boxes (see the root README).

## Push notifications (optional)

Off by default. To enable: create a Firebase project, add the Android app (package `com.engaldoctor.app`), place
`google-services.json` in `android/app/` and apply the `com.google.gms.google-services` Gradle plugin, set the backend
`FCM_*` variables, and build with `--dart-define=PUSH_ENABLED=true`. Signing out also removes this device's token
from the server. Push text is generic (no names or health details).

## Core tests against a live backend

```
cd mobile/packages/doctor_core
dart test                       # offline tests; live tests skip themselves
# PowerShell, after `php artisan migrate:fresh --seed` (in web/) and a running server:
$env:LIVE_BASE_URL='http://127.0.0.1:8000'; $env:LIVE_PASSWORD='<seed password>'; dart test -t live
```

Sign-in is rate-limited to 10 per minute per IP; on HTTP 429 wait a minute or `php artisan cache:clear`.

The consultation-notes workflow has its own live test (`test/live/live_notes_test.dart`). It needs three appointments in the
seeded database (a confirmed video appointment between `asha` and `priya` inside its join window, a completed one, and
one for `arjun`) and their ids in `LIVE_APPT_LIVE`, `LIVE_APPT_PAST`, `LIVE_APPT_OTHER`; set `LIVE_PDF_OUT` to a folder to keep the
downloaded PDF. It signs in as both doctors and both patients and checks authorisation, duplicates, filters and the PDF.

## Architecture notes

* **Authoritative backend.** No booking rules in the app: availability, fees, deadlines and status transitions come
  from the API; the UI renders them and shows the server's reasons.
* **Role-aware navigation, not role-based security.** `guardLocation` (doctor_core, unit-tested) keeps people off
  screens that are not theirs; every endpoint re-authorises on the server.
* **Safe retries.** Booking sends an `Idempotency-Key` reused for retries of one attempt (timeouts, double taps), so a
  dropped connection cannot double-book; a validation or conflict failure gets a fresh key.
* **Loading states.** Skeletons shaped like the real content for first loads, a thin progress bar for background
  refresh, compact inline errors for partial failures, distinct offline / timeout / session-expired messages.
  Raw exceptions are never shown.
* **Token handling.** Bearer token in the platform keystore (`flutter_secure_storage`); onboarding flag in
  `shared_preferences`. A 401 on any authenticated call signs the user out.

## Play Store screenshots

`flutter test tool/store_screenshots_test.dart` renders the real app screens (own widgets, bundled fonts) with **sample data** into
`build/store_screenshots/*.png` at 1080x1920. They are renders from the test renderer, not captures from a phone. The test font set has
no emoji, so the greeting's emoji on the patient home shows as a missing-glyph box: paint over it (the box is at about x 516-556,
y 42-88) before using the picture.
