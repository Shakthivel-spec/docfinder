@extends('layouts.app')
@section('title', 'Appointment '.$a->reference)

@section('content')
    @php
        $doctorName = $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name;
        $live = in_array($a->status, [\App\Enums\AppointmentStatus::Confirmed, \App\Enums\AppointmentStatus::InProgress], true);
    @endphp
    <x-page-header :title="$doctorName" :subtitle="$a->startsAtLocal()->format('l, j F Y').' · '.$a->startsAtLocal()->format('g:i A').' – '.$a->endsAtLocal()->format('g:i A T')">
        <x-status-badge :status="$a->status" />
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card-pad space-y-3 lg:col-span-2">
            <h2 class="section-title">Consultation</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-ink-muted">When</dt><dd class="font-medium text-ink" data-appointment-time>{{ $a->startsAtLocal()->format('D, j M Y, g:i A') }} – {{ $a->endsAtLocal()->format('g:i A') }} ({{ $timezone }})</dd></div>
                <div><dt class="text-ink-muted">Reference</dt><dd class="font-mono">{{ $a->reference }}</dd></div>
                <div><dt class="text-ink-muted">Doctor</dt><dd>{{ $doctorName }}{{ $a->specialty ? ' · '.$a->specialty->name : '' }}</dd></div>
                <div><dt class="text-ink-muted">Type</dt><dd>{{ $a->mode->label() }} · {{ $a->duration_minutes }} min</dd></div>
                <div><dt class="text-ink-muted">Fee</dt><dd>{{ $a->fee_amount ? $a->currency.' '.number_format($a->fee_amount) : 'Free' }} · {{ $a->payment_status->label() }}</dd></div>
                @if ($a->time_override_count)<div><dt class="text-ink-muted">Time</dt><dd>Moved by our support team</dd></div>@endif
            </dl>
            @if ($a->cancellation_reason)<p class="text-sm text-rose-700">Cancelled: {{ $a->cancellation_reason }}</p>@endif
        </section>

        <aside class="space-y-4">
            @if ($join)
                <section class="card-pad" data-checkin-card>
                    <h2 class="section-title">Video consultation</h2>
                    <p class="mt-2 text-sm text-ink-soft">The room opens at {{ $window['opens_at']->setTimezone($timezone)->format('g:i A') }} and closes at {{ $window['closes_at']->setTimezone($timezone)->format('g:i A') }}.</p>
                    <dl class="mt-3 space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-soft">You</dt><dd class="font-medium">{{ $join['checked_in'] ? 'Checked in' : 'Not checked in' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">Doctor</dt><dd class="font-medium">{{ $join['doctor_checked_in_at'] ? 'Checked in' : 'Not yet' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">Call</dt><dd class="font-medium">{{ $join['session_status'] ? ucfirst($join['session_status']) : 'Not started' }}</dd></div>
                    </dl>
                    @if ($join['can_check_in'])
                        <form method="POST" action="{{ route('patient.appointments.check-in', $a->id) }}" class="mt-4" data-once>@csrf<button class="btn-primary w-full">Check in and join</button></form>
                    @elseif ($join['checked_in'] && $live && $join['can_join'])
                        <p class="mt-3 rounded-lg bg-brand-50 p-3 text-sm text-brand-800">Open the {{ config('app.name') }} app and tap <strong>Join consultation</strong> to start the video call.</p>
                    @elseif ($live && $join['check_in_reason'])
                        <p class="mt-3 text-sm text-ink-soft" data-checkin-reason>{{ $join['check_in_reason'] }}</p>
                    @endif
                </section>
            @endif

            <section class="card-pad space-y-3">
                <h2 class="section-title">Need to change something?</h2>
                @if ($supportOpen)
                    <a href="{{ route('patient.support.show', $supportOpen->id) }}" class="btn-secondary w-full" data-support-link><x-icon name="message-square" class="h-4 w-4" /> Open your support request</a>
                @else
                    <a href="{{ route('patient.support.create', ['appointment' => $a->id]) }}" class="btn-secondary w-full" data-support-link><x-icon name="message-square" class="h-4 w-4" /> Contact support about this appointment</a>
                @endif

                @if ($live)
                    @if (! $rescheduleBlocker)
                        <a href="{{ route('patient.appointments.reschedule', $a->id) }}" class="btn-secondary w-full">Reschedule appointment</a>
                    @else
                        <p class="text-xs text-ink-muted">{{ $rescheduleBlocker[1] }} <a class="font-medium text-brand-700 hover:underline" href="{{ route('patient.support.create', ['appointment' => $a->id, 'category' => 'reschedule']) }}">Ask support</a></p>
                    @endif
                    @if (! $cancelBlocker)
                        <x-confirm-form :action="route('patient.appointments.cancel', $a->id)" title="Cancel this appointment?" message="The doctor is notified. This cannot be undone." reason="Reason (optional)" confirm="Cancel appointment" trigger="Cancel appointment" trigger-class="btn-secondary w-full !text-rose-600" />
                    @else
                        <p class="text-xs text-ink-muted">{{ $cancelBlocker[1] }} <a class="font-medium text-brand-700 hover:underline" href="{{ route('patient.support.create', ['appointment' => $a->id, 'category' => 'cancellation']) }}">Ask support</a></p>
                    @endif
                @endif
            </section>
        </aside>
    </div>
@endsection
