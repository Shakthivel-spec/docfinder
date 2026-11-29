@extends('layouts.site')
@section('title', $doctor->displayName())
@section('description', $doctor->displayName().', '.$doctor->specialty->name.'. Book this doctor in the Doctor Around app.')

@section('content')
@php
    $photo = $doctor->profile_photo ? \Illuminate\Support\Facades\Storage::disk('public')->url($doctor->profile_photo) : null;
    $fee = $doctor->consultation_fee > 0 ? $currency.' '.number_format($doctor->consultation_fee) : 'Free';
    $canBook = $modes->isNotEmpty();
@endphp
<div class="mx-auto max-w-[1840px] px-5 py-8 sm:px-8">
    <a href="{{ route('doctors.index') }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-medium text-ink-soft hover:text-brand-700"><x-icon name="arrow-left" class="h-4 w-4" /> All doctors</a>

    {{-- minmax(0, ...) and min-w-0: the horizontally scrolling date strip must not stretch its column. --}}
    <div class="mt-2 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
        {{-- Profile --}}
        <section class="card-float min-w-0 p-6 sm:p-8" aria-labelledby="doc-name">
            <div class="flex items-start gap-5">
                <x-avatar :name="$doctor->user->name" :src="$photo" size="h-20 w-20 text-2xl" />
                <div class="min-w-0">
                    <h1 id="doc-name" class="text-2xl font-bold tracking-tight text-navy">{{ $doctor->displayName() }}</h1>
                    <p class="mt-0.5 font-medium text-brand-700">{{ $doctor->specialty->name }}</p>
                    @if ($doctor->qualifications)<p class="mt-1 text-sm text-ink-soft">{{ $doctor->qualifications }}</p>@endif
                </div>
            </div>
            <dl class="mt-6 grid grid-cols-3 gap-2 rounded-xl bg-paper p-3 text-center text-sm">
                <div><dt class="text-xs text-ink-muted">Experience</dt><dd class="mt-1 font-semibold text-navy tnum">{{ $doctor->experience_years }} yrs</dd></div>
                <div><dt class="text-xs text-ink-muted">Session</dt><dd class="mt-1 font-semibold text-navy tnum">{{ $doctor->duration_minutes }} min</dd></div>
                <div><dt class="text-xs text-ink-muted">Fee</dt><dd class="mt-1 font-semibold text-navy tnum">{{ $fee }}</dd></div>
            </dl>
            @if ($doctor->bio)
                <h2 class="mt-6 text-sm font-semibold text-navy">About</h2>
                <p class="mt-2 whitespace-pre-line leading-relaxed text-ink-soft">{{ $doctor->bio }}</p>
            @endif
            <h2 class="mt-6 text-sm font-semibold text-navy">Consultation type</h2>
            <ul class="mt-2 flex flex-wrap gap-2">
                @forelse ($modes as $m)<li class="inline-flex items-center gap-1.5 rounded-full bg-brand-100 px-3 py-1 text-sm font-medium text-brand-800"><x-icon name="video" class="h-4 w-4" /> {{ $m->label() }}</li>@empty<li class="text-sm text-ink-muted">Not available for booking right now.</li>@endforelse
            </ul>
        </section>

        {{-- Booking on the website: pick a free slot, then your details, an email code and payment. --}}
        <section class="card-float min-w-0 p-6 sm:p-8" aria-labelledby="book-title"
                 x-data="slotPicker({ datesUrl: '{{ url('/api/v1/doctors/'.$doctor->user_id.'/dates') }}', slotsUrl: '{{ url('/api/v1/doctors/'.$doctor->user_id.'/slots') }}', timezone: '{{ $timezone }}' })">
            <h2 id="book-title" class="text-xl font-bold tracking-tight text-navy">Book an appointment</h2>
            <p class="mt-1 text-sm text-ink-soft">Times are shown in <span class="font-medium">{{ $timezone }}</span>. Only free slots are listed.</p>

            @unless ($canBook)
                <x-empty-state icon="calendar-x" title="Booking is not available" text="This doctor is not accepting online bookings at the moment." class="mt-6" />
            @else
                <div x-show="error" x-cloak class="alert-error mt-4" role="alert"><span x-text="error"></span></div>
                <div class="mt-5" x-show="loadingDates" aria-live="polite"><div class="h-16 animate-pulse rounded-lg bg-sand"></div></div>
                <div x-show="!loadingDates && !dates.length && !error" x-cloak>
                    <x-empty-state icon="calendar-x" title="No open slots" :text="'There are no free slots in the next '.$advanceDays.' days. Please check again later.'" class="mt-6" />
                </div>

                <div x-show="dates.length" x-cloak>
                    <h3 class="mt-6 text-sm font-semibold text-navy">Choose a date</h3>
                    <div class="-mx-1 mt-2 flex gap-2 overflow-x-auto px-1 pb-2" role="listbox" aria-label="Available dates">
                        <template x-for="d in dates" :key="d.date">
                            <button type="button" role="option" @click="pickDate(d.date)" :aria-selected="date === d.date"
                                    class="flex min-h-[72px] w-[68px] shrink-0 flex-col items-center justify-center rounded-xl border text-center transition"
                                    :class="date === d.date ? 'border-brand-700 bg-brand-700 text-white' : 'border-line bg-white text-navy hover:border-brand-700'">
                                <span class="text-xs" x-text="formatDate(d.date).weekday"></span>
                                <span class="text-xl font-bold tnum" x-text="formatDate(d.date).day"></span>
                                <span class="text-xs" x-text="formatDate(d.date).month"></span>
                            </button>
                        </template>
                    </div>

                    <h3 class="mt-4 text-sm font-semibold text-navy">Choose a time</h3>
                    <div class="mt-2" x-show="loadingSlots"><div class="h-20 animate-pulse rounded-lg bg-sand"></div></div>
                    <p class="mt-2 text-sm text-ink-muted" x-show="!loadingSlots && !availableSlots.length" x-cloak>No free slots on this day. Try another date.</p>
                    <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4" x-show="!loadingSlots && availableSlots.length" x-cloak role="listbox" aria-label="Available times">
                        <template x-for="s in availableSlots" :key="s.starts_at">
                            <button type="button" role="option" @click="pickSlot(s)" :aria-selected="selected && selected.starts_at === s.starts_at" :class="slotClass(s)" x-text="s.label"></button>
                        </template>
                    </div>

                    <form method="GET" action="{{ route('booking.details') }}" class="mt-6" x-show="selected" x-cloak>
                        <input type="hidden" name="doctor" value="{{ $doctor->user_id }}">
                        <input type="hidden" name="starts_at" :value="selected ? selected.starts_at : ''">
                        <p class="mb-3 text-sm text-ink-soft">Fee: <strong class="text-navy">{{ $fee }}</strong> for a {{ $doctor->duration_minutes }}-minute video consultation.</p>
                        <button class="btn-primary btn-lg w-full">Continue</button>
                    </form>
                </div>
            @endunless
            <p class="mt-6 text-xs text-ink-muted">You can also book, join the video call, chat and reschedule in the app. @include('pages.partials.app-links', ['app' => config('doctorapp.app'), 'anchor' => false])</p>
        </section>
    </div>
</div>
@endsection
