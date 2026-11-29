# Doctor Around

Doctor appointment booking and online video consultation platform.

| Part | Tech | Where |
|---|---|---|
| Backend, REST API, public landing page and admin console | Laravel 12, PHP 8.2+, MySQL 8, Blade, Tailwind 3, Alpine.js | [`web/`](web) |
| Mobile app (patients and doctors, one app) | Flutter + Dart, Riverpod, go_router | [`mobile/`](mobile/README.md) |
| Video consultations | Agora (server-issued tokens) | `web/app/Services/Video` |

```
web/      Laravel app: landing page, admin console, REST API, tests, scripts, docs (web/docs/API.md)
mobile/   Flutter app (mobile/app) and its pure-Dart core (mobile/packages/doctor_core)
```

The two are independent: work in either folder without touching the other. Run all web commands below from `web/`.

Admins and doctors are never self-registered: an admin creates a doctor, who receives a signed, expiring,
single-use link to set their own password. Patients register themselves.

## What is verified and what is not

Be clear-eyed about this before relying on it.

| Area | Status |
|---|---|
| Backend logic, API, admin console | **PHPUnit suite passes (446 tests, 2026-11-10)** on MySQL, plus an end-to-end HTTP smoke test (`web/scripts/smoke.ps1`) against a running server. |
| Web in a real browser | **36 Playwright tests pass** in Chrome across desktop (1920x1080), laptop (1366x768), tablet, and mobile viewports (sign-in, registration, 3D carousel, booking, access control, consultation room, status sync, responsive layouts, console errors). Camera and microphone are Chromium's fake devices; one group uses the real Agora SDK with placeholder credentials, one group a mocked SDK. See `web/e2e/README.md`. |
| Design System | **Violet claymorphism + glassmorphism, Poppins everywhere** (web and app): violet `#5B3FD6` on deep-indigo ink, lavender tints, soft 3D pastel cards, translucent blurred surfaces, gentle floating/fade/slide animations (all disabled for reduced-motion), short copy. Landing sections put content on the left and an animated visual on the right. Tokens: `web/tailwind.config.js` and `web/resources/css/app.css`; app: `mobile/app/lib/core/theme.dart`. Fonts are self-hosted (Poppins, SIL OFL: `POPPINS-OFL.txt`). |
| No double booking under real concurrency | **Verified:** `web/scripts/concurrency/run.ps1` races up to 24 real PHP processes against MySQL (4 scenarios x 3 rounds): exactly one winner per contested slot, no deadlocks, no errors. |
| Mobile core (`mobile/packages/doctor_core`) | **Verified:** 77 tests pass (7 more drive the real backend and were passing when last run against it). |
| Flutter UI (`mobile/app`) | **Compiled and tested, never run on a device.** `flutter analyze` is clean, 51 widget/unit tests pass, and the debug APK builds (Flutter 3.47.8). The release APKs were last built before the video and theme changes and have not been rebuilt. No emulator or phone was available (no hardware virtualization), so nobody has seen the screens running. **iOS has never been built** (the project, permissions and Podfile are in place; it needs macOS). Release APKs are debug-signed. See `mobile/README.md` and `mobile/AUDIT.md`. |
| **Consultation notes, Reports and PDF (2026-11-07)** | **Built, tested end to end and run on an Android emulator (Android 17, x86_64 release build, real Agora call, real server through ngrok).** Backend: `consultation_notes` table, policy (only the authoring doctor writes; a patient reads only their own *final* notes; admins have no access), `/doctor/.../notes`, `/notes`, date/search/sort history, PDF via **dompdf** (one new Composer dependency). PHPUnit: 10 dedicated tests (authorisation, validation, duplicates, filters, PDF); full suite 229 run, **1 known failure** (`AdminPortalTest::test_dashboard_reports_real_totals` when the dev `.env` has `AGORA_*` set, pre-existing). App: Take Notes in the video room (bottom sheet over the running call), encrypted on-device safety copy, Reports tab for both roles, report detail, PDF download/share. **189 app tests + 99 core tests pass**, `flutter analyze` clean; 11 live tests (`doctor_core/test/live/live_notes_test.dart`) drove a real server as doctor, patient, a second patient and a second doctor. The PDF was rendered and inspected (single and 4-page). **Verified on the emulator (2026-11-07):** doctor and patient sign-in, role themes, joining a real Agora call with a second participant (a Chrome Agora Web client using a real patient token; the doctor sees the patient's live video), Take Notes saved while the call was running (the call stayed connected), Reports, report detail, the PDF share sheet, and profile photo upload from the gallery. **Not verified:** a call between two physical phones, the camera (emulator has a virtual one) and the share sheet on a physical device. **Known limitation:** Tamil/Hindi (any non-Latin script) typed in notes shows on screen but prints as empty boxes in the PDF (dompdf's bundled fonts and no per-glyph fallback). |
| **Video calls** | **Pending configuration.** Lobby, waiting room, call controls and the audit trail are built on web and Flutter and tested as described in [`web/docs/VIDEO.md`](web/docs/VIDEO.md). Token generation is unit-tested for internal consistency (`AccessToken2`), and the real web SDK was exercised for camera/microphone preview and for failing gracefully on placeholder credentials, but **no real call has ever been placed over Agora** (no credentials) and the Flutter room has **never run on a device or been built for iOS**. Until `AGORA_APP_ID` and `AGORA_APP_CERTIFICATE` are set the app says "pending configuration" and issues no credentials. |
| **Push notifications (FCM)** | Server (HTTP v1, retries, dead-token cleanup, collapse tags, delivery log) and app (permission, Android channel `doctorapp_default`, foreground display, tap-to-open from background/terminated, token refresh, deep links restricted to the user's role) are built and unit-tested. **No Firebase project files exist in the repo** (`google-services.json`, service account), so **nothing has ever been delivered to a real device.** Off by default. See [`web/docs/INTEGRATIONS.md`](web/docs/INTEGRATIONS.md). |
| **Email** | Works through Laravel mail. Defaults to the `log` mailer (written to `storage/logs`); configure SMTP for delivery. |
| **Online payments (PhonePe Standard Checkout, PG v2)** | **Built and tested with faked PhonePe responses only (29 backend + 24 app tests); never run against PhonePe's sandbox (no credentials).** Server-side verification (the app's "success" is never trusted), webhook, refunds, reconciliation, payment log, slot hold and expiry, duplicate-payment prevention, admin refunds. The Flutter flow uses the official `phonepe_payment_sdk` (a one-line patched copy in `mobile/third_party/`, because 3.0.2 does not build with this project's Android Gradle Plugin). **Blocked on external credentials.** Off until `payments_enabled` is on and the `PHONEPE_*` variables are set. |
| **Hospitals, roles and data isolation** | **Built and tested (PHPUnit).** Hospitals, subscription plans (doctor limits), configurable roles (module x view/create/update/delete), per-hospital data isolation enforced by middleware and query scopes (a hospital admin gets 404 for another hospital's records; mutation-checked), super-admin-only platform screens, developer control panel. |
| **Chat** | **Built and tested.** Database-backed patient/doctor messaging (appointment-gated, read receipts, unread counts, retry-safe sends), app polling plus push nudges. Not realtime WebSocket: Laravel Reverb is the documented upgrade path. |
| **Call lifecycle and overrun** | **Built and tested** (PHPUnit + Flutter widget tests with a scripted server): hang-up ends the call for both sides, remaining-time banner, overdue (derived, never auto-cut), doctor's panel (continue / complete / move the next patient, always explicit), next-patient notices. **Not run in a real two-phone Agora call.** |
| Email verification on self-registration | **Built and tested (2026-11-10).** A 6-digit email code (10 minutes, throttled, single use); an unverified patient cannot book, in the app or as a web guest. Needs SMTP to deliver in production (the default `log` mailer only writes to `storage/logs`). |
| Two-step verification (MFA) | **Built and tested (2026-11-10).** Authenticator-app codes (RFC 6238) plus ten single-use recovery codes for web staff (admins and doctors) and for the app sign-in (`otp`); replay-proof and throttled. Optional per account; `MFA_ENFORCE_SUPER_ADMINS=true` makes it mandatory for platform super admins. Set-up uses the manual key (no QR image). Page: *account menu > Security*. |
| **Doctor web portal, guest web booking, subscription billing, monitoring** | **Built and tested (2026-11-10)**: doctors sign in at `/admin/login` and use `/doctor` (schedule, notes and PDF, availability, notifications); patients can book on the website without an account (email code, then PhonePe web checkout: **blocked on PhonePe credentials**); super admins issue and settle hospital subscription invoices; the developer panel charts errors per hour and `monitor:alerts` pushes alerts. Details: [`web/docs/DELIVERY_REPORT.md`](web/docs/DELIVERY_REPORT.md). |
| Terms / Privacy text | **Draft templates** that need legal review before launch (clearly marked in the UI). |

## Requirements

* PHP 8.2+ (developed on 8.3) with `pdo_mysql, mbstring, openssl, intl, gd, zip, fileinfo, curl`
* MySQL 8 (InnoDB: booking correctness relies on row locks and unique indexes)
* Composer 2.x
* Node 18+ and npm (Vite 5 / Tailwind 3 are pinned to work on Node 18)

## Setup

```bash
cd web
composer install
cp .env.example .env            # then edit DB_* and APP_URL
php artisan key:generate
php artisan migrate --seed      # creates tables, reference data, and (non-production) sample accounts
npm install
npm run build                   # or: npm run dev
php artisan storage:link        # doctor photos (Windows without symlink rights: use a junction, see below)
php artisan serve               # or serve through Laragon / Apache / nginx
# On Windows machines where `artisan serve` fails with proc_open errors, run web\serve.bat instead
# (PHP's built-in server on http://127.0.0.1:8000; web\serve-lan.bat also listens for a phone on your Wi-Fi).
```

Windows without symlink privileges: `New-Item -ItemType Junction -Path public\storage -Target storage\app\public`.

Create the databases first (`doctorapp`, and `doctorapp_test` for tests):

```sql
CREATE DATABASE doctorapp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE doctorapp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Scheduler and queue (production)

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
php artisan queue:work          # when QUEUE_CONNECTION=database (notifications are queued)
```

The scheduler expires unpaid reservations (every minute), sends 24h / 1h / join-window reminders (every 5
minutes), prunes logs per the retention settings (daily) and clears expired reset tokens.

## Development accounts

`php artisan db:seed` (outside production only) creates sample accounts with **one shared password**. Set
`DEV_SEED_PASSWORD` in `.env` to choose it, or a random one is generated and printed once. There are no
hard-coded credentials and the sample-account seeder never runs when `APP_ENV=production`.

| Role | Email | Sign in at |
|---|---|---|
| Super admin | `admin@doctorapp.test` | `/admin/login` |
| Doctors | `asha@`, `rohan@`, `meera@`, `karthik@doctorapp.test` | `/login` |
| Patients | `priya@`, `arjun@doctorapp.test` | `/login` |

In production run only `php artisan db:seed --class=PlatformSeeder` (permissions, notification templates, starter
specialties) and create the first admin yourself, e.g. with tinker:

```php
$u = new App\Models\User(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'a-long-unique-password']);
$u->forceFill(['role' => 'admin', 'status' => 'active', 'is_super_admin' => true, 'email_verified_at' => now()])->save();
```

(`role`, `status` and `is_super_admin` are deliberately not mass-assignable.)

## Video provider (Agora)

1. Create a project at <https://console.agora.io> using **App ID + App Certificate** authentication.
2. Set in `.env`:
   ```
   VIDEO_PROVIDER=agora
   AGORA_APP_ID=<app id>
   AGORA_APP_CERTIFICATE=<app certificate>
   ```
3. `php artisan config:clear`. Admin > Settings now shows the provider as *Configured*.
4. **Test a real two-party call** on the browsers/devices you support before launch; this has not been done.

Rooms are 128-bit random ids; tokens are issued per participant only inside the join window (default 10 minutes
before to 15 minutes after the start), expire after `VIDEO_TOKEN_TTL` seconds, and the certificate never leaves the
server. Calls are not recorded. Other providers (e.g. ZEGOCLOUD) can be added by implementing
`App\Services\Video\VideoProvider` and extending `VideoService::provider()`.

Every token, join and leave is written to an audit trail (`video_session_events`), and `php artisan video:close-stale`
(scheduled every 5 minutes) ends sessions left open after the appointment finished. Architecture, schema, deployment
and the honest test report are in [`web/docs/VIDEO.md`](web/docs/VIDEO.md).

## Push notifications (FCM)

Create a Firebase project and service account, then set `FCM_ENABLED=true`, `FCM_PROJECT_ID` and `FCM_CREDENTIALS`
(absolute path to the service-account JSON, kept outside the web root). Device tokens are registered by the mobile
app via `POST /api/v1/devices`. Push and in-app text is generic by design.

## Testing

```bash
cd web
php vendor/phpunit/phpunit/phpunit                       # all backend tests (uses MySQL `doctorapp_test`)
php vendor/phpunit/phpunit/phpunit --filter=BookingServiceTest

powershell -File scripts/concurrency/run.ps1 -Workers 24 -Rounds 3   # real parallel booking races
php artisan serve                                                    # in another terminal, after migrate --seed:
powershell -File scripts/smoke.ps1 -BaseUrl http://127.0.0.1:8000 -Password <seed password>
```

Browser tests (Playwright, real Chrome, separate `doctorapp_e2e` database): see [`web/e2e/README.md`](web/e2e/README.md).

`php artisan test` works on normal machines; on restricted Windows sandboxes call PHPUnit directly as above.
The concurrency script only ever touches `doctorapp_test` and refuses to run against any other database. The smoke
test uses up to 10 sign-ins/minute from one IP (rate limit): wait a minute between runs or `php artisan cache:clear`.

## How booking stays correct

* The doctor's (and patient's) user row is locked `FOR UPDATE` first thing in the booking transaction, then
  availability is recomputed from the database inside that lock, so concurrent bookings for one doctor serialise.
* A unique `slot_lock` column makes a duplicate start time impossible even if application checks were bypassed.
* Overlaps account for duration, per-doctor buffer, breaks, time off, minimum notice and advance window.
* Rescheduling reserves the new slot before releasing the old one, in one transaction.
* Appointment status changes go through one state machine; payment status is tracked separately.
* All times are stored in UTC; the platform timezone only defines "a day" and doctors' wall-clock hours.
* Retried requests carry an `Idempotency-Key`, so a dropped connection cannot double-book.

## Security notes

* Authorisation is enforced server-side everywhere (role middleware, per-permission admin middleware,
  `AppointmentPolicy`, relation-scoped queries). Other people's resources return `404`, so ids cannot be probed.
* Passwords are bcrypt hashed; sign-in has per-IP and per-email throttling and returns one generic error for
  unknown account / wrong password; web sessions regenerate on login and other sessions end on password change;
  deactivation takes effect immediately (tokens revoked, middleware re-checks status on every request).
* Doctors see a patient's name and booking note but never email or phone; patients never see clinical session notes.
* Audit log records admin changes and appointment overrides; secrets (`password`, tokens) are stripped.
* Security headers on every response; authenticated responses are `Cache-Control: no-store`.
* **No Content-Security-Policy** is sent, because the standard Alpine.js build needs `unsafe-eval`. Migrating to the
  Alpine CSP build would allow a strict CSP.
* Terminate TLS in front of the app, set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and set
  `TRUSTED_PROXIES` if behind a load balancer.
* A legal/privacy review for your region and service category is required before launch (health/therapy data).

## Security review

An independent read-only review found no critical or high issues. Fixed since: invitation links are now revocable (a rotated nonce, so
re-sending or changing the email kills earlier links); admin status overrides are whitelisted server-side; a no-show can't be recorded
before the start time or against a patient who joined; video tokens are capped to the appointment end + 15 min and `session-start`
requires an issued token; names are escaped in Markdown emails; admins can't grant permissions they lack; the dashboard hides patient
names from admins without appointment access; idempotency keys can't be reused for a different booking; sign-out removes the device's
push token; login does equal work for unknown accounts; list page sizes are bounded. Still open: the
password-reset email is sent synchronously only for existing accounts (a timing difference on `forgot-password`).

## Outstanding decisions and known gaps

From the scope document's "Decisions required from the client" these are **implemented as configurable defaults, not decided**:

* Payments (off), customer verification (email/password only, no OTP), notification channels (in-app + email; push optional),
  consultation notes (the doctor writes; the patient sees only notes the doctor has saved as final), platform scope (Android + iOS code, only Android is the
  expected target), single vs multiple admins (multiple, permission based; only a DB-created super admin).
* Video provider is Agora; the join window, cancellation/reschedule deadlines, durations and time zone are admin settings.

Not built (out of scope per the brief or deferred): SMS OTP verification,
file/credential uploads beyond doctor photos, recurring appointments, multi-language UI.

## Documentation

* [API reference](web/docs/API.md)
* [Video consultations: architecture, deployment, test report](web/docs/VIDEO.md)
* [Browser tests](web/e2e/README.md)
* [Mobile app](mobile/README.md)

## Who uses what

| Person | Where | How they get an account |
|---|---|---|
| Patient | Website (browse doctors, book, view/cancel appointments) and the mobile app (also video calls, rescheduling) | Signs up on the website or in the app, or an admin adds them and they set a password from an emailed link |
| Doctor | Mobile app only (there is no doctor sign-in on the website) | Created by an admin only; emailed a one-time link to set a password, then signs in on the app |
| Admin | Web console at `/admin/login`; read-only dashboard and appointment list in the mobile app | Created by another admin |

Optional landing-page contact details: `CONTACT_EMAIL` (falls back to `MAIL_FROM_ADDRESS`), `CONTACT_PHONE`, `CONTACT_ADDRESS`; each is shown only when set. Patient testimonials: add real, approved quotes to `config/doctorapp.php` (`testimonials`); the section stays hidden while the list is empty.

Set `APP_ANDROID_URL` / `APP_IOS_URL` so the landing page links to the store listings; without them it says the app is being prepared.
