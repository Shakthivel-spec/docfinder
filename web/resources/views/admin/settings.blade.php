@extends('layouts.app')
@section('title', 'Settings')

@section('content')
    @php($s = $settings)
    <x-page-header title="Platform settings" />

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6 lg:col-span-2" data-once>
            @csrf @method('PUT')

            <section class="card-pad space-y-5">
                <h2 class="section-title">General</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field name="timezone" label="Platform timezone" :value="$s['timezone']" required help="IANA name, e.g. Asia/Kolkata. Doctors' weekly hours are in this timezone." />
                    <x-field name="currency" label="Currency" :value="$s['currency']" required maxlength="3" help="3-letter code, e.g. INR." />
                </div>
                <fieldset>
                    <legend class="label">Consultation types enabled</legend>
                    <div class="flex flex-wrap gap-2">
                        @php($sel = old('enabled_modes', $s['enabled_modes']))
                        @foreach ($allModes as $value => $label)
                            <label class="cursor-pointer"><input type="checkbox" name="enabled_modes[]" value="{{ $value }}" class="peer sr-only" @checked(in_array($value, $sel, true))>
                                <span class="inline-flex min-h-[44px] items-center rounded-md border border-slate-300 px-4 text-sm font-medium peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ $label }}</span></label>
                        @endforeach
                    </div>
                    @error('enabled_modes')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>
            </section>

            <section class="card-pad space-y-5">
                <h2 class="section-title">Booking rules</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field name="default_duration_minutes" type="number" label="Default session length (min)" :value="$s['default_duration_minutes']" min="5" required />
                    <x-field name="advance_booking_days" type="number" label="Advance booking window (days)" :value="$s['advance_booking_days']" min="1" required />
                    <x-field name="min_notice_minutes" type="number" label="Minimum notice (minutes)" :value="$s['min_notice_minutes']" min="0" required help="Earliest a patient can book from now. 0 = the next slot that starts after this moment (at 7:40 AM the 8:00 AM slot is offered)." />
                    <x-field name="max_reschedules" type="number" label="Max reschedules per booking" :value="$s['max_reschedules']" min="0" required />
                    <x-field name="cancellation_deadline_hours" type="number" label="Cancellation deadline (hours before)" :value="$s['cancellation_deadline_hours']" min="0" required />
                    <x-field name="reschedule_deadline_hours" type="number" label="Reschedule deadline (hours before)" :value="$s['reschedule_deadline_hours']" min="0" required />
                </div>
            </section>

            <section class="card-pad space-y-5">
                <h2 class="section-title">Video join window</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field name="join_minutes_before" type="number" label="Opens (minutes before start)" :value="$s['join_minutes_before']" min="0" required />
                    <x-field name="join_grace_minutes" type="number" label="Stays open after the end (minutes)" :value="$s['join_grace_minutes']" min="0" required help="10:00-10:30 PM with 10 and 30 opens at 9:50 PM and closes at 11:00 PM. Does not block or free the doctor's calendar." />
                </div>
            </section>

            <section class="card-pad space-y-5">
                <h2 class="section-title">Payments</h2>
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" name="payments_enabled" value="1" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('payments_enabled', $s['payments_enabled']))>
                    <span><strong>Require payment to confirm bookings</strong><br><span class="text-ink-soft">When on, a booking with a fee holds the slot as "Pending payment" until the patient pays online with PhonePe (website and app) or an admin records the payment. Needs the PhonePe credentials in the server .env and a doctor fee above 0.</span></span>
                </label>
                <x-field name="payment_hold_minutes" type="number" label="Payment hold (minutes)" :value="$s['payment_hold_minutes']" min="5" required class="max-w-xs" />
            </section>

            <section class="card-pad space-y-5">
                <h2 class="section-title">Data retention</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field name="retention_notification_logs_days" type="number" label="Keep delivery logs (days)" :value="$s['retention_notification_logs_days']" min="0" required help="0 keeps them forever." />
                    <x-field name="retention_audit_logs_days" type="number" label="Keep audit log (days)" :value="$s['retention_audit_logs_days']" min="0" required help="0 keeps it forever (recommended)." />
                </div>
            </section>

            <div class="flex justify-end"><button class="btn-primary">Save settings</button></div>
        </form>

        <aside class="space-y-4">
            <div class="card-pad">
                <h2 class="section-title">Integrations</h2>
                <ul class="mt-4 space-y-4 text-sm">
                    <li class="flex items-start justify-between gap-3">
                        <div class="min-w-0 break-words"><p class="font-medium">Video ({{ ucfirst($videoProvider) }})</p><p class="text-xs text-ink-muted">AGORA_APP_ID / AGORA_APP_CERTIFICATE in <code>.env</code></p></div>
                        <span class="badge shrink-0 {{ $videoConfigured ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">{{ $videoConfigured ? 'Configured' : 'Pending' }}</span>
                    </li>
                    <li class="flex items-start justify-between gap-3">
                        <div class="min-w-0 break-words"><p class="font-medium">Push (FCM)</p><p class="text-xs text-ink-muted">FCM_ENABLED, FCM_PROJECT_ID, FCM_CREDENTIALS</p></div>
                        <span class="badge {{ $fcmEnabled ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">{{ $fcmEnabled ? 'Enabled' : 'Pending' }}</span>
                    </li>
                    <li class="flex items-start justify-between gap-3">
                        <div><p class="font-medium">Email</p><p class="text-xs text-ink-muted">Mailer: {{ config('mail.default') }}</p></div>
                        <span class="badge {{ config('mail.default') === 'log' ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200' }}">{{ config('mail.default') === 'log' ? 'Log only' : 'Live' }}</span>
                    </li>
                </ul>
                <p class="mt-4 text-xs text-ink-muted">Secrets live in environment variables and are never shown here.</p>
            </div>
        </aside>
    </div>
@endsection
