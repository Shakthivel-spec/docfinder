@extends('layouts.app')
@section('title', 'Reschedule')

@section('content')
    <x-page-header title="Reschedule your appointment" :subtitle="'Currently '.$a->startsAtLocal()->format('D, j M Y, g:i A').' (IST) with '.($a->doctor->doctorProfile?->displayName() ?? $a->doctor->name)">
        <a href="{{ route('patient.appointments.show', $a->id) }}" class="btn-secondary btn-sm">Back</a>
    </x-page-header>

    @if (empty($dates))
        <x-empty-state icon="calendar" title="No free times right now" text="You can ask our support team to find a time for you." />
        <p class="mt-3"><a class="btn-primary" href="{{ route('patient.support.create', ['appointment' => $a->id, 'category' => 'reschedule']) }}">Contact support</a></p>
    @else
        <section class="card-pad">
            <h2 class="section-title">1. Choose a date</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($dates as $d)
                    <a href="{{ route('patient.appointments.reschedule', ['appointment' => $a->id, 'date' => $d['date']]) }}"
                       class="{{ $date === $d['date'] ? 'btn-primary' : 'btn-secondary' }} btn-sm">{{ \Carbon\CarbonImmutable::parse($d['date'])->format('D j M') }}</a>
                @endforeach
            </div>
        </section>

        @if ($date)
            <section class="card-pad mt-5">
                <h2 class="section-title">2. Choose a time</h2>
                @if ($slots->isEmpty())
                    <p class="mt-2 text-sm text-ink-soft">No free times on that date.</p>
                @else
                    <form method="POST" action="{{ route('patient.appointments.reschedule.store', $a->id) }}" class="mt-3" data-once>
                        @csrf
                        <div class="flex flex-wrap gap-2">
                            @foreach ($slots as $slot)
                                <button name="starts_at" value="{{ $slot->startsAt->utc()->toIso8601String() }}" class="btn-secondary btn-sm">{{ $slot->startsAt->setTimezone($timezone)->format('g:i A') }}</button>
                            @endforeach
                        </div>
                        <p class="mt-3 text-xs text-ink-muted">Times are in {{ $timezone }}. Choosing a time moves your appointment straight away.</p>
                    </form>
                @endif
            </section>
        @endif
    @endif
@endsection
