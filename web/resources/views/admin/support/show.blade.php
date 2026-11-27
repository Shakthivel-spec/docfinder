@extends('layouts.app')
@section('title', 'Support '.$r->reference)

@section('content')
    <x-page-header :title="$r->subject" :subtitle="$r->reference.' · '.$r->requester->name.' ('.$r->requester_role.') · '.$r->categoryLabel()">
        <x-support-status :status="$r->status" />
        <a href="{{ route('admin.support.index') }}" class="btn-secondary btn-sm">All requests</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="space-y-3 xl:col-span-2" aria-label="Conversation" data-support-thread>
            <div class="space-y-3" data-live-messages>
            @foreach ($messages as $m)
                @if ($m->sender_type === 'system')
                    <p class="text-center text-xs text-ink-muted">{{ $m->body }} · {{ $m->created_at->setTimezone($timezone)->format('j M, g:i A') }}</p>
                @else
                    @php($staff = $m->sender_type === 'staff')
                    <div class="flex {{ $staff ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] rounded-2xl px-4 py-3 text-sm {{ $staff ? 'bg-brand-700 text-white' : 'border border-line bg-white text-ink' }}">
                            <p class="text-xs font-semibold {{ $staff ? 'text-white/80' : 'text-ink-muted' }}">{{ $m->sender?->name ?? ($staff ? 'Support' : $r->requester->name) }}</p>
                            <p class="mt-0.5 whitespace-pre-line break-words">{{ $m->body }}</p>
                            <p class="mt-1 text-[0.7rem] {{ $staff ? 'text-white/70' : 'text-ink-muted' }}">{{ $m->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</p>
                        </div>
                    </div>
                @endif
            @endforeach
            </div>

            @if ($r->status !== 'closed' && auth()->user()->hasPermission('appointments.update'))
                <form method="POST" action="{{ route('admin.support.reply', $r->id) }}" class="card-pad space-y-3" data-once>
                    @csrf
                    <x-textarea name="message" label="Reply to the {{ $r->requester_role }}" rows="4" maxlength="2000" required />
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <x-select name="status" label="Then set status" :options="\App\Models\SupportRequest::STATUSES" placeholder="Waiting for user (default)" class="w-56" />
                        <button class="btn-primary">Send reply</button>
                    </div>
                </form>
            @endif
        </section>

        <aside class="space-y-4">
            <section class="card-pad">
                <h2 class="section-title">Appointment</h2>
                @if ($a)
                    <dl class="mt-3 space-y-2 text-sm" data-support-appointment>
                        <div><dt class="text-ink-muted">Reference</dt><dd class="font-mono">{{ $a->reference }}</dd></div>
                        <div><dt class="text-ink-muted">When</dt><dd class="font-medium">{{ $a->startsAtLocal()->format('D, j M Y') }}, {{ $a->startsAtLocal()->format('g:i A') }} – {{ $a->endsAtLocal()->format('g:i A T') }}</dd></div>
                        <div><dt class="text-ink-muted">Patient</dt><dd>{{ $a->patient->name }}</dd></div>
                        <div><dt class="text-ink-muted">Doctor</dt><dd>{{ $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name }}</dd></div>
                        <div><dt class="text-ink-muted">Status</dt><dd><x-status-badge :status="$a->status" /></dd></div>
                    </dl>
                    <div class="mt-4 space-y-2">
                        <a href="{{ route('admin.appointments.show', $a) }}" class="btn-secondary btn-sm w-full">View appointment details</a>
                        @if ($canChangeTime)
                            <a data-modal href="{{ route('admin.appointments.time.edit', ['appointment' => $a, 'support' => $r->id]) }}" class="btn-primary btn-sm w-full" data-change-time>Change date / time</a>
                        @endif
                        @if ($canCancel)
                            <x-confirm-form :action="route('admin.appointments.cancel', $a)" title="Cancel this appointment?" message="Both participants are notified and the slot is released." confirm="Cancel appointment" reason="Reason" :reason-required="true" trigger="Cancel appointment" trigger-class="btn-secondary btn-sm w-full !text-rose-700" />
                        @endif
                    </div>
                @else
                    <p class="mt-2 text-sm text-ink-soft">Not about a specific appointment.</p>
                @endif
            </section>

            @if (auth()->user()->hasPermission('appointments.update'))
                <section class="card-pad space-y-4">
                    <h2 class="section-title">Handle request</h2>
                    <form method="POST" action="{{ route('admin.support.status', $r->id) }}" class="space-y-2" data-once>@csrf
                        <x-select name="status" label="Status" :options="\App\Models\SupportRequest::STATUSES" :value="$r->status" />
                        <x-field name="note" label="Note (shown in the conversation)" maxlength="500" />
                        <button class="btn-secondary w-full">Change status</button>
                    </form>
                    <form method="POST" action="{{ route('admin.support.assign', $r->id) }}" class="space-y-2" data-once>@csrf
                        <x-select name="assignee_id" label="Assigned to" :options="$assignable->pluck('name', 'id')->all()" :value="$r->assigned_to" placeholder="Unassigned" />
                        <button class="btn-secondary w-full">Assign</button>
                    </form>
                </section>
            @endif

            <section class="card-pad text-sm">
                <h2 class="section-title">Requester</h2>
                <p class="mt-2 font-medium">{{ $r->requester->name }}</p>
                <p class="text-ink-soft">{{ $r->requester->email }}</p>
            </section>
        </aside>
    </div>
    @include('partials.live-thread')
@endsection
