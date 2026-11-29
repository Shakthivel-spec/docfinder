# Doctor Around REST API v1

Base URL: `https://<host>/api/v1`. JSON in, JSON out. Used by the Flutter app (and any other client). The web
portals use the same services, so the rules are identical on every channel.

* Authentication: **Laravel Sanctum bearer tokens** (`Authorization: Bearer <token>`), 7-day expiry by default
  (`SANCTUM_EXPIRATION`), rotated by `POST /auth/refresh`, revoked on logout, password change/reset and deactivation.
* Always send `Accept: application/json`.
* The **backend is the source of truth** for availability, fees, deadlines, roles and statuses. Clients render what
  the API returns and must handle every error below.
* Times are ISO-8601 in UTC (`2026-11-05T04:30:00+00:00`). `timezone` fields name the platform timezone used for
  weekly hours and slot labels (`start_local`, `label`).

## Conventions

### Errors

| Status | Body | Meaning |
|---|---|---|
| 401 | `{"message":"Unauthenticated.","error":{"code":"unauthenticated"}}` | Missing/expired/revoked token. Sign the user out. |
| 403 | `{"message":"…","error":{"code":"forbidden"}}` | Wrong role, or a rule forbids it. Codes below. |
| 404 | `{"message":"Resource not found.","error":{"code":"not_found"}}` | Missing **or not yours** (ids cannot be probed). |
| 409 | `{"message":"…","error":{"code":"slot_unavailable"}}` | Conflict: slot taken / patient already booked (refresh slots), or `note_exists` (consultation notes already exist; `error.id` is the existing note). |
| 422 | `{"message":"…","errors":{"field":["…"]}}` | Validation errors. |
| 422 | `{"message":"…","error":{"code":"…"}}` | Business-rule violation (codes below). |
| 429 | `{"message":"Too Many Attempts."}` | Rate limited (sign-in 10/min/IP and 5/min per email+IP; booking 20/min/user; API 120/min). |
| 503 | `{"message":"Video consultations are pending configuration…","error":{"code":"cannot_join"}}` | Video provider not configured on the server. |

Business-rule codes: `slot_unavailable`, `patient_conflict`, `doctor_unavailable`, `mode_unavailable`,
`not_cancellable`, `cancellation_deadline_passed`, `not_reschedulable`, `reschedule_deadline_passed`,
`reschedule_limit`, `reason_required`, `too_early`, `invalid_status_transition`, `cannot_join`,
`session_not_started`, `invalid_hours`, `overlapping_hours`, `invalid_break`, `invalid_range`,
`appointments_in_range`, `account_inactive`, `account_not_activated`, `password_change_required`,
`notes_unavailable`, `note_exists`, `note_finalised`.

### Pagination

List endpoints return `{ "data": [...], "links": {...}, "meta": {"current_page":1,"last_page":3,"per_page":15,"total":40} }`.
Use `?page=` and (where noted) `?per_page=`.

### Idempotency

`POST /appointments` accepts an `Idempotency-Key` header (or `idempotency_key` field, max 64 chars). Repeating a request
with the same key from the same patient returns the original appointment instead of booking again. Use one key per
booking *attempt*; generate a new key after a conflict.

### Roles

| Role | Created by | Access |
|---|---|---|
| `patient` | self-registration | patient endpoints |
| `doctor` | admin only (invitation email) | `/doctor/*` endpoints |
| `admin` | provisioned | web admin panel; can sign in over the API but has no API features |

`GET /me` and the sign-in response include `role` and `permissions`. Hiding a screen is only a convenience:
every endpoint re-checks role and ownership.

---

## Auth

### POST `/auth/register` (public, throttled)

```bash
curl -X POST https://host/api/v1/auth/register -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{
  "name": "Priya Sharma", "email": "priya@example.com", "phone": "+91 98765 43210",
  "password": "Secret123", "password_confirmation": "Secret123",
  "accept_terms": true, "timezone": "Asia/Kolkata", "device_name": "pixel-7"
}'
```

`201` →

```json
{ "token": "1|abc…", "token_type": "Bearer", "expires_at": "2026-11-09T10:00:00+00:00",
  "user": { "id": 7, "name": "Priya Sharma", "email": "priya@example.com", "role": "patient", "status": "active",
            "permissions": [], "must_change_password": false, "timezone": "Asia/Kolkata",
            "profile": { "date_of_birth": null, "gender": null } } }
```

There is no `role` input: registration always creates a patient. Password: 8+ chars with letters and numbers.

### POST `/auth/login` (public, throttled)

Optional `role` (`admin|patient|doctor`): the mobile role picker sends it. It is never trusted; if the account's real role differs the response is the same 422 as a wrong password. Admin-only read endpoints for the app: `GET /admin/dashboard` and `GET /admin/appointments` (needs `manage_appointments`).


```bash
curl -X POST https://host/api/v1/auth/login -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"asha@example.com","password":"…","device_name":"pixel-7"}'
```

`200` same shape as register; doctors also get `user.doctor` (profile) and `user.can_manage_availability`.
Wrong email **or** password → `422` with the same generic message.

**Two-step verification.** An account that turned it on must also send `otp` (the 6-digit authenticator code, or one recovery code).
Correct password without `otp` → `422` with `error.code = mfa_required` (the app then shows a code field and repeats the request);
a wrong or already-used code → `422` with a field error on `otp`. A super admin who has not set it up while `MFA_ENFORCE_SUPER_ADMINS`
is on → `403 mfa_setup_required` (set it up on the web console first). Accounts without it are unaffected. Deactivated → `403 account_inactive`;
invited-but-not-activated doctors cannot sign in until they use the invitation link.

### Other auth endpoints

| Method | Path | Notes |
|---|---|---|
| POST | `/auth/logout` | Revokes the current token. Optional body `device_token` also forgets this phone's push token. |
| POST | `/auth/refresh` | Returns a new token; the old one is revoked. |
| GET | `/me` | `{data: user}` |
| PATCH | `/me` | Patients: `name, phone, date_of_birth, gender, timezone`. Doctors: `403` (admin-managed). |
| POST | `/auth/change-password` | `current_password, password, password_confirmation`. Signs out other devices. Allowed while a password change is forced. |
| POST | `/auth/forgot-password` | `{email}`. Always the same response (no account enumeration). The email links to the **web** reset page. |
| POST | `/auth/reset-password` | `{token, email, password, password_confirmation}`. Revokes all tokens. |
| POST / DELETE | `/devices` | `{token, platform: android\|ios\|web}` registers/removes an FCM device token. |

While `must_change_password` is true, everything except `/me` and `/auth/change-password` returns
`403 password_change_required`.

## Discovery (public)

| Method | Path | Notes |
|---|---|---|
| GET | `/config` | Timezone, currency, enabled modes, booking rules, join window, `video.configured`, emergency notice. No secrets. |
| GET | `/specialties` | `{data:[{id,name,slug,description,icon,doctors_count}]}` (archived hidden). |
| GET | `/doctors` | Filters: `q`, `specialty_id`, `mode`, `fee_min`, `fee_max`, `sort=name\|fee_asc\|fee_desc\|experience`, `per_page` (≤50). Only active, approved doctors. |
| GET | `/doctors/{id}` | `id` is the doctor's **user** id. Contact details are never exposed. |
| GET | `/doctors/{id}/dates` | Dates in the booking window with ≥1 free slot: `{data:[{date,weekday,available_slots}],meta:{timezone}}` |
| GET | `/doctors/{id}/slots?date=YYYY-MM-DD` | The authoritative slot grid. |

```json
{ "data": [
  { "starts_at": "2026-11-05T04:30:00+00:00", "ends_at": "2026-11-05T05:00:00+00:00",
    "start_local": "10:00", "end_local": "10:30", "label": "10:00 AM", "available": true, "state": "available" },
  { "…": "…", "available": false, "state": "booked" } ],
  "meta": { "timezone": "Asia/Kolkata", "duration_minutes": 30, "date": "2026-11-05" } }
```

`state` is `available`, `booked` or `unavailable` (past, inside the minimum-notice period, or beyond the
advance-booking window). Breaks and doctor time off are removed entirely. **Never** offer a non-`available` slot;
the booking call re-validates anyway.

## Patient appointments (role `patient`)

| Method | Path | Notes |
|---|---|---|
| GET | `/appointments?scope=upcoming\|past\|all` | Own appointments. |
| GET | `/appointments/history` | Finished appointments, newest first. |
| POST | `/appointments` | Book (below). |
| GET | `/appointments/{id}` | Includes `timeline`. Someone else's id → `404`. |
| POST | `/appointments/{id}/cancel` | `{reason?}`. Enforces the cancellation deadline. |
| GET | `/appointments/{id}/reschedule-dates` · `/reschedule-slots?date=` | Availability where the appointment's own slot counts as free. |
| POST | `/appointments/{id}/reschedule` | `{starts_at}`. Reserves the new slot first, then releases the old one, atomically. Returns the **new** appointment. |

### POST `/appointments`

```bash
curl -X POST https://host/api/v1/appointments -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: 5f0c…' -d '{
  "doctor_id": 3, "starts_at": "2026-11-05T04:30:00Z", "mode": "video", "note": "Recurring headaches" }'
```

`201`:

```json
{ "data": {
  "id": 42, "reference": "DA-ABCD1234",
  "status": {"value":"confirmed","label":"Confirmed","badge":"sky"},
  "payment_status": {"value":"not_required","label":"Not required"},
  "mode": {"value":"video","label":"Video consultation"},
  "starts_at": "2026-11-05T04:30:00+00:00", "ends_at": "2026-11-05T05:00:00+00:00",
  "timezone": "Asia/Kolkata", "starts_at_local": "2026-11-05 10:00",
  "duration_minutes": 30, "fee_amount": 600, "currency": "INR",
  "doctor": {"id":3,"name":"Dr. Asha Menon","specialty":"General Medicine"},
  "actions": {"can_cancel":true,"cancel_blocked_reason":null,"can_reschedule":true,"reschedule_blocked_reason":null},
  "join": {"can_join":false,"reason":"The consultation room opens at 9:50 AM.","opens_at":"…","closes_at":"…","video_configured":true} } }
```

* `starts_at` must be exactly one of the doctor's currently available slot starts, else `409 slot_unavailable`.
* Fee and duration are **snapshotted**; later edits never change an existing booking.
* With payments enabled and a fee, the appointment starts as `pending_payment` and holds the slot until
  `expires_at` (see *Payments*).
* Statuses: `pending_payment, confirmed, rescheduled, in_progress, completed, no_show, cancelled, expired`.
  Payment statuses (separate): `not_required, pending, paid, failed, refund_pending, refunded`.
* `actions.*` tell the UI what to offer; the endpoints enforce the same rules.
* Patients never receive `session_note`.

## Video (participants only)

All four endpoints authorise the caller as the appointment's patient or doctor (otherwise `404`) and are shared by
the mobile API and the web portals.

| Method | Path | Notes |
|---|---|---|
| GET | `/appointments/{id}/join-status` | `{can_join, reason, opens_at, closes_at, video_configured, session_status, other_party_present}`. `other_party_present` drives the waiting room (true while the other participant is connected); `session_status` is `scheduled`, `active` or `ended`. |
| POST | `/appointments/{id}/join-token` | Verifies role, ownership, status, join window and provider configuration, then returns short-lived credentials. Throttled to 20 per minute. |
| POST | `/appointments/{id}/session-start` | Call after actually connecting. Requires that `join-token` was issued to you first (otherwise `409 token_required`). Marks the participant joined (a return after leaving is recorded as a reconnect); first join sets the appointment `in_progress`. |
| POST | `/appointments/{id}/session-end` | Call on leaving. The session ends when the doctor leaves; a patient who leaves can rejoin. Returns `{status, started_at, ended_at, duration_seconds, end_reason}` (`end_reason` is `doctor_ended` or `stale`). The appointment stays `in_progress` until the doctor records an outcome. |

Send `X-Client-Platform: android` or `ios` from the mobile apps: each token, join and leave is written to the
consultation audit trail (`video_session_events`) with that client label. Anything else is stored as `web`.

```json
{ "data": { "provider": "agora", "app_id": "…", "channel": "room_9f2c…", "uid": 7,
            "token": "007eJx…", "expires_at": 1790003600 } }
```

* The room (`channel`) is 128 bits of randomness, unrelated to any id. `uid` is the caller's user id.
* The default window is 10 minutes before to 15 minutes after the start (admin setting).
* Credentials are never cached (`Cache-Control: no-store`) and the provider **secret never leaves the server**.
* No credentials configured → `503` (no token is issued, nothing is simulated).
* Renew the token before `expires_at` by calling `join-token` again. Tokens are capped to the appointment end + 15 minutes, and `join-token` only works inside the join window.

## Doctor (role `doctor`)

Every query is scoped to the signed-in doctor. Other doctors' appointments return `404`.

| Method | Path | Notes |
|---|---|---|
| GET | `/doctor/dashboard` | `{today_count, upcoming_count, completed_count, today:[…], next}` |
| GET | `/doctor/appointments?scope=today\|upcoming\|past\|all` | Or `?date=YYYY-MM-DD`, `?status=`. Patients appear by name only (no email/phone). |
| GET | `/doctor/appointments/{id}` | Includes `timeline`, `patient_note`, own `session_note`. |
| PATCH | `/doctor/appointments/{id}/status` | Record the outcome (below). |
| POST | `/doctor/appointments/{id}/cancel` | `{reason}` required. |
| GET / PUT | `/doctor/availability` | Weekly hours, breaks, time off (below). |
| POST | `/doctor/unavailable-dates` | `{from_date,to_date,reason?}` (dates in platform timezone) or `{starts_at,ends_at,reason?}`. Refused while upcoming appointments exist in the range. |
| DELETE | `/doctor/unavailable-dates/{id}` | |

```bash
curl -X PATCH https://host/api/v1/doctor/appointments/42/status -H "Authorization: Bearer $TOKEN" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"outcome":"follow_up_required","note":"Review in 2 weeks"}'
```

`outcome` is `completed`, `follow_up_required` (both close the appointment as *completed*) or `no_show`
(requires `no_show_reason`). Allowed once the session time is reached (`too_early` before that).

```bash
curl -X PUT https://host/api/v1/doctor/availability -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' -d '{
  "hours":  [{"weekday":1,"start_time":"09:00","end_time":"17:00"}],
  "breaks": [{"weekday":1,"start_time":"13:00","end_time":"14:00"}] }'
```

`weekday` is `0` (Sunday) … `6` (Saturday); times are `HH:mm` in the platform timezone. The whole schedule is replaced
atomically and rejected as a whole if any row is invalid. Doctors whose `can_manage` is false get `403`.

## Consultation notes (doctor writes, patient reads)

A consultation is an appointment with its video session, so notes hang off the **appointment** (one note per
appointment, enforced by a unique key; the consultation id shown to users is the appointment `reference`).
`draft` notes are private to the doctor; `final` notes are visible to the patient. Administrators have **no** access to
the clinical record through the API.

| Method | Path | Notes |
|---|---|---|
| GET | `/doctor/appointments/{id}/notes` | `{data: note\|null, meta:{can_write, blocked_reason}}`. Notes can be written from the moment the join window opens, for confirmed / in-progress / completed appointments. |
| POST | `/doctor/appointments/{id}/notes` | Create. `201` + the note. `409 note_exists` (with `error.id`) if one already exists, so a double tap or a retry after a lost response can never create a second note. |
| PATCH | `/doctor/notes/{id}` | Update (authoring doctor only). Partial updates allowed; a `final` note can be amended but not turned back into a `draft` (`422 note_finalised`). Each change bumps `revision`. |
| GET | `/doctor/notes` | The doctor's own notes (drafts included). |
| GET | `/doctor/notes/{id}` · `/doctor/notes/{id}/pdf` | One note / the PDF report. |
| GET | `/notes` | The patient's own **final** notes. |
| GET | `/notes/{id}` · `/notes/{id}/pdf` | One note / the PDF report (own, final notes only). |

Body of POST / PATCH: `status` (`draft`\|`final`, required on POST), `chief_complaints`, `symptoms`, `diagnosis`,
`clinical_observations`, `treatment_plan`, `follow_up_instructions`, `additional_notes` (text, ≤ 5000 chars),
`follow_up_date` (`YYYY-MM-DD`, not before the consultation date) and `prescribed_medicines`
(`[{name (required), dosage, frequency, duration, instructions}]`, ≤ 30). A **final** note requires `chief_complaints`
and `diagnosis`; a draft only has to contain something. The note resource always carries the complete note plus
`consultation_id`, `consultation_date(_local)`, `doctor` (name, specialty, qualifications, licence), `patient`
(name, age, gender; never contact details), `revision`, `can_edit`.

History filters (both roles, `GET /doctor/notes` and `GET /notes`): `period=today|week|month` (platform timezone),
or `from` / `to` (`YYYY-MM-DD`), `q` (the **other** person's name, the diagnosis or the reference; `%` and `_` are
literal), `sort=newest|oldest`, `per_page` (≤ 50), `page`.

The PDF is rendered **on the server from the stored note** (never from a client payload), so it always contains every
saved field and medicine. Response: `application/pdf`, `Content-Disposition: attachment;
filename="Consultation_Report_<PatientName>_<yyyy-mm-dd>.pdf"`, `Cache-Control: no-store, private`. Non-participants get
`404`; a patient asking for a draft gets `404`. Create, update and export are written to the audit log (field names
and format only, never the clinical text). Codes: `notes_unavailable`, `note_exists`, `note_finalised`.

## Profile photo (doctor and patient, own photo only)

| Method | Path | Notes |
|---|---|---|
| POST | `/me/photo` | `multipart/form-data`, field `photo`: JPG, PNG or WebP, ≤ 3 MB, ≤ 5000×5000 px (the app resizes to 1024 px first). Replaces the old file. Returns the user with `photo_url`. `422` on a wrong type or size. |
| DELETE | `/me/photo` | Removes it. |

`photo_url` is on `/me`, on the doctor card (`doctor.photo_url`), on appointments (`doctor.photo_url`, `patient.photo_url`)
and on consultation notes (`doctor`, `patient`). It is the only identity detail beyond the name that a counterpart sees:
contact details never travel with it. Files live on the `public` disk under a random name (`doctors/…`, `patients/…`);
administrators can still set a doctor's photo from the web console.

## Notifications

| Method | Path | Notes |
|---|---|---|
| GET | `/notifications` | `{data:[{id,kind,title,body,appointment_id,read,created_at}],meta:{unread,current_page,last_page,total}}` |
| PATCH | `/notifications/{id}/read` | Own notifications only. |
| POST | `/notifications/read-all` | |

Push (FCM) and in-app text is deliberately generic (no names, reasons or health details).

## Payments

Online payments are **off** (`payments_enabled` = false): appointments are `not_required`. When an admin enables it,
bookings with a fee start `pending_payment` and hold the slot for `payment_hold_minutes`; an admin records the payment
(`manual`) in the web panel, which confirms the appointment. Unpaid reservations are released by
`php artisan appointments:expire-pending` (scheduled every minute). **No payment gateway or webhook is implemented**;
adding one means implementing the gateway client and a signature-verified, idempotent webhook that calls the same
`BookingService::markPaid()`. Refunds are tracked separately (`refund_pending` → `refunded`), never as an appointment status.

## Not in the API

Administration (doctors, specialties, patients, appointments, payments, settings, reports, audit log) is performed in
the Laravel web admin panel (`/admin`), protected by role and per-permission middleware.

---

## 2026-11-10 additions

All under `/api/v1`, authenticated with the Sanctum bearer token unless marked public. Errors keep the usual shape
(`message`, `error.code`). **A 5xx never carries exception text**: it is `{"message": "We're temporarily unable to load
this information. Please try again.", "error": {"code": "server_error", "reference": "AB12CD34"}}`; the reference
finds the failure in the developer panel (*Developer > Server errors*).

| Method and path | Who | Purpose |
|---|---|---|
| `GET hospitals` | public | Active hospitals with a bookable doctor |
| `GET doctors?hospital_id=` | public | Doctor search filtered by hospital (`hospital` is included on each doctor) |
| `POST appointments/{id}/payment` | patient | Start or resume the PhonePe payment: `{payment_id, merchant_id, environment, order_id, token, expires_at}`. 503 `payments_unavailable`, 409 `already_paid`, 422 `reservation_expired` |
| `POST payments/{id}/verify` | patient | The server asks PhonePe and returns `{data: {outcome: success\|pending\|failed\|expired\|refunded}, appointment}`. **The only way an appointment becomes paid.** |
| `GET payments`, `GET payments/{id}` | patient | Transaction history / one payment |
| `POST webhooks/phonepe` | PhonePe | Server-to-server callback; `Authorization` = SHA-256 of `username:password`. Only triggers a status check. |
| `POST appointments/{id}/session-end` | participant | Body `{"hangup": true}` ends the call for **both** sides (`ended_by` is recorded); without it a plain leave. Idempotent. |
| `GET appointments/{id}/join-status` | participant | Adds `ended_by`, `ended_at`, `ends_at`, `seconds_remaining`, `overdue`, `appointment_status` |
| `GET doctor/appointments/{id}/overrun` | doctor | Overdue panel: minutes over, next patient, whether they are waiting |
| `POST doctor/appointments/{id}/overrun/continue` | doctor | `{extra_minutes: 5-60}`: tells the waiting patient the estimate |
| `GET doctor/appointments/{id}/overrun/dates`, `.../slots?date=` | doctor | Free slots to move the next patient to |
| `POST doctor/appointments/{id}/overrun/reschedule-next` | doctor | `{starts_at}`: moves the next patient (explicit, audited, notified) |
| `GET chat/conversations`, `GET chat/unread` | patient, doctor | Inbox and unread count |
| `POST chat/conversations` | patient, doctor | `{appointment_id}`: open the conversation behind an appointment (403 `chat_not_allowed` unless confirmed/in progress/completed within 14 days) |
| `GET chat/conversations/{id}/messages?before=&after=&limit=` | participants | Oldest-first; `after` for polling, `before` for history |
| `POST chat/conversations/{id}/messages` | participants | `{body, client_id}`; a retried `client_id` is stored once |
| `POST chat/conversations/{id}/read` | participants | Marks the other person's messages read |
| `DELETE notifications`, `DELETE notifications/{id}` | any | Clear all / delete one (inbox entries only; payment and audit records are separate) |

Appointment resources gain `lifecycle` (`overdue` is derived), `overdue`, `awaiting_payment`, `delay`
(`delayed`, `minutes`, `estimated_start_at`) and `hospital`.

### Appointment lifecycle

`pending_payment` (slot held, "Payment Pending") -> `confirmed` -> `in_progress` -> `completed` | `no_show`;
`cancelled`, `expired`, `rescheduled` end elsewhere. **"Duration expired / overdue" is derived** (in progress and past
the booked end) and never changes the stored status; **the video call has its own status** (`scheduled`, `active`,
`ended`). "Scheduled" and "Confirmed" are the same state (a confirmed slot), so there is one label.
