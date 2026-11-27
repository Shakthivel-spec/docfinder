# Video consultations

Web and Flutter share one backend, one set of consultation records and one status model. This page covers the
architecture, schema, configuration, deployment and (honestly) what has and has not been tested.

## Provider decision

**Agora**, kept from the original build. It was the only option already wired through Laravel, the web app and
Flutter, with a server-side token builder under test. Alternatives considered: 100ms (good SDKs, but a sideways move
that discards working code on three layers), Twilio Video (no first-party Flutter SDK), Jitsi (self-hosting burden,
limited custom UI). Pricing and BAA availability change: confirm them with the vendor before launch.

Swapping later: implement `App\Services\Video\VideoProvider` for the new vendor and extend `VideoService::provider()`.
The web and Flutter clients are Agora-specific, so a swap also means new client code.

## How a consultation works

```
Patient/Doctor (Flutter app)               Laravel                              Agora
  GET  join-status ───────────────────────► can_join? other_party_present?
  POST join-token  ───────────────────────► role + ownership + status + window ─► builds RTC token locally
        ◄──────────────────── app_id, channel, uid, token (short-lived, no-store)
  join channel with token ───────────────────────────────────────────────────────► media flows peer-to-peer/SFU
  POST session-start ─────────────────────► needs an issued token; marks joined; appointment confirmed → in_progress
  ...call...
  POST session-end   ─────────────────────► doctor leaving ends the session; patient leaving can rejoin
Scheduler: video:close-stale (every 5 min) ► ends sessions still "active" > 15 min after the appointment's end
```

* Lobby: camera/microphone preview, device pickers, microphone level, and the other person's presence (waiting room).
* Live: remote video, picture-in-picture self view, mute / camera / switch camera / speaker, network quality,
  reconnection banner, duration, full screen (web), remote "muted" and "camera off" indicators.
* Leaving: the doctor is asked to confirm because it ends the call for both. A summary follows; the doctor goes on to
  record the outcome (`completed`, `follow_up_required`, `no_show`), which sets the final appointment status.
* The appointment status is only ever changed by the backend (`confirmed` → `in_progress` on the first join,
  `completed` / `no_show` by the doctor's outcome). Clients just display it, so web and mobile always agree.
* **Not recorded.** Recording is off and there is no code path to enable it. If it is ever required it needs explicit
  consent, access control and a retention policy first.

## Security

* The provider secret (`AGORA_APP_CERTIFICATE`) exists only in the server's environment and is never sent to a client.
  The `app_id` is public by design.
* Tokens are issued per participant, only inside the join window, only for `confirmed`/`in_progress` appointments, only
  to the appointment's own patient and doctor (anyone else gets `404`), capped to the appointment end + 15 min, and
  returned with `Cache-Control: no-store`. `join-token` is throttled (20/min).
* The room id is 128 bits of randomness, unrelated to any database id.
* `session-start` refuses (`409`) unless a token was issued to that user, so presence cannot be claimed without joining.
* Run behind HTTPS in production (`SESSION_SECURE_COOKIE=true`, `APP_ENV=production`): browsers also require HTTPS for
  camera and microphone access (except on `localhost`).

## Schema

| Table | Purpose |
|---|---|
| `video_sessions` (existing) | One per appointment: provider, private room id, status (`scheduled`/`active`/`ended`), token-issued / joined / left timestamps per role, start/end, `duration_seconds`, **`end_reason`** (`doctor_ended`, `stale`). |
| `video_session_events` (new, append-only) | Audit trail: `video_session_id`, `user_id`, `type` (`token_issued`, `joined`, `reconnected`, `left`, `ended`, `closed_stale`), `client` (`web`/`android`/`ios`/`system`), `meta` JSON, `created_at`. |

Migration: `database/migrations/2026_10_31_100000_add_video_session_events.php` (additive; `php artisan migrate`).

## Configuration

```
VIDEO_PROVIDER=agora
AGORA_APP_ID=<app id>
AGORA_APP_CERTIFICATE=<app certificate>
VIDEO_TOKEN_TTL=3600
```

Admin > Settings: join window (minutes before / after the start), enabled consultation types.
Cron / Task Scheduler must run `php artisan schedule:run` every minute (it also runs reminders and
`video:close-stale`).

### Mobile

* Android: permissions are declared (`CAMERA`, `RECORD_AUDIO`, `MODIFY_AUDIO_SETTINGS`, `BLUETOOTH_CONNECT`).
* iOS: usage strings and the `audio` background mode are in `ios/Runner/Info.plist`; `ios/Podfile` defines the
  `PERMISSION_CAMERA` / `PERMISSION_MICROPHONE` macros that `permission_handler` needs. Build on macOS with Xcode:
  `flutter build ios`. **Not built here** (Windows).
* Backgrounding mid-call: video stops and the camera is released, the connection is kept, and the room re-checks
  the server on return. There is no Android foreground service, so Android may still cut audio after a while:
  people are told to keep the app open. The screen stays awake during a call.

## Deployment checklist

1. `composer install --no-dev`, `npm ci && npm run build`, set the env vars above, `php artisan migrate --force`.
2. HTTPS in front, `APP_DEBUG=false`, scheduler running.
3. In Admin > Settings the video provider should read *Configured*.
4. **Place a real two-party call** from each client you support (Chrome/Edge/Safari, Android, iOS) before launch.

## What has been tested

| Check | Kind | Result |
|---|---|---|
| Backend: token rules, window, ownership, lifecycle, presence, audit trail, stale closing, no secrets in responses | PHPUnit, real MySQL, provider not contacted | 232 tests pass |
| Responsive layouts on a 393x851 phone viewport; no console errors on main pages | Playwright | pass |
| Flutter: lobby, waiting-room presence, window/disabled states, not-configured state, platform header | Widget tests with a scripted repository (no Agora engine) | pass |
| Flutter: `flutter analyze` clean, 77 core + 51 app tests pass, Android **debug** build succeeds (release build not repeated) | tooling | pass |
| **A real call between two people over Agora** | – | **NOT DONE** (no credentials) |
| **Camera/microphone permission prompts, switching cameras, network drops and backgrounding on a real phone** | – | **NOT DONE** (no device) |
| **iOS build** | – | **NOT DONE** (needs macOS) |

## Known limits

* Presence is derived from join/leave timestamps. A participant whose app or browser dies without leaving still looks
  present until `video:close-stale` ends the session (up to ~15 min after the appointment's end), or they rejoin.
* A user opening the same appointment from two devices at once would collide (the Agora uid is the user id).
* No automatic "no-show": a confirmed appointment nobody joins stays `confirmed` until a person acts.
* The doctor "accept/reject" step is not part of this system: bookings confirm automatically; a doctor can cancel with a
  reason or record a no-show.
