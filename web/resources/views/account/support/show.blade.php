@extends('layouts.app')
@section('title', 'Support '.$r->reference)

@section('content')
    @php($a = $r->appointment)
    <x-page-header :title="$r->subject" :subtitle="$r->reference.' · '.$r->categoryLabel()">
        <x-support-status :status="$r->status" />
        <a href="{{ route($area.'.support.index') }}" class="btn-secondary btn-sm">All requests</a>
    </x-page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="space-y-3 lg:col-span-2" aria-label="Conversation" data-support-thread>
            <div class="space-y-3" data-live-messages>
            @foreach ($messages as $m)
                @php($mine = $m->sender_type === 'requester')
                @if ($m->sender_type === 'system')
                    <p class="text-center text-xs text-ink-muted">{{ $m->body }} · {{ $m->created_at->setTimezone($timezone)->format('j M, g:i A') }}</p>
                @else
                    <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] rounded-2xl px-4 py-3 text-sm {{ $mine ? 'bg-brand-700 text-white' : 'border border-line bg-white text-ink' }}">
                            <p class="text-xs font-semibold {{ $mine ? 'text-white/80' : 'text-ink-muted' }}">{{ $mine ? 'You' : 'Doctor Around Support' }}</p>
                            <p class="mt-0.5 whitespace-pre-line break-words">{{ $m->body }}</p>
                            <p class="mt-1 text-[0.7rem] {{ $mine ? 'text-white/70' : 'text-ink-muted' }}">{{ $m->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</p>
                        </div>
                    </div>
                @endif
            @endforeach
            </div>

            @if ($r->status === 'closed')
                <p class="rounded-lg bg-paper p-3 text-center text-sm text-ink-soft">This request is closed. <a class="font-medium text-brand-700 hover:underline" href="{{ route($area.'.support.create', ['appointment' => $r->appointment_id]) }}">Start a new request</a> if you still need help.</p>
            @else
                <form method="POST" action="{{ route($area.'.support.message', $r->id) }}" class="card-pad space-y-3" data-once>
                    @csrf
                    <x-textarea name="message" label="{{ $r->status === 'resolved' ? 'Still need help? Reply to reopen this request' : 'Reply' }}" rows="3" maxlength="2000" required />
                    <div class="flex justify-end"><button class="btn-primary">Send</button></div>
                </form>
            @endif
        </section>

        <aside class="space-y-4">
            <section class="card-pad">
                <h2 class="section-title">Appointment</h2>
                @if ($a)
                    <dl class="mt-3 space-y-2 text-sm">
                        <div><dt class="text-ink-muted">Reference</dt><dd class="font-mono">{{ $a->reference }}</dd></div>
                        <div><dt class="text-ink-muted">When</dt><dd class="font-medium">{{ $a->startsAtLocal()->format('D, j M Y') }}, {{ $a->startsAtLocal()->format('g:i A') }} – {{ $a->endsAtLocal()->format('g:i A T') }}</dd></div>
                        <div><dt class="text-ink-muted">{{ $area === 'doctor' ? 'Patient' : 'Doctor' }}</dt><dd>{{ $area === 'doctor' ? $a->patient->name : ($a->doctor->doctorProfile?->displayName() ?? $a->doctor->name) }}</dd></div>
                        <div><dt class="text-ink-muted">Status</dt><dd><x-status-badge :status="$a->status" /></dd></div>
                    </dl>
                    <a href="{{ route($area.'.appointments.show', $a->id) }}" class="btn-secondary btn-sm mt-4 w-full">Open appointment</a>
                @else
                    <p class="mt-2 text-sm text-ink-soft">This request is not about a specific appointment.</p>
                @endif
            </section>
            <section class="card-pad text-sm text-ink-soft">
                <p>We reply here and by notification{{ $area === 'patient' ? ' and e-mail' : '' }}. You can keep writing in this conversation until it is closed.</p>
            </section>
        </aside>
    </div>
    @include('partials.live-thread')
@endsection
