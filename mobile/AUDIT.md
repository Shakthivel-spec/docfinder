# Mobile audit checklist

Status legend: **Implemented** = code exists, is wired to the backend and has at least automated coverage or a
verified build; **Partial** = works with a stated gap; **Missing** = not built. "Not run on a device" applies to
everything below: no emulator or phone was available, so UI behaviour is verified by widget tests only.

| Area | Status | Notes |
|---|---|---|
| Android project (`android/`) | Implemented | Created with `flutter create`; app id `com.doctorapp.mobile`; debug and release APKs build. |
| Splash screen | Implemented | Branded, restores session, 12 s timeout, offline retry, config error, no wrong-dashboard flash. Tested. |
| Onboarding (3 slides) | Implemented | Persisted flag, Skip/Next/Get started, replay from Settings, not restarted by logout. Tested. |
| Choose Your Login + role forms | Implemented | Picker with Admin / Patient / Doctor cards; each form sends `role` to `/auth/login` (server refuses a mismatch with the generic message; the app still routes by the returned role). Widget-tested (`login_test.dart`); **not seen on a device**. |
| Login, patient registration, logout | Implemented | Validation, server errors, duplicate-submit guard. Registration and change-password screens predate this audit and are covered by analyze only. |
| Forgot / reset password | Partial | Request is in-app. Reset works in the browser via the emailed link, or in-app by pasting that link. No deep link / app link handling. |
| Navigation and look | Implemented | Menu-driven shells: patient Home/Doctors/Appointments/Menu, doctor Today/Schedule/Availability/Menu; grouped Menu list with unread count; Poppins + violet clay/glass design (soft 3D cards, blurred glass bottom bars, floating chips; reduced motion respected; contrast pinned in `theme_test.dart`). Covered by widget tests (`menu_test.dart`); **never seen on a device or emulator**. |
| Role-based navigation | Implemented | `guardLocation` unit-tested for all three roles (admin confined to `/admin`); doctors and admins have no registration. |
| Admin area (dashboard, appointments, menu) | Implemented, read-only | `GET /api/v1/admin/dashboard` and `/admin/appointments` (role + `manage_appointments`); counts, upcoming list, search, status filter, paging, 403 and no-permission states. Widget-tested (`admin_test.dart`), model/repository-tested in `doctor_core`. Cancel/status/payments and all CMS work stay on the web. **Not seen on a device.** |
| Session expiry / secure storage | Implemented | 401 clears credentials and shows an "expired" notice. Token in the keystore. |
| Doctor search, specialties, profile | Implemented | Backend-driven, paged, debounced search, skeletons, empty and error states. Tested (search). |
| Slots, booking review, booking | Implemented | Slots from the API; idempotent booking; timeout, conflict and double-tap handling tested; success only after the server confirms. |
| Appointments list/detail, cancel, reschedule | Implemented | Server decides eligibility and shows the reason. Covered by analyze and the shared widgets' tests, not by dedicated tests. |
| Doctor dashboard, schedule, availability, outcomes | Implemented | As above. |
| Notifications screen | Implemented | Paged, mark read, empty/error states. Tested (empty). |
| Skeleton loaders | Implemented | Shaped list/detail/dashboard skeletons; background-refresh bar; inline errors for partial failures. |
| Offline / timeout / expired-session states | Implemented | Distinct messages; no raw exceptions shown. Tested. |
| Video consultation | Partial | Real Agora SDK integration with join window, token renewal, mute/camera/leave, reconnect state, permission handling. **No real call has ever been made** (no credentials, no devices). Mic-denied has no "open settings" button. |
| Push notifications | Partial | Code present, off by default; needs Firebase files. Never sent to a device. |
| Android hardening | Implemented | Cleartext only in debug/profile; release requires https URL; backups off; permissions requested at runtime only for video. |
| Release signing | Partial | Reads `key.properties`; falls back to the debug key with a warning when absent. |
| Launcher icon / native splash | Implemented | Adaptive + legacy icons, Android 12 splash. Generated programmatically; replace with brand artwork when available. |
| Emulator / device testing | Missing | Not possible on the build machine. |
| iOS | Missing | Not generated or built (Android is the target). |
| Dark theme / localisation / tablet layouts | Missing | Light theme, English, phone layouts only. |
