@extends('layouts.app')
@section('title', 'Appointment '.$a->reference)

@section('content')
    @php
        use App\Enums\AppointmentStatus as S;
        $profile = $a->patient->customerProfile;
        $age = $profile?->date_of_birth ? $profile->date_of_birth->age : null;
        $canOutcome = in_array($a->status, [S::Confirmed, S::InProgress], true);
    @endphp
    <x-page-header :title="$a->patient->name">
        <x-status-badge :status="$a->status" />
        @if ($note)<a href="{{ route('doctor.reports.show', $note->id) }}" class="btn-secondary btn-sm">View notes</a>@endif
        @if (! $notesBlocker || $note)<a href="{{ route('doctor.notes.edit', $a->id) }}" class="btn-primary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> {{ $note ? 'Edit notes' : 'Write notes' }}</a>@endif
    </x-page-header>

    @if ($snapshot)
        <div class="alert-warn mb-5" role="alert"><x-icon name="clock" class="h-5 w-5 shrink-0" />
            <div class="min-w-0 flex-1">
                <p><strong>This consultation is {{ $snapshot['minutes_over'] }} min over its booked time.</strong>
                @if ($snapshot['next']) Next: {{ $snapshot['next']['patient_name'] }} ({{ $snapshot['next']['waiting'] ? 'waiting now' : 'not in the room yet' }}, {{ $snapshot['next']['minutes_until_start'] >= 0 ? 'due in '.$snapshot['next']['minutes_until_start'].' min' : 'was due '.(-$snapshot['next']['minutes_until_start']).' min ago' }}).@else Nobody is booked after this.@endif</p>
                <form method="POST" action="{{ route('doctor.appointments.continue', $a->id) }}" class="mt-2 flex flex-wrap items-center gap-2" data-once>@csrf
                    <label for="extra" class="text-sm">Continue for about</label>
                    <select id="extra" name="extra_minutes" class="input !w-auto !py-1">@foreach ([5, 10, 15, 20, 30] as $m)<option value="{{ $m }}">{{ $m }} min</option>@endforeach</select>
                    <button class="btn-secondary btn-sm">Tell the next patient</button>
                </form>
                <p class="mt-1 text-xs text-ink-soft">Or complete it below. Moving the next patient to another time is done in the app.</p>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card-pad space-y-3 lg:col-span-2">
            <h2 class="section-title">Consultation</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-ink-muted">When</dt><dd class="font-medium text-ink">{{ $a->startsAtLocal()->format('D, j M Y, g:i A') }} – {{ $a->endsAtLocal()->format('g:i A') }} ({{ $timezone }})</dd></div>
                <div><dt class="text-ink-muted">Reference</dt><dd class="font-mono">{{ $a->reference }}</dd></div>
                <div><dt class="text-ink-muted">Type</dt><dd>{{ $a->mode->label() }} · {{ $a->duration_minutes }} min</dd></div>
                <div><dt class="text-ink-muted">Fee</dt><dd>{{ $a->fee_amount ? $a->currency.' '.number_format($a->fee_amount) : 'Free' }} · {{ $a->payment_status->label() }}</dd></div>
                <div><dt class="text-ink-muted">Patient</dt><dd>{{ $a->patient->name }}{{ $age ? ', '.$age.' yrs' : '' }}{{ $profile?->gender ? ' · '.ucfirst(str_replace('_', ' ', $profile->gender)) : '' }}</dd></div>
                <div><dt class="text-ink-muted">Earlier visits with you</dt><dd>{{ $visits }}</dd></div>
            </dl>
            @if ($a->patient_note)
                <div class="rounded-lg bg-paper p-3 text-sm"><p class="text-xs font-semibold text-ink-muted">Note from the patient</p><p class="mt-1 whitespace-pre-line">{{ $a->patient_note }}</p></div>
            @endif
            @if ($a->session_note || $a->outcome)
                <div class="rounded-lg bg-paper p-3 text-sm"><p class="text-xs font-semibold text-ink-muted">Outcome: {{ $a->outcome?->label() ?? '—' }}</p>@if ($a->session_note)<p class="mt-1 whitespace-pre-line">{{ $a->session_note }}</p>@endif @if ($a->no_show_reason)<p class="mt-1">Reason: {{ $a->no_show_reason }}</p>@endif</div>
            @endif
            @if ($a->cancellation_reason)<p class="text-sm text-rose-700">Cancelled: {{ $a->cancellation_reason }}</p>@endif
        </section>

        <aside class="space-y-4">
            <section class="card-pad">
                <h2 class="section-title">Video consultation</h2>
                <p class="mt-2 text-sm text-ink-soft">Join in the {{ config('app.name') }} app. The room opens at {{ $window['opens_at']->setTimezone($timezone)->format('g:i A') }} and closes at {{ $window['closes_at']->setTimezone($timezone)->format('g:i A') }}.</p>
                <p class="mt-2 text-sm">Call status: <strong>{{ $a->videoSession ? ucfirst($a->videoSession->status->value) : 'Not started' }}</strong></p>
                @if ($join)
                    <dl class="mt-3 space-y-1.5 text-sm" data-checkin-card>
                        <div class="flex justify-between"><dt class="text-ink-soft">You</dt><dd class="font-medium">{{ $join['checked_in'] ? 'Checked in' : 'Not checked in' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">Patient</dt><dd class="font-medium">{{ $join['patient_checked_in_at'] ? 'Checked in' : 'Not yet' }}</dd></div>
                    </dl>
                    @if ($join['can_check_in'])
                        <form method="POST" action="{{ route('doctor.appointments.check-in', $a->id) }}" class="mt-3" data-once>@csrf<button class="btn-primary w-full">Check in and join</button></form>
                    @elseif ($join['checked_in'] && $join['can_join'])
                        <p class="mt-3 rounded-lg bg-brand-50 p-3 text-sm text-brand-800">Open the {{ config('app.name') }} app and tap <strong>Join consultation</strong> to start the video call.</p>
                    @elseif ($canOutcome && $join['check_in_reason'])
                        <p class="mt-3 text-sm text-ink-soft" data-checkin-reason>{{ $join['check_in_reason'] }}</p>
                    @endif
                @endif
            </section>

            <section class="card-pad">
                <h2 class="section-title">Need help with this appointment?</h2>
                <p class="mt-2 text-sm text-ink-soft">Ask our support team to change the time or cancel on your behalf.</p>
                <a href="{{ $supportOpen ? route('doctor.support.show', $supportOpen->id) : route('doctor.support.create', ['appointment' => $a->id]) }}" class="btn-secondary btn-sm mt-3 w-full" data-support-link><x-icon name="message-square" class="h-4 w-4" /> {{ $supportOpen ? 'Open your support request' : 'Contact support' }}</a>
            </section>

            @if ($canOutcome)
                <section class="card-pad" x-data="{ o: 'completed' }">
                    <h2 class="section-title">Record the outcome</h2>
                    <form method="POST" action="{{ route('doctor.appointments.outcome', $a->id) }}" class="mt-3 space-y-3" data-once>@csrf
                        <x-select name="outcome" label="Outcome" required :options="collect(\App\Enums\SessionOutcome::cases())->mapWithKeys(fn ($o) => [$o->value => $o->label()])->all()" value="completed" x-model="o" />
                        <div x-show="o === 'no_show'" x-cloak><x-field name="no_show_reason" label="Reason for the no-show" /></div>
                        <x-textarea name="note" label="Session note (private to you and the hospital)" rows="3" maxlength="2000" />
                        <button class="btn-primary w-full">Save outcome</button>
                    </form>
                </section>
            @endif

            @if ($canCancel)
                <x-confirm-form :action="route('doctor.appointments.cancel', $a->id)" title="Cancel this appointment?" message="The patient is notified. This cannot be undone." reason="Reason (shown to the patient)" :reason-required="true" confirm="Cancel appointment" trigger="Cancel appointment" trigger-class="btn-secondary btn-sm w-full !text-rose-600" />
            @endif
        </aside>
    </div>
@endsection
