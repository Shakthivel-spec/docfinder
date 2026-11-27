@extends('layouts.app')
@section('title', $patient->name)

@section('content')

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <x-avatar :name="$patient->name" size="h-16 w-16 text-xl" />
            <div>
                <h1 class="page-title">{{ $patient->name }}</h1>
                <x-status-badge :status="$patient->status" class="mt-2" />
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
        <a data-modal href="{{ route('admin.patients.edit', $patient) }}" class="btn-secondary">Edit</a>
        @if ($patient->status === \App\Enums\UserStatus::Invited)
            <form method="POST" action="{{ route('admin.patients.invite', $patient) }}">@csrf<button class="btn-primary"><x-icon name="mail" class="h-4 w-4" /> Resend invitation</button></form>
        @elseif ($patient->isActive())
            <x-confirm-form :action="route('admin.patients.deactivate', $patient)" title="Deactivate this patient?" message="They will be signed out and unable to sign in or book. Their appointment history is kept." confirm="Deactivate" trigger="Deactivate account" trigger-class="btn-secondary !text-rose-700" />
        @else
            <form method="POST" action="{{ route('admin.patients.activate', $patient) }}">@csrf<button class="btn-primary">Activate account</button></form>
        @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card-pad">
            <h2 class="section-title">Account</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div><dt class="text-ink-soft">Email</dt><dd class="mt-0.5 font-medium">{{ $patient->email }}</dd></div>
                <div><dt class="text-ink-soft">Phone</dt><dd class="mt-0.5 font-medium">{{ $patient->phone ?: '—' }}</dd></div>
                <div><dt class="text-ink-soft">Added</dt><dd class="mt-0.5 font-medium">{{ $patient->created_at->setTimezone($timezone)->format('j M Y') }}</dd></div>
                <div><dt class="text-ink-soft">Last sign-in</dt><dd class="mt-0.5 font-medium">{{ $patient->last_login_at?->setTimezone($timezone)->format('j M Y, g:i A') ?? 'Never' }}</dd></div>
            </dl>
            <p class="mt-5 text-xs text-ink-muted">Only account basics and booking history are shown. Clinical notes are never displayed here.</p>
        </section>

        <section class="lg:col-span-2">
            <h2 class="section-title mb-3">Booking history</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>When</th><th>Doctor</th><th>Status</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($appointments as $a)
                            <tr><td>{{ $a->startsAtLocal()->format('j M Y, g:i A') }}</td><td>{{ $a->doctor->name }}</td><td><x-status-badge :status="$a->status" /></td><td class="text-right"><a href="{{ route('admin.appointments.show', $a) }}" class="btn-ghost btn-sm">Open</a></td></tr>
                        @empty
                            <tr><td colspan="4" class="!py-8 text-center text-ink-muted">No bookings yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
