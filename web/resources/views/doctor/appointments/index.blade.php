@extends('layouts.app')
@section('title', 'Appointments')

@section('content')
    <x-page-header title="My appointments" />

    <x-filter-bar :reset="route('doctor.appointments.index')" :active="collect($filters)->except('scope')->filter()->count() + (($filters['scope'] ?? 'upcoming') !== 'upcoming' ? 1 : 0)">
        <x-select name="scope" label="Show" :options="['upcoming' => 'Upcoming', 'today' => 'Today', 'past' => 'Past', 'all' => 'All']" :value="$filters['scope'] ?? 'upcoming'" />
        <x-field name="date" type="date" label="On date" :value="$filters['date'] ?? ''" />
        <x-select name="status" label="Status" :options="collect(\App\Enums\AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="Any" />
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Patient or reference" />
    </x-filter-bar>

    @include('doctor.partials.appointment-table', ['rows' => $appointments, 'empty' => 'No appointments match.'])
    <x-pagination :paginator="$appointments" />
@endsection
