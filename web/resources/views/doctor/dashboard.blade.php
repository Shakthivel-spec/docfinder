@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <x-page-header title="Welcome, {{ auth()->user()->doctorProfile?->displayName() ?? auth()->user()->name }}" />

    @foreach ($overdue as $o)
        @php($a = $o['appointment'])
        @php($s = $o['snapshot'])
        <div class="alert-warn mb-5" role="alert"><x-icon name="clock" class="h-5 w-5 shrink-0" />
            <div class="min-w-0 flex-1">
                <p><strong>{{ $a->patient->name }}'s consultation is {{ $s['minutes_over'] }} min over its booked time.</strong>
                @if ($s['next']) {{ $s['next']['patient_name'] }} is next ({{ $s['next']['waiting'] ? 'waiting now' : 'not in the room yet' }}).@endif</p>
                <a href="{{ route('doctor.appointments.show', $a->id) }}" class="mt-1 inline-block text-sm font-semibold underline">Continue or complete</a>
            </div>
        </div>
    @endforeach

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Today" :value="$today->count()" icon="calendar" />
        <x-stat-card label="Upcoming" :value="$counts['upcoming']" icon="clock" :href="route('doctor.appointments.index')" />
        <x-stat-card label="Completed" :value="$counts['completed']" icon="check" :href="route('doctor.appointments.index', ['scope' => 'past', 'status' => 'completed'])" />
        <x-stat-card label="Draft notes" :value="$counts['drafts']" icon="document" :href="route('doctor.reports.index')" hint="Private until finalised" />
    </div>

    <section class="mb-8">
        <h2 class="section-title mb-3">Today</h2>
        @include('doctor.partials.appointment-table', ['rows' => $today, 'empty' => 'No consultations today.'])
    </section>
    <section>
        <h2 class="section-title mb-3">Coming up</h2>
        @include('doctor.partials.appointment-table', ['rows' => $upcoming, 'empty' => 'Nothing booked after today.'])
    </section>
    <p class="mt-8 text-sm text-ink-muted">Video consultations are joined in the {{ config('app.name') }} app, where you can also chat with patients and move the next patient when a visit runs over.</p>
@endsection
