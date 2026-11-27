@extends('layouts.site')
@section('title', 'Book an appointment')
@section('description', 'Choose a hospital, pick a doctor and a free slot, and book online.')

@section('content')
<section class="bg-tint">
    <div class="mx-auto max-w-5xl px-5 py-10 sm:px-8">
        <p class="eyebrow">Step 1 of 4</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight text-navy">Choose a hospital</h1>
        <p class="mt-2 text-ink-soft">Then pick a doctor, a free time and confirm. No account needed.</p>
        @if ($hospitals->isEmpty())
            <x-empty-state icon="hospital" title="No hospitals are taking bookings right now" text="Please check again later." class="mt-8" />
        @else
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($hospitals as $h)
                    <a href="{{ route('doctors.index', ['hospital_id' => $h->id]) }}" class="card-float block p-5 transition hover:-translate-y-0.5">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><x-icon name="hospital" class="h-6 w-6" /></span>
                        <h2 class="mt-3 text-lg font-semibold text-navy">{{ $h->name }}</h2>
                        <p class="text-sm text-ink-soft">{{ collect([$h->city, $h->address])->filter()->implode(' · ') }}</p>
                        <p class="mt-3 text-sm font-medium text-brand-700">{{ $h->doctors_count }} {{ \Illuminate\Support\Str::plural('doctor', $h->doctors_count) }} · Choose</p>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection
