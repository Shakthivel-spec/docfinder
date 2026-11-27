@extends('layouts.app')
@section('title', 'Appointment '.$appointment->reference)

@section('content')
    @php
        $a = $appointment;
        $start = $a->startsAtLocal();
        $end = $a->endsAtLocal();
        $tz = $start->timezone;
        $session = $a->videoSession;
        $fmt = fn ($d) => $d?->setTimezone($tz)->format('j M Y, g:i A');
        $trail = $session?->events->sortByDesc('id')->take(8) ?? collect();
    @endphp

    <x-page-header :title="$a->reference" :subtitle="'Appointment details · '.$start->format('l, j F Y').' · '.$start->format('g:i A').' – '.$end->format('g:i A T')" class="[&_h1]:font-mono">
        <x-status-badge :status="$a->status" />
        <x-status-badge :status="$a->payment_status" />
    </x-page-header>

    <div class="grid gap-5 xl:grid-cols-12">
        {{-- Main column --}}
        <div class="space-y-5 xl:col-span-8">
            <div class="grid gap-5 lg:grid-cols-5">
                <section class="card-pad lg:col-span-3" aria-labelledby="overview-title">
                    <div class="flex items-center gap-3">
                        <span class="icon-tile"><x-icon name="video" class="h-5 w-5" /></span>
                        <h2 id="overview-title" class="section-title">Consultation overview</h2>
                    </div>
                    <dl class="mt-5 grid gap-x-6 gap-y-5 text-sm sm:grid-cols-2">
                        <div><dt class="eyebrow">Reference</dt><dd class="mt-1 font-mono font-semibold">{{ $a->reference }}</dd></div>
                        <div><dt class="eyebrow">Date and time</dt><dd class="mt-1 font-semibold tnum">{{ $start->format('D, j M Y') }}<br><span class="font-normal text-ink-soft">{{ $start->format('g:i A') }} – {{ $end->format('g:i A T') }}</span></dd></div>
                        <div><dt class="eyebrow">Consultation type</dt><dd class="mt-1 font-semibold">{{ $a->mode->label() }}</dd></div>
                        <div><dt class="eyebrow">Duration</dt><dd class="mt-1 font-semibold tnum">{{ $a->duration_minutes }} minutes</dd></div>
                        <div><dt class="eyebrow">Check-in</dt><dd class="mt-1 text-sm font-semibold" data-checkin-state>Patient: {{ $a->patient_checked_in_at ? $fmt($a->patient_checked_in_at) : '—' }}<br>Doctor: {{ $a->doctor_checked_in_at ? $fmt($a->doctor_checked_in_at) : '—' }}</dd></div>
                        @if ($a->time_override_count)<div><dt class="eyebrow">Time overrides</dt><dd class="mt-1 font-semibold">{{ $a->time_override_count }}</dd></div>@endif
                        @if ($a->reschedule_count)
                            <div class="sm:col-span-2"><dt class="eyebrow">Reschedules</dt><dd class="mt-1 font-semibold">{{ $a->reschedule_count }}@if ($a->rescheduled_from_id) · <a class="text-brand-700 hover:underline" href="{{ route('admin.appointments.show', $a->rescheduled_from_id) }}">previous booking</a>@endif</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="card-pad lg:col-span-2" aria-labelledby="people-title">
                    <h2 id="people-title" class="section-title">Participants</h2>
                    <div class="mt-4 space-y-4">
                        <a href="{{ route('admin.patients.show', $a->patient) }}" class="group flex items-center gap-3 rounded-md p-1 transition hover:bg-paper">
                            <x-avatar :name="$a->patient->name" size="h-12 w-12 text-base" />
                            <span class="min-w-0"><span class="eyebrow block">Patient</span><span class="block truncate font-semibold group-hover:text-brand-700">{{ $a->patient->name }}</span></span>
                        </a>
                        <a href="{{ route('admin.doctors.show', $a->doctor) }}" class="group flex items-center gap-3 rounded-md p-1 transition hover:bg-paper">
                            <x-avatar :name="$a->doctor->name" size="h-12 w-12 text-base" />
                            <span class="min-w-0"><span class="eyebrow block">Doctor</span><span class="block truncate font-semibold group-hover:text-brand-700">{{ $a->doctor->name }}</span></span>
                        </a>
                    </div>
                </section>
            </div>

            {{-- Key facts --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                @foreach ([
                    ['stethoscope', 'Specialty', $a->specialty?->name ?? '—'],
                    ['wallet', 'Fee (snapshot)', $a->currency.' '.number_format($a->fee_amount)],
                    ['calendar-check', 'Booked on', $fmt($a->created_at)],
                ] as $i => [$icon, $label, $value])
                    <div class="card flex items-center gap-3 p-4">
                        <span class="icon-tile"><x-icon :name="$icon" class="h-5 w-5" /></span>
                        <div class="min-w-0"><p class="text-caption text-ink-muted">{{ $label }}</p><p class="truncate text-sm font-semibold tnum" title="{{ $value }}">{{ $value }}</p></div>
                    </div>
                @endforeach
            </div>

            {{-- Notes, outcome, cancellation --}}
            @if ($a->patient_note || $a->outcome || $a->cancellation_reason)
                <section class="space-y-3" aria-label="Notes and outcome">
                    @if ($a->cancellation_reason)
                        <div class="flex gap-3 rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
                            <x-icon name="circle-x" class="h-5 w-5 shrink-0" />
                            <div><p class="font-semibold">Cancelled{{ $a->cancelled_at ? ' · '.$fmt($a->cancelled_at) : '' }}</p><p class="mt-0.5">{{ $a->cancellation_reason }}</p></div>
                        </div>
                    @endif
                    @if ($a->outcome)
                        <div class="flex gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                            <x-icon name="circle-check" class="h-5 w-5 shrink-0" />
                            <div><p class="font-semibold">Outcome: {{ $a->outcome->label() }}</p>@if ($a->no_show_reason)<p class="mt-0.5">Reason: {{ $a->no_show_reason }}</p>@endif</div>
                        </div>
                    @endif
                    @if ($a->patient_note)
                        <div class="flex gap-3 rounded-lg border border-slate-200 bg-white p-4 text-sm">
                            <x-icon name="document" class="h-5 w-5 shrink-0 text-brand-700" />
                            <div><p class="font-semibold">Patient note</p><p class="mt-0.5 whitespace-pre-line text-ink-soft">{{ $a->patient_note }}</p></div>
                        </div>
                    @endif
                </section>
            @endif

            @if ($a->timeChanges->isNotEmpty())
                <section class="card-pad" aria-labelledby="changes-title" data-time-changes>
                    <h2 id="changes-title" class="section-title">Time changes by support</h2>
                    <ol class="mt-4 space-y-4 text-sm">
                        @foreach ($a->timeChanges->sortByDesc('id') as $c)
                            <li>
                                <p class="font-medium tnum">{{ $c->old_starts_at->setTimezone($tz)->format('D j M, g:i A') }} – {{ $c->old_ends_at->setTimezone($tz)->format('g:i A') }} <span class="text-ink-muted">→</span> {{ $c->new_starts_at->setTimezone($tz)->format('D j M, g:i A') }} – {{ $c->new_ends_at->setTimezone($tz)->format('g:i A T') }}</p>
                                <p class="text-ink-soft">{{ $c->remarks }}</p>
                                <p class="text-xs text-ink-muted">{{ $c->admin?->name ?? 'Admin' }} · {{ $fmt($c->created_at) }}@if ($c->support_request_id) · <a class="text-brand-700 hover:underline" href="{{ route('admin.support.show', $c->support_request_id) }}">support request</a>@endif</p>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($a->reminders->isNotEmpty() || $deliveries->isNotEmpty())
                <section class="card-pad" aria-labelledby="rem-title" data-reminders>
                    <h2 id="rem-title" class="section-title">Reminders and delivery</h2>
                    @if ($a->reminders->isNotEmpty())
                        <div class="table-wrap mt-3"><table class="table"><thead><tr><th>Reminder</th><th>Due</th><th>Status</th><th>Tries</th><th>Detail</th></tr></thead><tbody class="divide-y divide-slate-100">
                            @foreach ($a->reminders as $r)
                                <tr><td>{{ ['reminder_30m' => '30 minutes before', 'reminder_10m' => '10 minutes before', 'reminder_start' => 'At the start'][$r->kind] ?? $r->kind }}</td>
                                    <td class="tnum whitespace-nowrap">{{ $r->scheduled_for->setTimezone($tz)->format('j M, g:i A') }}</td>
                                    <td><span class="badge {{ ['sent' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'failed' => 'bg-rose-50 text-rose-700 ring-rose-200', 'cancelled' => 'bg-slate-50 text-slate-600 ring-slate-200', 'queued' => 'bg-amber-50 text-amber-700 ring-amber-200'][$r->status] ?? 'bg-sky-50 text-sky-700 ring-sky-200' }}">{{ ucfirst($r->status) }}</span></td>
                                    <td>{{ $r->attempts }}</td>
                                    <td class="text-xs text-ink-soft">{{ $r->last_error ?? ($r->cancel_reason ? str_replace('_', ' ', $r->cancel_reason) : ($r->sent_at ? 'Sent '.$r->sent_at->setTimezone($tz)->format('g:i A') : '')) }}</td></tr>
                            @endforeach
                        </tbody></table></div>
                    @endif
                    @if ($deliveries->isNotEmpty())
                        <h3 class="eyebrow mt-5">Delivery log</h3>
                        <ul class="mt-2 space-y-1.5 text-sm">
                            @foreach ($deliveries as $d)
                                <li class="flex flex-wrap items-center justify-between gap-2"><span>{{ $d->user?->name ?? 'Unknown' }} · {{ $d->channel === 'database' ? 'in-app' : ($d->channel === 'fcm' ? 'push' : $d->channel) }} · <span class="text-ink-muted">{{ str_replace('AppointmentNotification:', '', $d->notification) }}</span></span>
                                    <span class="text-xs {{ $d->status === 'sent' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $d->status }}{{ $d->error ? ': '.\Illuminate\Support\Str::limit($d->error, 80) : '' }} · {{ $fmt($d->created_at) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            <section class="card-pad" aria-labelledby="timeline-title">
                <h2 id="timeline-title" class="section-title">Status timeline</h2>
                <ol class="mt-5 space-y-5 border-l-2 border-brand-100 pl-6">
                    @foreach ($a->events as $event)
                        <li class="relative">
                            <span class="absolute -left-[31px] top-1 h-3.5 w-3.5 rounded-full border-[3px] border-white bg-brand-600 ring-2 ring-brand-100"></span>
                            <p class="text-sm font-semibold">{{ str($event->event_type)->replace('_', ' ')->ucfirst() }}@if ($event->old_value || $event->new_value) <span class="font-normal text-ink-soft">· {{ $event->old_value ? str($event->old_value)->replace('_', ' ')->ucfirst().' → ' : '' }}{{ str($event->new_value)->replace('_', ' ')->ucfirst() }}</span>@endif</p>
                            @if ($event->note)<p class="text-sm text-ink-soft">{{ $event->note }}</p>@endif
                            <p class="text-xs text-ink-muted tnum">{{ $event->actor?->name ?? 'System' }} · {{ $fmt($event->created_at) }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        {{-- Side column --}}
        <aside class="space-y-5 xl:col-span-4">
            @if ($session)
                <section class="card-pad" aria-labelledby="session-title">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="session-title" class="section-title">Video session</h2>
                        <span class="badge bg-slate-50 text-slate-700 ring-slate-200">{{ $session->status->label() }}</span>
                    </div>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-ink-soft">Started</dt><dd class="font-medium tnum">{{ $fmt($session->started_at) ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-soft">Ended</dt><dd class="font-medium tnum">{{ $fmt($session->ended_at) ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-soft">Time in call</dt><dd class="font-medium tnum">{{ $session->duration_seconds ? gmdate($session->duration_seconds >= 3600 ? 'G\h i\m' : 'i\m s\s', $session->duration_seconds) : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-soft">Doctor joined</dt><dd class="font-medium tnum">{{ $fmt($session->doctor_joined_at) ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-soft">Patient joined</dt><dd class="font-medium tnum">{{ $fmt($session->patient_joined_at) ?? '—' }}</dd></div>
                        @if ($session->end_reason)
                            <div class="flex justify-between gap-3"><dt class="text-ink-soft">Ended because</dt><dd class="font-medium">{{ $session->end_reason === 'stale' ? 'Left open (closed automatically)' : 'Doctor ended the call' }}</dd></div>
                        @endif
                    </dl>
                    @if ($trail->isNotEmpty())
                        <h3 class="eyebrow mt-5">Join activity</h3>
                        <ul class="mt-2 space-y-2 text-sm">
                            @foreach ($trail as $e)
                                <li class="flex items-start justify-between gap-3">
                                    <span>{{ $e->user?->name ?? 'System' }} <span class="text-ink-muted">· {{ str($e->type)->replace('_', ' ') }}@if ($e->client !== 'system') ({{ $e->client }})@endif</span></span>
                                    <span class="shrink-0 text-xs text-ink-muted tnum">{{ $e->created_at->setTimezone($tz)->format('g:i A') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if ($a->payments->isNotEmpty() || $a->payment_status !== \App\Enums\PaymentStatus::NotRequired)
                <section class="card-pad">
                    <h2 class="section-title">Payment</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-soft">Status</dt><dd><x-status-badge :status="$a->payment_status" /></dd></div>
                        @foreach ($a->payments as $pay)
                            <div class="flex justify-between"><dt class="text-ink-soft">{{ ucfirst($pay->provider) }}</dt><dd class="font-medium">{{ $pay->currency }} {{ number_format($pay->amount) }}{{ $pay->refund_status ? ' · '.$pay->refund_status : '' }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($a->status === \App\Enums\AppointmentStatus::PendingPayment && auth()->user()->hasPermission('manage_payments'))
                        <x-confirm-form class="mt-4" :action="route('admin.appointments.mark-paid', $a)" title="Record payment?" message="Confirms the appointment and records a manual payment for the full fee." confirm="Record payment" :danger="false" trigger="Record payment received" trigger-class="btn-primary w-full mt-4" />
                    @endif
                    @if ($a->payment_status === \App\Enums\PaymentStatus::RefundPending && auth()->user()->hasPermission('manage_payments'))
                        <x-confirm-form :action="route('admin.appointments.mark-refunded', $a)" title="Record refund?" message="Mark the refund as completed. Process the actual refund outside the platform first." confirm="Record refund" :danger="false" trigger="Record refund issued" trigger-class="btn-primary w-full mt-4" />
                    @endif
                </section>
            @endif

            @if (! $a->status->isTerminal())
                <section class="card-pad space-y-4">
                    <h2 class="section-title">Admin actions</h2>
                    <p class="text-xs text-ink-muted">Every action is validated by the same state rules as the app and written to the activity log.</p>

                    @if ($canChangeTime)
                        <a data-modal href="{{ route('admin.appointments.time.edit', $a) }}" class="btn-primary w-full" data-change-time><x-icon name="clock" class="h-4 w-4" /> Change date / time</a>
                    @endif
                    @if ($overrides->isNotEmpty())
                        <form method="POST" action="{{ route('admin.appointments.status', $a) }}" class="space-y-3" data-once>
                            @csrf
                            <x-select name="status" label="Change status to" required :options="$overrides->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" placeholder="Choose…" />
                            <x-field name="reason" label="Reason" required maxlength="255" />
                            <button class="btn-secondary w-full">Apply status</button>
                        </form>
                    @endif

                    @if ($canCancel)
                        <x-confirm-form :action="route('admin.appointments.cancel', $a)" title="Cancel this appointment?" message="Both participants are notified and the slot is released." confirm="Cancel appointment" reason="Reason" :reason-required="true" trigger="Cancel appointment" trigger-class="btn-secondary w-full !text-rose-700" />
                    @endif
                </section>
            @endif
        </aside>
    </div>
@endsection
