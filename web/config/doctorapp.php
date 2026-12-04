<?php

/*
|--------------------------------------------------------------------------
| Engal Doctor platform configuration
|--------------------------------------------------------------------------
| Values under "defaults" are the factory settings for the admin-editable
| platform settings (stored in the `settings` table). Everything else is
| deployment configuration driven by environment variables.
*/

return [

    'defaults' => [
        // Timezone in which doctors' weekly hours are expressed and in which
        // "a day" is defined for slot generation. All timestamps are stored in UTC.
        'timezone' => env('DOCTORAPP_TIMEZONE', 'Asia/Kolkata'),
        'currency' => env('DOCTORAPP_CURRENCY', 'INR'),

        // Booking rules
        'default_duration_minutes' => 30,
        'advance_booking_days' => 30,       // how far ahead a patient can book
        'min_notice_minutes' => 0,          // earliest bookable time from now (0 = the next slot after this moment, e.g. 8:00 at 7:40)
        'cancellation_deadline_hours' => 24, // patient may cancel until N hours before start
        'reschedule_deadline_hours' => 24,
        'max_reschedules' => 2,

        // Video room: opens this many minutes before the start and closes this many minutes AFTER the booked end (one rule
        // everywhere: API, app, e-mail, push). 10:00-10:30 PM -> opens 9:50 PM, closes 11:00 PM. The grace only keeps the ROOM open for
        // an overrunning call or a reconnect; it never frees or blocks the doctor's calendar.
        'join_minutes_before' => 10,
        'join_grace_minutes' => 30,

        // Modes the administrator has enabled platform-wide
        'enabled_modes' => ['video'],

        // Payments are not enabled in this build; appointments are "not_required".
        'payments_enabled' => false,
        'payment_hold_minutes' => 15,       // reservation lifetime while payment is pending

        // Data retention (days). 0 = keep indefinitely. Enforced by `retention:prune`.
        'retention_notification_logs_days' => 90,
        'retention_audit_logs_days' => 0,
    ],

    // Where the mobile app can be installed. Empty = the landing page says "coming soon" instead of linking nowhere.
    'app' => [
        'android_url' => env('APP_ANDROID_URL'),
        'ios_url' => env('APP_IOS_URL'),
    ],

    // Public contact details for the landing page and footer. Each line is shown only when it is configured.
    'contact' => [
        'email' => env('CONTACT_EMAIL'),
        'phone' => env('CONTACT_PHONE'),
        'address' => env('CONTACT_ADDRESS'),
    ],

    // Named in the Privacy Policy and Terms (shown only when set). Fill these before publishing the app.
    'legal' => [
        'company' => env('LEGAL_COMPANY_NAME'),              // the legal entity that operates the service
        'grievance_name' => env('LEGAL_GRIEVANCE_OFFICER'),   // Grievance Officer (IT Rules / DPDP Act)
        'grievance_email' => env('LEGAL_GRIEVANCE_EMAIL'),
        'jurisdiction' => env('LEGAL_JURISDICTION', 'India'), // courts that hear disputes, e.g. Chennai, India
        'updated' => '4 December 2026',
    ],

    // Patient quotes for the landing page. Empty on purpose: add only real quotes the patient agreed to publish
    // (each: ['quote' => '...', 'name' => 'Anitha R.']). The section is hidden while this list is empty.
    'testimonials' => [],

    'video' => [
        'provider' => env('VIDEO_PROVIDER', 'agora'),
        'token_ttl_seconds' => (int) env('VIDEO_TOKEN_TTL', 3600),

        'agora' => [
            'app_id' => env('AGORA_APP_ID'),
            'app_certificate' => env('AGORA_APP_CERTIFICATE'),
        ],
    ],

    // Operational alerts to the platform administrators (`monitor:alerts`, every 10 minutes). Each fires at most once an hour.
    'alerts' => [
        'errors_per_hour' => (int) env('ALERT_ERRORS_PER_HOUR', 20),
        'payment_failures_per_hour' => (int) env('ALERT_PAYMENT_FAILURES_PER_HOUR', 5),
        'notification_failures_per_hour' => (int) env('ALERT_NOTIFICATION_FAILURES_PER_HOUR', 25),
        'stuck_payment_minutes' => (int) env('ALERT_STUCK_PAYMENT_MINUTES', 60),
        'failed_jobs' => (int) env('ALERT_FAILED_JOBS', 10),
        'scheduler_stale_minutes' => (int) env('ALERT_SCHEDULER_STALE_MINUTES', 10),
    ],

    // Two-step verification (authenticator app) is optional for every staff account. Set this to make it mandatory for
    // platform super admins: they are sent to set it up before they can use the console, and the API refuses them until they have.
    'mfa' => [
        'enforce_super_admins' => (bool) env('MFA_ENFORCE_SUPER_ADMINS', false),
    ],

    // PhonePe Standard Checkout (PG v2). Every value comes from the environment; nothing is hard-coded and none of the
    // secrets is ever sent to the mobile app or a browser. See docs/INTEGRATIONS.md.
    'phonepe' => [
        // sandbox | production
        'env' => env('PHONEPE_ENV', 'sandbox'),
        'client_id' => env('PHONEPE_CLIENT_ID'),
        'client_secret' => env('PHONEPE_CLIENT_SECRET'),
        'client_version' => env('PHONEPE_CLIENT_VERSION'),
        // Public merchant id: the mobile SDK needs it to start a checkout.
        'merchant_id' => env('PHONEPE_MERCHANT_ID'),
        // Credentials YOU choose when creating the webhook in the PhonePe dashboard (Developer Settings > Webhook).
        'webhook_username' => env('PHONEPE_WEBHOOK_USERNAME'),
        'webhook_password' => env('PHONEPE_WEBHOOK_PASSWORD'),
        // Where the browser lands after web checkout. Status is NEVER read from this redirect.
        'web_redirect_url' => env('PHONEPE_WEB_REDIRECT_URL'),
        // Optional: only accept webhook calls from these addresses (comma-separated IPs or CIDR ranges, as published by PhonePe).
        // Empty = rely on the credentials alone. Behind a proxy or load balancer, make sure TRUSTED_PROXIES is set so the real caller IP is seen.
        'webhook_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('PHONEPE_WEBHOOK_IPS', ''))))),
        'timeout_seconds' => 15,
    ],
    'fcm' => [
        'enabled' => (bool) env('FCM_ENABLED', false),
        'project_id' => env('FCM_PROJECT_ID'),
        // Firebase service-account JSON (keep outside the web root). An absolute path, or one relative to the app folder
        // (e.g. storage/app/private/firebase/key.json), which suits hosting panels where the full server path is unknown.
        'credentials' => (function () {
            $p = (string) env('FCM_CREDENTIALS', '');

            return $p === '' || preg_match('#^([A-Za-z]:[\\\\/]|/)#', $p) ? $p : base_path($p);
        })(),
        'retry_sleep_ms' => (int) env('FCM_RETRY_SLEEP_MS', 300),
    ],

    // Shown in the developer panel. Set APP_VERSION / APP_COMMIT from your deploy script.
    'release' => [
        'version' => env('APP_VERSION', '1.0.0'),
        'commit' => env('APP_COMMIT'),
    ],

    // Deep-link scheme the mobile app registers (Android intent filter / iOS URL type): social sign-in hands the app back to it.
    'app_scheme' => env('APP_DEEP_LINK_SCHEME', 'doctorapp'),

    'mail_notifications_enabled' => (bool) env('NOTIFY_MAIL_ENABLED', true),
    // The 30-minute, 10-minute and start-time reminders are e-mailed as well as pushed (set false to send them as push + in-app only).
    'reminder_mail_enabled' => (bool) env('NOTIFY_REMINDER_MAIL', true),

    'invitation_ttl_hours' => 72,
];
