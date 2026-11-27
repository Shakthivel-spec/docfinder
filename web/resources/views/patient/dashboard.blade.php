@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <x-page-header :title="'Hello, '.auth()->user()->name" subtitle="Your appointments and reminders in one place.">
        <a href="{{ route('booking.hospitals') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Book an appointment</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="card flex items-center gap-3 p-4"><span class="icon-tile"><x-icon name="calendar" class="h-5 w-5" /></span><div><p class="text-caption text-ink-muted">Upcoming</p><p class="text-xl font-semibold tnum">{{ $counts['upcoming'] }}</p></div></div>
        <div class="card flex items-center gap-3 p-4"><span class="icon-tile"><x-icon name="circle-check" class="h-5 w-5" /></span><div><p class="text-caption text-ink-muted">Completed</p><p class="text-xl font-semibold tnum">{{ $counts['completed'] }}</p></div></div>
    </div>

    <section class="mt-6" aria-labelledby="up-title">
        <h2 id="up-title" class="section-title">Upcoming appointments</h2>
        @if ($upcoming->isEmpty())
            <x-empty-state icon="calendar" title="Nothing booked" text="Book a consultation and it will show up here, with reminders 30 and 10 minutes before." />
        @else
            @include('patient.appointments.table', ['rows' => $upcoming])
        @endif
    </section>
@endsection
