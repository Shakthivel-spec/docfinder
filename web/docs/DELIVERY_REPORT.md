# Delivery report: platform update of 2026-11-10

Status labels: **Completed** (built *and* tested), **Partially Completed**, **Pending**, **Blocked: External Credential Required**.
Nothing is marked Completed unless a test exercised it. "Tested" says what kind: PHPUnit (real MySQL), Flutter
widget/unit tests (scripted server), or a browser run. **Nothing here was run on a physical phone, against PhonePe's
sandbox, against Firebase, or in a live two-party Agora call.**

## 1. Existing system audit findings

* **Reports "Server could not connect" (root cause, verified).** The `consultation_notes` migration had never run on the
  dev database, and the deployed dev server (`dev.instantsevai.com`) answers `GET /api/v1/doctor/notes` with **HTTP 500**
  while every other call works. The table is missing; Laravel returned its default `{"message":"Server Error"}`, and the
  app printed that raw text as if the connection had failed. It was never a connectivity, route, token or permission
  problem. **The deployed server still needs `php artisan migrate --force`.** Notes use the same table, so the Notes error
  has the same cause.
* There was **no hospital concept at all** (single tenant), payments were a stub, the call screen never polled the
  session while connected (the other side never learned the call ended), a patient hanging up did not end the doctor's
  call, and there was no overrun handling.
* Legacy `manage_x` permissions were coarse; the console showed integration status ("Video provider not configured") and
  FCM environment-variable hints to every admin.
* The README claimed "payments not implemented"; corrected.

## 2. Features implemented (status)

| Area | Status | Notes |
|---|---|---|
| Reports / Notes root cause | **Completed** (local), **Pending on the deployed server** (run `migrate`) | Safe 5xx responses, support references, schema health check, report filters |
| Safe errors for end users | **Completed** | API 5xx never carries exception text; web 500 is a plain page; app ignores bare 5xx bodies |
| Clear All / delete notifications | **Completed** | API, app (confirmation, swipe), web admin inbox; only inbox rows are deleted |
| Hospitals, plans, roles, isolation | **Completed** | 16 isolation tests, mutation-checked |
| Configurable RBAC (CRUD matrix, role presets, menu follows permission) | **Completed** | Backend enforces every route; legacy keys still work |
| Developer control panel | **Completed** | Health, integrations (masked), connection tests, 5 log views with search/date/status filters |
| End-user / developer separation | **Completed** for the screens tested | Hospital admin, public pages and 500 page checked for developer wording |
| PhonePe backend | **Partially Completed: Blocked, External Credential Required** | Built and tested against faked HTTP; never run against PhonePe |
| PhonePe in-app payment (Flutter) | **Partially Completed: Blocked, External Credential Required** | Official SDK integrated, release APK builds; never opened on a device |
| Web (browser) PhonePe checkout | **Partially Completed: Blocked, External Credential Required** | Guest booking page hands the browser to PhonePe's `redirectUrl` and verifies on return; tested against faked HTTP only |
| Slot hold / expiry / duplicate prevention | **Completed** | Concurrency of booking was already verified earlier; payment double-tap tested |
| Refunds + reconciliation | **Completed** (tested with fakes) | Admin refund, status refresh, late-payment auto-refund, scheduler reconcile |
| Chat (DB + polling + push nudge) | **Completed** | Not WebSocket-instant; Reverb is the documented upgrade |
| FCM push | **Completed and verified server-side against Google**; **device delivery Pending** (needs one install on a phone) | Credentials supplied 2026-11-10; rotate the service-account key |
| Foreground / background / terminated handling, deep links | **Completed in code and unit tests**, never observed on a device | Routes whitelisted per role |
| Call termination on both sides | **Completed** (server + app tests) | Not run in a real call |
| Duration, overdue, next-patient workflow | **Completed** (tested) | Overdue is derived; nothing is auto-cut or auto-moved |
| Hospital selection in booking | **Completed** (app) | Shown when more than one hospital exists |
| Typography (Outfit + Poppins, compact scale) | **Completed** at theme level; 38 oversized one-off sizes reduced | Not every screen re-inspected on a phone |
| Onboarding with photos (Patient / Doctor / Healthcare services) | **Completed** | Rendered and inspected; real Pexels photos, not illustrations |
| APK download page + admin controls | **Completed** | Play Store URL ready for later. Five screenshots are shown: **renders of the real app screens with sample data**, not device captures (`web/public/images/app/README.md`) |
| Integration cost audit | **Completed** | `docs/INTEGRATIONS.md` |
| Doctor web portal (sign-in, dashboard, appointments, notes/reports + PDF, availability, notifications) | **Completed** (PHPUnit 12 + browser) | Video calls stay in the app; the page says so |
| Public patient booking on the web (guest checkout) | **Completed up to payment** (PHPUnit 18 + browser to the email-code step) | Hospital filter, slot picker, email code, signed status/pay/return links; the PhonePe step is **Blocked, External Credential Required** |
| Operator monitoring: hourly charts + alerts | **Completed** (PHPUnit 7) | `monitor:alerts` every 10 min: error spikes, payment failures, stuck payments, failed notifications, failed jobs, scheduler down; pushed to super admins at most hourly; thresholds via `ALERT_*` |
| Hospital subscription billing / invoices | **Completed** (PHPUnit 11) | Super admin issues invoices, marks them paid (bank/UPI/cash + reference), voids; paying extends the subscription; `subscriptions:expire` daily reminds (7 d, 1 d) and expires (pauses new bookings); hospital admins read their own invoices. **No online payment of invoices**: money is received outside the app |
| Email verification on registration | **Completed** (PHPUnit 8 + app 6) | 6-digit email code; patients must verify before booking; **needs SMTP** to deliver in production |
| Two-step verification (authenticator app) for web staff and API sign-in | **Completed** (PHPUnit 12 + app 1) | TOTP (RFC 6238 vector tested), recovery codes, replay protection; optional per account, mandatory for super admins with `MFA_ENFORCE_SUPER_ADMINS=true`. Set-up by manual key (no QR image) |
| Webhook source-IP allow-list | **Completed** (PHPUnit 1) | `PHONEPE_WEBHOOK_IPS` (IPs / CIDRs); empty = credentials only. **You must get PhonePe's published addresses** |
| Chat encryption at rest | **Completed** (PHPUnit 3) | Message text is AES-encrypted with `APP_KEY`; old rows still read and `php artisan chat:encrypt-existing` converts them. Losing `APP_KEY` loses the messages |

## 3. Existing bugs fixed

1. Reports and Notes returned 500 (migration not run; now detectable in the developer panel).
2. The app showed raw "Server Error" text.
3. The other participant's call screen stayed open after a hang-up.
4. A patient hanging up never ended the doctor's session.
5. `SystemHealth` heartbeat check used a signed Carbon diff (found by a test before shipping).
6. `AdminPortalTest` failed whenever the dev `.env` had Agora set (tests now blank those variables).
7. Admin dashboard and the notification page leaked integration details to hospital admins.
8. A video-room join window closed mid-call for overruns; an in-progress consultation can now reconnect up to 30 minutes past its end.

## 4. Database changes (10 migrations, all additive)

`system_errors`; `hospitals`, `subscription_plans`, `admin_roles`, `admin_role_permission`, `users.hospital_id`,
`users.admin_role_id`, `appointments.hospital_id` (existing data is moved into one default hospital, "Doctor Around Clinic");
`payments` extended (`merchant_order_id`, `patient_id`, `hospital_id`, `channel`, `gateway_state`, refund columns...) and
`payment_events`; `video_sessions.ended_by`, `appointments.overrun_notified_at / delay_notified_at / delay_minutes /
estimated_start_at`; `conversations`, `chat_messages`. The seeder adds the CRUD permission catalogue and the built-in
"Hospital admin" role. Later in the same round: `users.mfa_*` (secret and recovery codes encrypted), `subscription_invoices`; email-verification codes use the cache, no table.

## 5. API (new or changed)

See "2026-11-10 additions" in [`API.md`](API.md): `hospitals`, payment start/verify/history, PhonePe webhook, call
`session-end {hangup}`, overrun (continue / dates / slots / reschedule-next), chat (6 endpoints), notification clear/delete.
Changed: `join-status` (adds ended_by, remaining time, overdue), appointment resource (lifecycle, delay, awaiting_payment),
doctors (`hospital_id` filter, hospital block), 5xx shape.

## 6. Flutter changes

Payment flow and screen (`PaymentFlow`, `PaymentScreen`), chat list and thread, call screen (server watch, time-left
banner, overdue panel, "ended the call" summary), delay and payment-due cards on the appointment page, hospital picker,
Messages in both menus, notifications Read all / Clear all / swipe delete, push service rewrite (foreground, tap, token
refresh, role-safe deep links), Outfit + Poppins theme, photo onboarding. Native: `FlutterFragmentActivity`, PhonePe maven
repository, desugaring, notification permission and channel, iOS URL/query schemes, conditional google-services plugin.
Vendored patched `phonepe_payment_sdk` (see `mobile/third_party/.../PATCH.md`).

## 7. Laravel changes

Services: `Payments/PhonePeClient`, `Payments/PaymentService`, `Notifier`, `ChatService`, `ConsultationOverrunService`,
`SystemHealth`, `AppRelease`, `ErrorReporter`; scoped `ReportService`; middleware `hospital.scope`, `super`; models
Hospital, SubscriptionPlan, AdminRole, Payment(Event), Conversation, ChatMessage, SystemError; scheduler: heartbeat,
`consultations:monitor`, payment reconcile inside `appointments:expire-pending`.

## 8. Web frontend changes

Super-admin screens: Hospitals, Plans, Roles (permission matrix), App download, Developer (health + 5 log views); hospital
profile; admin Notifications inbox; reports filters (hospital, doctor, status, payment, dates) and CSV honouring them;
payments page with PhonePe transactions, refund and refresh; public `/download` page.

## 9. Third-party integrations completed

None can be called *fully* complete without credentials: Agora (code complete, dev credentials present), PhonePe (code
complete, no credentials), Firebase (code complete, no files). See `INTEGRATIONS.md`.

## 10. External credentials required

PhonePe: `PHONEPE_CLIENT_ID`, `PHONEPE_CLIENT_SECRET`, `PHONEPE_CLIENT_VERSION`, `PHONEPE_MERCHANT_ID`,
`PHONEPE_WEBHOOK_USERNAME`, `PHONEPE_WEBHOOK_PASSWORD` (+ `PHONEPE_ENV`, `PHONEPE_WEB_REDIRECT_URL`).
Firebase: `google-services.json`, a service-account JSON, `FCM_PROJECT_ID`. SMTP for email. An HTTPS URL for the APK.

## 11. Free vs paid

Agora: 10,000 free Standard minutes per month, then $3.99 per 1,000 HD minutes (both parties count). FCM: free. Chat on
your own database: free. PhonePe: fees not published (ask PhonePe). Firestore/Pusher/Ably limits and Reverb hosting needs
are in `INTEGRATIONS.md`. Re-verify before budgeting.

## 12. Pending third-party approvals

PhonePe: merchant onboarding/KYC, UAT sign-off by the PhonePe Integration Team, production credentials.

## 13. Security improvements

Hospital isolation (404 for foreign ids, query scopes, report pinning, mutation-checked); per-action permissions enforced on
the backend; super-only platform areas; payment confirmation only by server-side verification with amount check; webhook
authentication and idempotency; SDK token stored encrypted; secrets masked everywhere in the developer panel and scrubbed
from stored errors; no exception text to clients; chat gated by appointment, admins have no access to message content;
push deep links whitelisted per role; HTTPS-only public APK URL with SSRF-style host checks; rate limits on payments,
chat and refunds; audit log on hospital, role, plan, refund, release and overrun-reschedule actions.
Two-step verification (TOTP + recovery codes, replay-proof, throttled, enforced for super admins when configured); email
verification before a patient can book; webhook IP allow-list; chat text encrypted at rest.
**Not done:** a formal penetration test; consultation notes are still plain text in MySQL (encrypt them next, the same way as chat);
push notification text (including a chat preview) passes through Google's FCM, as with any push.

## 14. Testing results

| Suite | Result |
|---|---|
| PHPUnit (MySQL) | **446 tests, 2,774 assertions, all pass** |
| `doctor_core` unit tests | **119 pass** (19 live-server tests skipped) |
| Flutter app tests | **275 pass** |
| Browser (Playwright, real Chrome, desktop project) | **62 pass** against a freshly seeded e2e database (57 in the full run + 5 end-to-end flows, see below); mobile-viewport project 2 pass. The full run had 9 failures, all one stale assertion in `viewports.spec.ts` that expected the old "in the app" doctor page; fixed and re-run green |
| Real flows in the browser (`flows.spec.ts`) | **5 pass**: two-step verification with a real authenticator code (enrol, sign in, wrong code, recovery code once, turn off; the 5/min sign-in limiter was hit and handled), guest booking with the emailed code read back from the mail log (slot disappears for the next visitor, doctor sees it, notification, cancel, tampered link refused), subscription invoice (issue, hospital admin sees it and is notified, mark paid, both sides updated), hospital-admin isolation and plain 404/API errors, developer-panel test buttons without secrets |
| Real Android emulator (Android 17, x86_64, debug APK, real server over `adb reverse`) | **Run by hand once**: onboarding, patient sign-in (a wrong address first showed the plain "credentials do not match" message), doctor list and slots from the server, booking review and confirmation (appointment confirmed in MySQL), appointment page, chat message sent and stored encrypted (`enc:v1:`), doctor web portal then lists that booking and was notified. **Not** covered on the emulator: a video call, push delivery, PhonePe, the doctor/MFA screens |
| `flutter analyze` (app + core) | clean |
| Debug and release APK builds | both build (release 78.5 MB, R8 on) |
| Onboarding render | inspected as an image: photos, Outfit headings, chips and dots correct |
| Mutation check | disabling the hospital-scope middleware makes 2 isolation tests fail, as intended |

Testing checklist from the brief: payment success/failure/pending/verification/duplicate (faked gateway, **not real**);
booking and slot locking (PHPUnit + the earlier 24-process race test); notifications (code and tests; **no real
delivery**); chat; both-side call end; duration; overdue; next-patient notice; rescheduling; notes; reports; Read all /
Clear all; APK page; Super/Hospital admin/doctor/patient permissions; hospital isolation. **Not tested:** a real PhonePe
payment, a real push, a real Agora call, an iPhone, a physical Android phone.

## 15. Remaining issues

1. Run `php artisan migrate --force` on every server (10 new migrations) and `php artisan chat:encrypt-existing`. Re-run `npm run build` in `web/`.
2. Real email delivery (SMTP) is now essential: patient email verification and guest booking depend on it.
3. The release APKs in `dist/` are debug-signed and predate the two-step-verification sign-in field; rebuild and sign before publishing.
4. PhonePe webhook hash encoding (hex vs base64) is undocumented: confirm in the sandbox.
5. The download-page screenshots are renders with sample data, not device captures.
6. Android notification permission and PhonePe's pay page are untested on a real device.
7. Chat is polling-based (up to ~4 s delay while a chat is open).

## 16. Production deployment requirements

PHP 8.2+, MySQL 8, cron running `schedule:run` every minute (the developer panel shows whether it does), queue worker if
`QUEUE_CONNECTION=database`, HTTPS with a public webhook URL for PhonePe, `APP_DEBUG=false`, SMTP, the PhonePe and
Firebase files/variables, `php artisan migrate --force`, `php artisan db:seed --class=PlatformSeeder` (adds the new
permission catalogue and the Hospital admin role), `npm run build`, then create hospitals under *Platform > Hospitals*. Cron must also run `subscriptions:expire` (daily) and `monitor:alerts` (every 10 minutes): both are in the scheduler, so `schedule:run` every minute covers them. New optional variables: `MFA_ENFORCE_SUPER_ADMINS`, `PHONEPE_WEBHOOK_IPS`, `ALERT_*` (see `.env.example`).
Existing doctors/admins/appointments are moved into the default hospital automatically by the migration.

## 17. Final test counts

PHPUnit 446 / core 119 / app 275 / browser 62 (+2 mobile viewport), all passing on 2026-11-10 after the last change. New tests this round: payments 29 + admin payments 7, hospital isolation 16, platform admin 7, developer panel 9, notifications/FCM 9, call lifecycle and overrun 18, chat 10, report filters 7, download page 9, admin inbox 4, end-user separation 5, safe errors and inbox 5, dev seed 1; app: calls 13, payments 24, chat 11, push routes 6, hospital picker 4; core 17.
