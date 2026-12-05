# Integrations: status, setup, cost (audit of 2026-11-10)

Every statement below is one of: **verified in this repository / by a test**, **read on an official vendor page on
2026-11-10** (source given), or marked **UNVERIFIED**. Nothing here is a guess dressed as a fact. Vendor prices and
limits change: re-check the linked page before you budget or launch.

## 1. Matrix

| Integration | Current status | Required setup | Free / paid | Pending work |
|---|---|---|---|---|
| **Agora** (video) | Built end to end (web and Flutter, server-side tokens, audit trail). Dev `.env` has an App ID and certificate. **No call between two physical phones has been run.** | App ID + App Certificate (server `.env`) | Free **10,000 min/month**, then pay per minute (below) | Two-phone test; confirm your Agora account's plan in their console |
| **PhonePe** (payments) | **Built and tested against faked HTTP only.** Backend (order, verify, webhook, refund, reconcile, logs), Flutter SDK flow, web admin refunds. Never run against PhonePe's sandbox (no credentials). | Client ID, Client Secret, Client Version, Merchant ID, webhook user/password (below) | No monthly fee published by PhonePe; **transaction fees not published** on the developer site, ask PhonePe | Sandbox UAT run, PhonePe sign-off, production credentials |
| **Firebase** (push) | **Server side verified against Google on 2026-11-10**: project `doctorapp-c5b7a`, service account accepted (OAuth token), FCM v1 accepts a full message including the Android channel (`validate_only`, nothing delivered). Android `google-services.json` installed. **No push has been delivered to a real phone yet.** | Done locally; on the production server copy the service-account file and set the 3 `FCM_*` variables | FCM is free (quotas below) | Install the new APK on a phone and receive one real push; rotate the service-account key (it was pasted in a chat) |
| **Chat** | Built: database-backed messages, app polling, push nudges. 11 app tests + 10 API tests. | None (uses your database) | Free (your own hosting) | Optional: Laravel Reverb when you want instant delivery |
| **APK distribution** | Public `/download` page built and tested; controlled by the super admin. | An HTTPS URL for the APK file | Your hosting cost | Upload the APK somewhere HTTPS, enter the URL, size, version; add screenshots |
| **Email** | Works through Laravel mail; defaults to the `log` driver (**nothing is delivered**) | SMTP credentials | Provider dependent | Configure SMTP |

## 2. Agora (video)

* **SDK**: Flutter `agora_rtc_engine` **6.6.4** (locked in `mobile/app/pubspec.lock`; pub.dev lists 6.6.4 as latest on
  2026-11-10). Server token builder: `app/Services/Video/Agora/AccessToken2.php` (unit-tested for internal
  consistency; **not** verified by Agora's own validator).
* **Configuration in this repo**: `AGORA_APP_ID` and `AGORA_APP_CERTIFICATE` are set in the developer's local `.env`
  (the developer panel shows them masked). I cannot see your Agora console, so **which plan the project is on and how
  many minutes you have used is UNVERIFIED**.
* **Free tier** (docs.agora.io/en/video-calling/overview/pricing): **10,000 Standard minutes per month, recurring**,
  not lifetime and not a one-time credit. New customers since 2025-08-29 are put on the Free package automatically;
  older accounts stay on legacy billing, which also grants 10,000 free minutes a month. A paid package folds the free
  minutes into its discounts instead of adding to them.
* **Price beyond free**, per 1,000 Standard minutes: Audio **$0.99**, Video HD **$3.99**, Full HD **$8.99**, 2K $15.99,
  2K+ $35.99. HD means up to 921,600 pixels (720p). Each tier is a multiplier on minutes: 1, 4, 9, 16, 36.
* **Billing basis**: per *user* per channel, by what that user subscribes to, rounded up to whole minutes at month end.
  A two-party video call is therefore two users: roughly **1,250 minutes of 2-party HD call per month** fit in the free
  10,000 Standard minutes (10,000 / 4 coefficient / 2 users). Audio-only calls stretch that 4x.
* **Recording**: Cloud Recording is billed separately (Audio $1.49, HD $5.99, Full HD $13.49 per 1,000 min) and the
  free-allowance wording conflicts between two Agora pages, so **UNVERIFIED**. Engal Doctor does **not** record calls.
* **Tokens**: Agora says production apps should use token authentication; with the App Certificate enabled every join
  needs a token, which Laravel issues per participant inside the join window (default TTL up to the appointment end plus
  a 30-minute overrun grace). Maximum token lifetime on Agora's side: **UNVERIFIED**.
* **Production checklist**: certificate enabled (done), tokens only from the server (done), one real call between two
  phones on cellular and Wi-Fi (not done), usage alert in the Agora console (not done).

## 3. PhonePe Standard Checkout (PG v2)

Implemented against the documents at developer.phonepe.com (read 2026-11-10). The older salt-key/`X-VERIFY` API is **not**
used.

### Credentials (names exactly as PhonePe uses them)

| Value | Where it comes from | Where it lives |
|---|---|---|
| `client_id`, `client_secret`, `client_version` | PhonePe Business Dashboard, Developer Settings | **server `.env` only** (`PHONEPE_CLIENT_ID/SECRET/VERSION`) |
| `merchantId` | issued by PhonePe at onboarding | server `.env`; also sent to the app (it is public, the SDK needs it) |
| webhook username / password | **you choose** them when creating the webhook (SHA auth) in the dashboard | server `.env` (`PHONEPE_WEBHOOK_USERNAME/PASSWORD`) |

None of these is in the Flutter source. The app receives only the merchant id, the order id and a per-order SDK token.
Set `PHONEPE_ENV=sandbox` for testing, `production` for real money.

### How it works

1. Booking a doctor with a fee holds the slot (`pending_payment`, default 15-minute hold). **Nobody is told "booked"**.
2. `POST /api/v1/appointments/{id}/payment` creates the PhonePe order (`/checkout/v2/sdk/order`, amount in paise,
   unique `merchantOrderId`) and returns what the SDK needs. Tapping twice resumes the same order.
3. The app opens PhonePe's in-app checkout (`phonepe_payment_sdk`), then **always** calls
   `POST /api/v1/payments/{id}/verify`. The server asks PhonePe for the order status; only a server-verified
   `COMPLETED` with the right amount confirms the appointment and notifies the patient, doctor and hospital admins.
4. PhonePe also calls `POST /api/v1/webhooks/phonepe`. The body only tells us *which* payment changed: the state is
   re-fetched from PhonePe, so a forged or replayed webhook cannot mark anything paid.
5. A scheduler job (every minute, `appointments:expire-pending`) re-checks payments whose webhook never came, and
   confirms a payment made just before the hold lapsed. Money that arrives **after** the slot was released is refunded
   automatically and never resurrects the booking.
6. Refunds: admins use *Payments > Refund* (reason required, audited); the state moves `pending` -> `completed`
   through PhonePe's refund-status API / webhook.

### Webhook configuration

* URL to register: `https://YOUR-DOMAIN/api/v1/webhooks/phonepe` (public HTTPS, no port).
* Auth mode: SHA, with the username/password you put in `.env`. The server accepts `Authorization: <hex sha256 of
  "username:password">`, with or without a `SHA256 ` prefix. **PhonePe's pages do not state whether the hash is hex or
  base64: UNVERIFIED. Test it in the sandbox first.** A mismatch is logged (developer panel > Webhook logs) and rejected.
* Events handled: `checkout.order.completed`, `checkout.order.failed`, `pg.refund.completed`, `pg.refund.failed`.

### Go-live checklist

1. Register a PhonePe Business account; obtain sandbox `client_id/secret/version` and a merchant id.
2. Run every UAT case on PhonePe's checklist in the sandbox with their test app (`com.phonepe.simulator`): success,
   failure, pending, cancel, refund, webhook.
3. Share the app with the PhonePe Integration Team for the sanity check; receive UAT sign-off.
4. Receive production credentials; set `PHONEPE_ENV=production` and the production values; point the webhook at your
   production URL.
5. KYC/business documents, activation time, settlement timeline and transaction fees are **not published on the
   developer site**. PhonePe's KYC help page lists PAN (or Aadhaar/Voter ID/driving licence plus Form 60) for minimum KYC
   and a GST document for full KYC; fees and settlement claims on marketing pages conflict, so **confirm them with
   PhonePe directly**.

### Known limits

* **Never run against the real PhonePe**: all 29 backend and 24 app payment tests use faked responses.
* The docs do not say whether the checkout opens fully in-app or may hand off to a UPI app and return via the scheme;
  UNVERIFIED until tested on a device. The app never opens an external browser itself.
* The published `phonepe_payment_sdk` 3.0.2 does not build with Android Gradle Plugin 9.x. A one-line patched copy lives
  in `mobile/third_party/phonepe_payment_sdk` (MIT; see `PATCH.md`).
* iOS has never been built (needs macOS); its URL scheme and query schemes are in `Info.plist`.
* **Web checkout** for the public website is implemented in the API (`channel=web` returns PhonePe's `redirectUrl`) but
  **there is no public web booking page yet** (see the final report).

## 4. Firebase Cloud Messaging

| Check | Result |
|---|---|
| Firebase project / Android app registration | **Present**: project `doctorapp-c5b7a`, app `com.doctorapp.mobile` (and `com.engaldoctor.app` for the Play build: register it in Firebase and replace the file); `google-services.json` is in `mobile/app/android/app/` (git-ignored) |
| Service account (server) | **Present and accepted by Google**; file in `web/storage/app/private/firebase/` (git-ignored), `FCM_ENABLED=true`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS` set in the local `.env`. **Production server: copy the file outside the web root and set the same three variables.** |
| Flutter dependencies | `firebase_core ^3.8.1`, `firebase_messaging ^15.1.6`, `flutter_local_notifications ^18.0.1` |
| Notification permission, channel, foreground display, tap-to-open, token refresh | Built (`push_service.dart`), channel `doctorapp_default` created at start |
| Gradle | `google-services` plugin applied **only when** `android/app/google-services.json` exists |
| Server | HTTP v1 client, OAuth via service account, retries on 429/5xx/UNAVAILABLE, dead-token cleanup, collapse tag, delivery log |

Setup (done locally; repeat on production): `google-services.json` goes into
`mobile/app/android/app/`, create a service account, put its JSON **outside the web root** and set
`FCM_ENABLED=true`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS`. Build the app with `--dart-define=PUSH_ENABLED=true`.

The web-push (VAPID) key you supplied is for browser notifications; Engal Doctor has no web push, so it is not used.
Local Windows PHP has no CA bundle by default, so calls to Google fail with cURL error 60 on this machine only; set `curl.cainfo` in php.ini (Linux servers already have one).

**Cost** (firebase.google.com/pricing and the FCM quota page): FCM is free. Default quota 600,000 messages/minute per
project; Android devices accept 240/minute and 5,000/hour each; payload limit 4 KB. Whether a given Firebase product
needs the Blaze plan: UNVERIFIED (FCM alone does not).

## 5. Chat: choice and comparison

| Option | Free-tier limits (official pages, 2026-11-10) | Realtime | Storage | Hosting / ops | Verdict |
|---|---|---|---|---|---|
| **Database + polling + push (built)** | none: your database | 4-second polling while a chat is open; push nudges otherwise | MySQL | nothing extra | **Chosen for now**: works on any host, no new moving parts |
| **Laravel Reverb** | free, MIT | instant (WebSocket) | MySQL | needs a long-running process (Supervisor), a public WebSocket route over 443, more file descriptors beyond ~1,000 connections, Redis to scale out. Not suited to typical shared hosting (docs do not say; inferred) | **Best upgrade** once you run a VPS: keep the same tables and API, add broadcasting |
| **Cloud Firestore** | 50k reads, 20k writes, 20k deletes **per day**, 1 GiB stored, 10 GiB/month egress | instant (listeners) | Firestore | none, but data leaves your database and security rules must mirror the appointment rules | Free quota is thin for chat (every open chat screen costs reads); not recommended |
| **Pusher Channels** | 200k messages/day, 100 concurrent connections (paid from $49/month) | instant | none (needs your DB too) | managed | Reasonable managed upgrade |
| **Ably** | 6M messages/month, 500 connections, 500 msg/s (paid from $29/month annual) | instant | none | managed | Reasonable managed upgrade |

Hosting and maintenance cost for a VPS or the APK file was **not verified** (no official price page applies): use your
own provider's price. Do not assume any of the above stays free.

## 6. APK distribution

* `/download` shows the logo, app name, latest version, minimum Android version, file size, release date, notes,
  install steps, a **Download APK** button and the optional SHA-256. The button points at `/download/apk`, which
  redirects to the configured HTTPS URL, so the real URL is never printed on the page and can change.
* Rules enforced by the server: **https only**, a real public domain (rejects IP addresses, `localhost`, `.local`,
  bare host names, credentials in the URL, private network addresses).
* The super admin edits everything under *Platform > App download*: APK URL, **Play Store URL** (when it exists the
  page leads with Google Play and keeps the APK as secondary), version, notes, on/off switch.
* **Screenshots**: the page shows any image placed in `web/public/images/app/` (sorted by name) and hides the section when there are none.
  Five are shipped: **renders of the real app screens with sample data**, made with the Flutter test renderer, **not captures from a physical phone** (see that folder's README). Replace them with device screenshots when you have them.
* Release APKs in `dist/` are debug-signed and must be rebuilt (and signed with a real key) before being published.

## 6a. Staff sign-in with Google and Microsoft

The staff login (`/admin/login`) has **Continue with Google** and **Continue with Microsoft**. They sign in **existing** admins and
doctors only: the provider must confirm the email, and it must match an active staff account. They never create an account, never
give a role, and a patient's or deactivated account is refused with the same message as an unknown one. Two-step verification, if the
account has it, still follows. Without credentials the buttons show and explain "not available right now".

* **Google**: Google Cloud Console > APIs & Services > Credentials > *Create credentials > OAuth client ID* (type **Web application**).
  Add the authorised redirect URI `https://YOUR-DOMAIN/auth/google/callback` (and `http://localhost:8000/auth/google/callback` for
  local testing). Configure the OAuth consent screen first. Put the client id and secret in `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`.
* **Microsoft**: Microsoft Entra admin centre > App registrations > *New registration*. Redirect URI (platform **Web**):
  `https://YOUR-DOMAIN/auth/microsoft/callback`. Then *Certificates & secrets > New client secret* (copy the **Value**, not the id).
  Put the Application (client) id in `MICROSOFT_CLIENT_ID`, the secret in `MICROSOFT_CLIENT_SECRET`, and your **Directory (tenant) id**
  in `MICROSOFT_TENANT` (or `consumers` for personal Microsoft accounts). **`common` / `organizations` are refused on purpose**: in a
  multi-tenant sign-in anyone can create a tenant with a user that has your admin's email address.
* The developer panel > Integrations shows whether each is configured and the exact callback URL to register.
* Free: both providers charge nothing for sign-in. Not covered: sign-in inside the mobile app (that needs the native Google/Microsoft
  SDKs and a separate decision), and patient sign-in (patients use the app, or book as guests on the website).

## 7. What still needs you

1. PhonePe: sandbox credentials, UAT, sign-off, production credentials.
2. Firebase: project, `google-services.json`, service account.
3. Agora: a two-phone call; usage alert.
4. Email: SMTP. **Now required for real**: patient email verification and guest web booking both depend on an emailed code (the default `log` mailer only writes to `storage/logs`).
4a. PhonePe: ask for the addresses PhonePe calls the webhook from and put them in `PHONEPE_WEBHOOK_IPS` (optional hardening). Behind a proxy, set `TRUSTED_PROXIES` so the real caller address is seen.
4b. Decide `MFA_ENFORCE_SUPER_ADMINS=true` and have every super admin set up two-step verification first (*account menu > Security*), then store their recovery codes.
4c. Keep `APP_KEY` safe and backed up: chat messages and MFA secrets are encrypted with it; losing it makes them unreadable. Run `php artisan chat:encrypt-existing` once after deploying.
4d. Cron must run `schedule:run` every minute: besides reminders and reconciliation it now sends subscription reminders (daily 06:00) and operator alerts (every 10 minutes).
5. Run `php artisan migrate --force` on every server. **The "Reports could not load" error was exactly this**: the
   `consultation_notes` table did not exist on the deployed server. The developer panel now flags pending migrations.
6. APK: host it on HTTPS and fill in *App download*.

## Appointment reminders, auto-close and the scheduler (2026-11-16)

- **Cron is required.** One entry running every minute: `* * * * * cd /path/to/web && php artisan schedule:run`. Without it no reminder is ever sent (the developer panel shows the scheduler heartbeat).
- `appointments:send-reminders` (every minute) queues a `SendAppointmentReminder` job per due reminder: **30 minutes before**, **10 minutes before** (the room opens) and **at the start time** (push title "Join your consultation now"; tapping opens the video room). Each reminder is stamped on the appointment (`reminder_30m_sent_at`, `reminder_10m_sent_at`, `reminder_start_sent_at`), so it is never sent twice; delivery per channel is logged in `notification_logs`. A failed job retries 3 times (30 s, 2 min back-off), then releases its stamp so the next minute offers it again while it is still relevant.
- With `QUEUE_CONNECTION=sync` (the current setting) jobs run inside the scheduler call. With `database`, also run `php artisan queue:work --tries=3`.
- `appointments:close-finished` (every 5 minutes): an hour after the booked end, an in-progress video appointment whose call is over becomes **Completed**, and a confirmed one nobody joined becomes **No-show** ("Nobody joined the video room"). The doctor can record the real outcome first.
- Join window: opens `join_minutes_before` (10) minutes before the start and closes `join_grace_minutes` (30, admin setting) after the **booked end**: 10:00-10:30 PM opens 9:50 PM, closes 11:00 PM. The grace only keeps the ROOM and tokens alive; slot availability is computed from the booked end, so it never blocks or frees the doctor's calendar.
- Availability: windows are independent (never merged), a slot must fit entirely inside one window, breaks and existing appointments are excluded by interval overlap (`slot_start < blocked_end AND slot_end > blocked_start`), the slots API returns ONLY bookable slots and is `Cache-Control: no-store`. A window may end at `24:00`. A schedule change that would leave booked appointments outside the new hours is refused with `409 schedule_conflicts` (listing them) until the doctor sends `acknowledge_conflicts: true`; bookings are never cancelled automatically.
- All times in notifications, e-mails and the app are Asia/Kolkata (IST); the database stores UTC.
- Deploy: `php artisan migrate --force` (adds the three reminder stamp columns).

## 2026-11-17 client round (support, time override, social sign-in, reminders, check-in)

**Deploy:** `php artisan migrate --force` (adds appointment_time_changes, support_requests/messages, appointment_reminders, social_identities, check-in columns), `php artisan db:seed --class=PlatformSeeder` (new `time_changed` e-mail template), `npm run build`.

**Scheduler / queue (reminders):** a cron entry `* * * * * php artisan schedule:run` is REQUIRED. With `QUEUE_CONNECTION=database` the scheduler now also drains the queue every minute (`queue:work --stop-when-empty`), so no separate worker process is needed. Reminder e-mails need real SMTP (`MAIL_*`); switch them off with `NOTIFY_REMINDER_MAIL=false`.

**Social sign-in:** register `https://YOUR-DOMAIN/auth/google/callback` and `/auth/microsoft/callback` (the SAME URLs serve web and the mobile app). Set `GOOGLE_CLIENT_ID/SECRET`, `MICROSOFT_CLIENT_ID/SECRET/TENANT`. Web sign-ins: `/admin/login`, `/doctor/login`, `/patient/login` (each signs in only its own role). Mobile: the app opens the system browser at `/auth/{provider}/redirect?portal=patient|doctor&client=app&challenge=...`, the server hands back `doctorapp://auth/callback?code=...` and the app swaps the one-time code (PKCE) at `POST /api/v1/auth/social/exchange`. `POST /api/v1/auth/social/token` verifies a Google/Microsoft ID token (RS256 signature, issuer, audience, expiry) for native SDKs; extra audiences go in `GOOGLE_EXTRA_CLIENT_IDS` / `MICROSOFT_EXTRA_CLIENT_IDS`. Only patients are created by signing in; doctors/admins must already exist.
