# Browser tests (Playwright)

End-to-end checks in real Chrome of the public website (landing page, carousel, doctor search, real-slot booking, patient sign-in/registration), the admin console, and layouts at nine viewport sizes (1920x1080 down to 360x800). Doctors use the mobile app, so there is no web doctor flow, and video calls (mobile app) are not covered.

## What is real

Everything runs against the real app and a real (separate) test database. There is no video provider involved: calls happen in the mobile app and are not covered by these tests.

## Run

The tests need a **separate** database (they book appointments and change state). Never point them at production.

```powershell
# 1. A test database, seeded with a known password
mysql -uroot -e "CREATE DATABASE doctorapp_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
$env:DB_DATABASE="doctorapp_e2e"; $env:DEV_SEED_PASSWORD="E2e-Password-123!"
php artisan migrate:fresh --seed --force

# 2. Serve it
$env:APP_URL="http://127.0.0.1:8001"; $env:SESSION_DRIVER="file"; $env:CACHE_STORE="file"
php -S 127.0.0.1:8001 -t public

# 3. Build assets once (npm run build), then, from web/e2e
npm install            # skips browser download if PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1: tests use the installed Chrome
npx playwright test    # both projects; add --project=desktop or --project=mobile
```

Environment: `E2E_BASE_URL` (default `http://127.0.0.1:8001`), `E2E_PASSWORD`.


Each run adds one "Walk In Patient" through the admin form; reseed (`migrate:fresh --seed`) for a clean slate.
