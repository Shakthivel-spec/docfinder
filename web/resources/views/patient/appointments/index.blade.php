@extends('layouts.app')
@section('title', 'Appointments')

@section('content')
    <x-page-header title="My appointments" />

    <x-filter-bar :reset="route('patient.appointments.index')" :active="collect($filters)->except('scope')->filter()->count() + (($filters['scope'] ?? 'upcoming') !== 'upcoming' ? 1 : 0)">
        <x-select name="scope" label="Show" :options="['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All']" :value="$filters['scope'] ?? 'upcoming'" />
        <x-select name="status" label="Status" :options="collect(\App\Enums\AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="Any" />
    </x-filter-bar>

    @if ($appointments->isEmpty())
        <x-empty-state icon="calendar" title="No appointments match." />
    @else
        @include('patient.appointments.table', ['rows' => $appointments])
        <x-pagination :paginator="$appointments" />
    @endif
@endsection
