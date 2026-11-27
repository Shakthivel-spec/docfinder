@extends('layouts.app')
@section('title', $doctor->name)

@section('content')
    @php
        $p = $doctor->doctorProfile;
        $color = ['active' => 'emerald', 'inactive' => 'rose', 'invited' => 'amber'][$doctor->status->value];
        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        $currency = app(\App\Services\SettingsService::class)->currency();
    @endphp

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <x-avatar :name="$doctor->name" :src="$p?->profile_photo ? \Illuminate\Support\Facades\Storage::disk('public')->url($p->profile_photo) : null" size="h-16 w-16 text-xl" />
            <div>
                <h1 class="page-title">{{ $doctor->name }}</h1>
                <p class="text-sm text-ink-soft">{{ $p?->specialty?->name }} · {{ $doctor->email }}</p>
                <span class="badge mt-2 bg-{{ $color }}-50 text-{{ $color }}-700 ring-{{ $color }}-200">{{ $doctor->status->label() }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a data-modal href="{{ route('admin.doctors.edit', $doctor) }}" class="btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
            <a href="{{ route('admin.doctors.availability', $doctor) }}" class="btn-secondary"><x-icon name="clock" class="h-4 w-4" /> Availability</a>
            @if ($doctor->status === \App\Enums\UserStatus::Invited)
                <form method="POST" action="{{ route('admin.doctors.invite', $doctor) }}">@csrf<button class="btn-primary"><x-icon name="mail" class="h-4 w-4" /> Resend invitation</button></form>
            @elseif ($doctor->status === \App\Enums\UserStatus::Active)
                <x-confirm-form :action="route('admin.doctors.deactivate', $doctor)" title="Deactivate {{ $doctor->name }}?"
                    message="They will be signed out immediately and hidden from patients. Existing appointments are not cancelled automatically." confirm="Deactivate" trigger="Deactivate" trigger-class="btn-secondary !text-rose-700" />
            @else
                <form method="POST" action="{{ route('admin.doctors.activate', $doctor) }}">@csrf<button class="btn-primary">Activate</button></form>
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card-pad">
                <h2 class="section-title">Profile</h2>
                <dl class="mt-4 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-ink-soft">Qualifications</dt><dd class="mt-0.5 font-medium">{{ $p?->qualifications }}</dd></div>
                    <div><dt class="text-ink-soft">Experience</dt><dd class="mt-0.5 font-medium">{{ $p?->experience_years }} years</dd></div>
                    <div><dt class="text-ink-soft">Fee</dt><dd class="mt-0.5 font-medium">{{ $currency }} {{ number_format($p?->consultation_fee ?? 0) }}</dd></div>
                    <div><dt class="text-ink-soft">Session / buffer</dt><dd class="mt-0.5 font-medium">{{ $p?->duration_minutes }} min / {{ $p?->buffer_minutes }} min</dd></div>
                    <div><dt class="text-ink-soft">Types</dt><dd class="mt-0.5 font-medium">{{ collect($p?->modes() ?? [])->map->label()->join(', ') }}</dd></div>
                    <div><dt class="text-ink-soft">Self-managed availability</dt><dd class="mt-0.5 font-medium">{{ $p?->can_manage_availability ? 'Yes' : 'No (admin managed)' }}</dd></div>
                    <div><dt class="text-ink-soft">Licence</dt><dd class="mt-0.5 font-medium">{{ $p?->license_number ?: '—' }}</dd></div>
                    <div><dt class="text-ink-soft">Last sign-in</dt><dd class="mt-0.5 font-medium">{{ $doctor->last_login_at?->setTimezone($timezone)->format('j M Y, g:i A') ?? 'Never' }}</dd></div>
                </dl>
            </section>

            <section class="card-pad">
                <div class="flex items-center justify-between"><h2 class="section-title">Weekly hours</h2><a href="{{ route('admin.doctors.availability', $doctor) }}" class="text-sm font-medium text-brand-700 hover:underline">Edit</a></div>
                @if ($hours->isEmpty())
                    <p class="mt-3 text-sm text-ink-muted">No working hours set. This doctor cannot be booked yet.</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-100 text-sm">
                        @foreach ($hours->groupBy('weekday') as $weekday => $rows)
                            <li class="flex justify-between gap-4 py-2.5">
                                <span class="font-medium">{{ $days[$weekday] }}</span>
                                <span class="text-right text-ink-soft">
                                    @foreach ($rows as $r){{ $r->type === 'break' ? 'Break ' : '' }}{{ $r->startHm() }}–{{ $r->endHm() }}@if (! $loop->last), @endif @endforeach
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section>
                <h2 class="section-title mb-3">Recent appointments</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>When</th><th>Patient</th><th>Status</th><th></th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($appointments as $a)
                                <tr>
                                    <td>{{ $a->startsAtLocal()->format('j M Y, g:i A') }}</td>
                                    <td>{{ $a->patient->name }}</td>
                                    <td><x-status-badge :status="$a->status" /></td>
                                    <td class="text-right"><a href="{{ route('admin.appointments.show', $a) }}" class="btn-ghost btn-sm">Open</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="!py-8 text-center text-ink-muted">No appointments yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card-pad">
                <h2 class="section-title">Appointment summary</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach (\App\Enums\AppointmentStatus::cases() as $s)
                        @if (($counts[$s->value] ?? 0) > 0)
                            <div class="flex justify-between"><dt class="text-ink-soft">{{ $s->label() }}</dt><dd class="font-medium">{{ $counts[$s->value] }}</dd></div>
                        @endif
                    @endforeach
                    @if ($counts->isEmpty())<p class="text-ink-muted">Nothing yet.</p>@endif
                </dl>
            </section>
            <section class="card-pad">
                <h2 class="section-title">Account activity</h2>
                <ul class="mt-3 space-y-3 text-sm">
                    @forelse ($activity as $log)
                        <li><p class="font-medium">{{ str($log->action)->replace(['.', '_'], ' ')->ucfirst() }}</p>
                            <p class="text-xs text-ink-muted">{{ $log->actor?->name ?? 'System' }} · {{ $log->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</p></li>
                    @empty
                        <li class="text-ink-muted">No changes recorded.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
@endsection
