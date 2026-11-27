@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', 'Change appointment time')

@section('content')
    @php
        $start = $a->startsAtLocal();
        $end = $a->endsAtLocal();
        $days = [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
    @endphp
    @unless (request()->ajax())
        <x-page-header :title="'Change time · '.$a->reference" :subtitle="'Times in '.$timezone" />
    @endunless

    <div class="rounded-lg bg-paper p-4 text-sm" data-current-time>
        <p class="font-semibold">{{ $a->patient->name }} with {{ $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name }}</p>
        <p class="mt-1 text-ink-soft">Currently <strong class="text-ink">{{ $start->format('D, j M Y') }}, {{ $start->format('g:i A') }} – {{ $end->format('g:i A T') }}</strong> ({{ $a->duration_minutes }} min) · <x-status-badge :status="$a->status" class="align-middle" /></p>
        @if ($hours->isNotEmpty())
            <p class="mt-2 text-xs text-ink-muted">Doctor's working hours: @foreach ($hours as $day => $slots){{ $days[$day] }} {{ $slots }}{{ ! $loop->last ? ' · ' : '' }}@endforeach</p>
        @endif
    </div>

    @if ($blocker)
        <div class="alert-warn mt-4" role="alert" data-override-blocked><x-icon name="exclamation" class="h-5 w-5 shrink-0" /><p>{{ $blocker[1] }}</p></div>
        <div class="mt-4 flex justify-end"><a data-modal-close href="{{ route('admin.appointments.show', $a) }}" class="btn-secondary">Close</a></div>
    @else
        <form method="POST" action="{{ route('admin.appointments.time.update', $a) }}" class="mt-4 space-y-4" data-once>
            @csrf
            @if ($supportId)<input type="hidden" name="support_request_id" value="{{ $supportId }}">@endif
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="date" type="date" label="New date" :value="$start->format('Y-m-d')" required />
                <x-field name="start_time" type="time" label="Start time" :value="$start->format('H:i')" required />
                <x-field name="end_time" type="time" label="End time" :value="$end->format('H:i')" help="Or leave empty and enter the length below." />
                <x-field name="duration_minutes" type="number" label="Consultation length (minutes)" min="5" max="240" step="5" help="Only used when the end time is empty." />
            </div>
            <x-textarea name="remarks" label="Remarks (kept in the appointment history and sent to both people)" rows="3" maxlength="1000" required help="For example: moved at the patient's request via customer support." />
            @if ($supportId)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="resolve_support" value="1" checked class="h-4 w-4 rounded border-slate-300 text-brand-700"> Mark the support request as resolved</label>
            @endif
            <p class="text-xs text-ink-muted">The change is only applied if the doctor is free for the whole new time and the patient has no overlapping appointment. Both are notified by e-mail and push, and their reminders are recalculated.</p>
            <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.appointments.show', $a) }}" class="btn-secondary">Cancel</a><button class="btn-primary">Change time</button></div>
        </form>
    @endif

    @if ($changes->isNotEmpty())
        <h3 class="eyebrow mt-6">Earlier changes</h3>
        <ul class="mt-2 space-y-1 text-xs text-ink-soft">
            @foreach ($changes as $c)<li>{{ $c->old_starts_at->setTimezone($timezone)->format('j M g:i A') }} → {{ $c->new_starts_at->setTimezone($timezone)->format('j M g:i A') }} · {{ $c->admin?->name }} · {{ $c->remarks }}</li>@endforeach
        </ul>
    @endif
@endsection
