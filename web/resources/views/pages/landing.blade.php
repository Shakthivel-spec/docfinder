@extends('layouts.site')
@section('title', 'Consult Expert Doctors Anytime, Anywhere')

@section('content')
@php
    $str = fn ($n, $word) => \Illuminate\Support\Str::plural($word, $n);

    // Tile colours for the speciality icons, cycled.
    $tones = ['text-rose-500', 'text-sky-600', 'text-fuchsia-500', 'text-orange-500', 'text-pink-500', 'text-brand-700', 'text-sky-500', 'text-emerald-600'];

    $faq = [
        ['How can I book an appointment?', 'Pick a doctor, choose a free slot and confirm. You need a patient account; sign-up takes a minute.'],
        ['Can I consult a doctor online?', 'Yes. Video consults run in the mobile app. The room opens '.$rules['join_before'].' min before the start and stays open '.$rules['join_grace'].' min after the booked end.'],
        ['Is my medical information kept private?', 'Doctors only see what they need. Calls are never recorded and meeting links are never public.'],
        ['Can I reschedule or cancel my appointment?', 'Cancel up to '.$rules['cancel_hours'].' '.$str($rules['cancel_hours'], 'hour').' before the start, on the website or in the app. Reschedule in the app up to '.$rules['reschedule_hours'].' '.$str($rules['reschedule_hours'], 'hour').' before.'],
        ['What does it cost?', $rules['payments'] ? 'Each doctor sets a fee ('.$rules['currency'].'), shown on their profile.' : 'Each doctor’s fee is shown on their profile. Online payment is not part of booking yet.'],
        ['I am a doctor. How do I join?', 'The clinic admin creates your account and emails you a link to set a password. Then sign in on the app.'],
        ['Is this for emergencies?', 'No. In an emergency, call your local emergency number.'],
    ];

    // [icon, title, text]
    $steps = [
        ['search', 'Choose a Doctor', 'Search and find the right specialist for your needs.'],
        ['calendar', 'Select Slot', 'Pick a convenient date and time.'],
        ['video', 'Consult Online', 'Join a secure video consultation in the app.'],
    ];

    $why = [
        ['badge-check', 'Verified Doctors'],
        ['zap', 'Quick Booking'],
        ['video', 'Video Consultation'],
        ['calendar-days', 'Flexible Slots'],
        ['lock', 'Secure & Private'],
    ];
@endphp

{{-- Hero (reference: a "Nuvica" medical landing hero, in the site's green): the young woman doctor is the full-height background on the
     right and fades into the pale-green page on the left; headline, call to action and live numbers sit on the left, lungs art and floating
     cards on the photo, then quick-action cards and the search bar. One static composition (no carousel). The photograph is a licensed
     stock photo (credits: public/images/hero/CREDITS.md); the lungs are original vector art (components/lungs-illustration).
     Styles: .hero-v2, .hero-photo in resources/css/app.css. --}}
<section id="top" role="region" aria-label="Engal Doctor highlights" class="hero-v2 relative isolate overflow-hidden">
    <div class="wrap">
        <div class="grid items-center gap-6 pb-4 pt-6 lg:pb-5 lg:pt-8">
            {{-- Text (left) --}}
            <div class="relative z-10 min-w-0 lg:max-w-[46%]">
                <span class="inline-flex animate-fade-up items-center gap-2 rounded-full bg-white/80 px-3.5 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-200 backdrop-blur">
                    <span class="h-1.5 w-1.5 animate-flash rounded-full bg-brand-500"></span>Find · Book · Consult
                </span>
                <h1 class="mt-3 text-[clamp(2rem,4.2vw,3.3rem)] font-extrabold leading-[1.05] tracking-tight text-navy">
                    Consult Expert Doctors <span class="hero-grad">Anytime, Anywhere</span>
                </h1>
                <p class="mt-3 max-w-[30rem] text-[0.98rem] leading-relaxed text-navy/75">Book appointments with verified doctors and get quality healthcare, by video from the app.</p>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <a href="{{ route('doctors.index') }}" class="group inline-flex min-h-[48px] items-center gap-3 rounded-full bg-brand-700 py-1.5 pl-6 pr-1.5 text-[0.95rem] font-semibold text-white shadow-[0_14px_30px_-12px_rgba(10,104,98,.75)] transition hover:bg-brand-800">
                        Book an Appointment
                        <span class="grid h-10 w-10 place-items-center rounded-full bg-white text-brand-800 transition-transform group-hover:rotate-45"><x-icon name="arrow-up-right" class="h-5 w-5" /></span>
                    </a>
                    <a href="{{ route('doctors.index') }}#results" class="inline-flex min-h-[48px] items-center rounded-full border border-brand-300 bg-white/70 px-6 text-[0.95rem] font-semibold text-brand-800 backdrop-blur transition hover:bg-white">Explore Doctors</a>
                </div>
                <ul class="mt-6 grid max-w-[34rem] grid-cols-3 divide-x divide-brand-100 rounded-2xl border border-white/80 bg-white/75 py-3.5 shadow-glass backdrop-blur" aria-label="At a glance">
                    @foreach ([
                        [$doctorCount, $str($doctorCount, 'Verified Doctor')],
                        [$patientCount, $str($patientCount, 'Registered Patient')],
                        [$specialties->count(), $str($specialties->count(), 'Speciality')],
                    ] as [$n, $label])
                        <li class="px-3 text-center leading-tight sm:px-5">
                            <span class="block text-[1.6rem] font-extrabold text-navy tnum" x-data="counter({ to: {{ (int) $n }} })" x-text="value">{{ $n }}</span>
                            <span class="mt-0.5 block text-xs font-medium text-ink-soft">{{ $label }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- The photo: full-bleed on the right from lg (behind everything), a banner under the text on phones --}}
        <div class="hero-photo relative -mx-4 mb-3 flex h-[340px] justify-center sm:-mx-8 lg:absolute lg:inset-y-0 lg:right-0 lg:mx-0 lg:mb-0 lg:h-auto lg:w-[62%] lg:justify-end lg:pr-[21%]">
            <img src="{{ asset('images/hero/doctor-young.webp') }}" alt="A smiling young woman doctor in a white coat and teal scrubs" width="1000" height="1500"
                 class="hero-photo-img h-full w-auto max-w-none" fetchpriority="high">
            <span class="glass-strong absolute right-[5%] top-[10%] z-10 hidden animate-float items-center sm:flex gap-3 rounded-2xl px-3.5 py-2.5">
                <span class="leading-none"><span class="block text-2xl font-extrabold text-brand-700 tnum" x-data="counter({ to: {{ (int) $doctorCount }} })" x-text="value">{{ $doctorCount }}</span><span class="mt-1 block text-[0.68rem] font-medium text-ink-soft">{{ $str($doctorCount, 'Verified Doctor') }}</span></span>
                <span class="grid h-9 w-9 place-items-center rounded-full bg-brand-100 text-brand-700"><x-icon name="badge-check" class="h-5 w-5" /></span>
            </span>
            <span class="glass-strong absolute bottom-[36%] right-[5%] z-10 hidden animate-float items-center gap-3 rounded-2xl px-3.5 py-2.5 lg:flex">
                <span class="grid h-9 w-9 place-items-center rounded-lg bg-brand-100 text-brand-700"><x-icon name="calendar-check" class="h-[18px] w-[18px]" /></span>
                <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Instant Booking</span><span class="block text-xs text-ink-soft">Pick a free slot</span></span>
            </span>
            <x-lungs-illustration class="absolute right-[3%] top-[30%] hidden w-[9.5rem] animate-float-slow opacity-95 xl:block 2xl:w-[11rem]" />
        </div>

        {{-- Quick cards --}}
        <ul class="relative z-10 mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Quick actions">
            @foreach ([
                ['search', 'Find a Doctor', 'Search by speciality', route('doctors.index')],
                ['calendar-check', 'Book a Slot', 'Pick a free time', '#how'],
                ['video', 'Video Consult', 'Join from the app', '#get-app'],
                ['shield', 'Secure & Private', 'Calls are never recorded', route('privacy')],
            ] as [$icon, $title, $sub, $href])
                <li>
                    <a href="{{ $href }}" class="group relative flex h-full items-center gap-3 rounded-2xl border border-white/80 bg-white/75 p-3.5 shadow-glass backdrop-blur-xl transition duration-200 hover:-translate-y-1 hover:bg-white sm:p-4">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand-100 text-brand-700"><x-icon :name="$icon" class="h-6 w-6" /></span>
                        <span class="min-w-0 leading-tight"><span class="block text-sm font-semibold text-navy">{{ $title }}</span><span class="mt-0.5 block text-xs text-ink-soft">{{ $sub }}</span></span>
                        <span class="absolute right-2.5 top-2.5 grid h-6 w-6 place-items-center rounded-full bg-emerald-400 text-white transition-transform group-hover:rotate-45"><x-icon name="arrow-up-right" class="h-3.5 w-3.5" /></span>
                    </a>
                </li>
            @endforeach
        </ul>

        {{-- Search --}}
        <div class="relative z-10 pb-5 pt-3 lg:pb-6" aria-label="Find a doctor" role="search">
            <form action="{{ route('doctors.index') }}#results" method="GET"
                  class="grid items-center gap-3 rounded-2xl border border-white bg-white/90 p-3 shadow-glass backdrop-blur-xl sm:p-4 md:grid-cols-[1fr_1fr_auto] lg:grid-cols-[auto_1.2fr_1fr_auto] lg:gap-4">
                <h2 class="flex items-center gap-3 text-[0.95rem] font-semibold leading-tight text-navy md:col-span-3 lg:col-span-1 lg:pr-2">
                    <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-700 sm:flex"><x-icon name="stethoscope" class="h-5 w-5" /></span>
                    Find the Right Doctor for You
                </h2>
                <div class="relative">
                    <label for="hero-q" class="sr-only">Doctor name</label>
                    <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-ink-soft" />
                    <input id="hero-q" name="q" type="search" maxlength="100" placeholder="Search by doctor name" class="input !min-h-[46px] !pl-11">
                </div>
                <div class="relative">
                    <label for="hero-spec" class="sr-only">Speciality</label>
                    <x-icon name="filter" class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-ink-soft" />
                    <select id="hero-spec" name="specialty_id" class="input !min-h-[46px] !pl-11">
                        <option value="">Select Speciality</option>
                        @foreach ($specialties as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary !min-h-[46px] px-9 text-[0.95rem] md:col-span-3 lg:col-span-1">Search</button>
            </form>
        </div>
    </div>
</section>

{{-- Popular specialities --}}
@if ($specialties->isNotEmpty())
    <section id="specialties" class="section-pad scroll-mt-20 pt-8 sm:pt-10">
        <div class="wrap">
            <div class="reveal flex flex-wrap items-end justify-between gap-2">
                <div><h2 class="sec-title">Popular Specialities</h2><p class="sec-sub">Explore top medical specialities and find the right expert.</p></div>
                <a href="{{ route('doctors.index') }}" class="group inline-flex min-h-[40px] items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">View All Specialities <x-icon name="arrow-right" class="h-4 w-4 transition-transform group-hover:translate-x-1" /></a>
            </div>
            <ul class="reveal slider-track mt-4 !gap-3 lg:grid lg:grid-cols-[repeat(auto-fit,minmax(8.5rem,1fr))] lg:overflow-visible" style="--d:80ms" aria-label="Specialities">
                {{-- One-line names: phone cards grow to fit the name; on desktop the grid gives few cards more room and
                     a very long name ends in an ellipsis (full name on hover) instead of wrapping and unbalancing the row. --}}
                @foreach ($specialties->take(8) as $s)
                    <li class="min-w-[8.5rem] lg:min-w-0">
                        <a href="{{ route('doctors.index', ['specialty_id' => $s->id]) }}#results" class="flex h-full flex-col items-center rounded-xl border border-line bg-white px-3 py-4 text-center shadow-card transition duration-200 hover:-translate-y-1 hover:border-brand-300 hover:shadow-lift">
                            <x-icon :name="$s->icon ?: 'stethoscope'" class="h-9 w-9 {{ $tones[$loop->index % count($tones)] }}" stroke="1.5" />
                            <span class="mt-3 block max-w-full whitespace-nowrap text-[0.8rem] font-semibold leading-tight text-navy lg:truncate" title="{{ $s->name }}">{{ $s->name }}</span>
                            <span class="mt-1 text-[0.7rem] text-ink-muted tnum">{{ $s->doctor_profiles_count }} {{ $str($s->doctor_profiles_count, 'Doctor') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif

{{-- Featured doctors (live) --}}
@if ($featured->isNotEmpty())
    <section id="doctors" class="section-pad scroll-mt-20">
        <div class="wrap">
            <div class="reveal flex flex-wrap items-end justify-between gap-2">
                <div><h2 class="sec-title">Featured Doctors</h2><p class="sec-sub">Consult our highly experienced and verified doctors.</p></div>
                <a href="{{ route('doctors.index') }}#results" class="group inline-flex min-h-[40px] items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">View All Doctors <x-icon name="arrow-right" class="h-4 w-4 transition-transform group-hover:translate-x-1" /></a>
            </div>
            <div class="reveal mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" style="--d:80ms">
                @foreach ($featured as $d)
                    <x-doctor-card :doctor="$d" :next="$nextAvailable[$d->user_id] ?? null" :currency="$currency" />
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- How it works --}}
<section id="how" class="section-pad scroll-mt-20">
    <div class="wrap">
        <div class="panel reveal px-5 py-7 sm:px-10">
            <h2 class="sec-title">How It Works</h2>
            <p class="sec-sub">Get expert care in just a few simple steps.</p>
            <ol class="mt-6 grid gap-6 sm:grid-cols-[1fr_auto_1fr_auto_1fr] sm:items-start">
                @foreach ($steps as $i => [$icon, $title, $text])
                    <li class="flex flex-col items-center text-center">
                        <span class="flex h-[72px] w-[72px] items-center justify-center rounded-full bg-brand-50 text-brand-700 ring-1 ring-brand-100"><x-icon :name="$icon" class="h-8 w-8" stroke="1.5" /></span>
                        <h3 class="mt-3 text-[0.95rem] font-semibold text-navy">{{ $title }}</h3>
                        <p class="mt-1 max-w-[14rem] text-xs leading-relaxed text-ink-soft">{{ $text }}</p>
                    </li>
                    @unless ($loop->last)
                        <li class="hidden items-center pt-6 text-brand-400 sm:flex" aria-hidden="true"><x-icon name="arrow-right" class="h-6 w-6" stroke="1.25" /></li>
                    @endunless
                @endforeach
            </ol>
        </div>
    </div>
</section>

{{-- Online video consultation --}}
<section id="consult" class="section-pad scroll-mt-20">
    <div class="wrap">
        <div class="panel reveal grid items-center gap-6 overflow-hidden p-5 sm:p-8 lg:grid-cols-2 lg:gap-10">
            <div>
                <h2 class="sec-title">Online Video Consultation</h2>
                <p class="sec-sub">Consult with doctors from the comfort of your home.</p>
                <ul class="mt-5 space-y-3">
                    @foreach (['Secure & Private', 'Real-time Video Call', 'Only Free Slots Shown'] as $t)
                        <li class="flex items-center gap-3 text-sm font-medium text-navy"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-500 text-white"><x-icon name="check" class="h-3.5 w-3.5" stroke="3" /></span>{{ $t }}</li>
                    @endforeach
                </ul>
                @include('pages.partials.app-links', ['app' => $app, 'anchor' => true])
            </div>
            <div class="relative">
                <img src="{{ asset('images/hero/doctor-teleconsult.webp') }}" alt="An Indian doctor in a white coat, ready for a video consultation" class="aspect-[16/10] w-full rounded-2xl object-cover object-[50%_8%] shadow-clay" loading="lazy" width="746" height="933">
                <span class="glass-strong absolute bottom-3 left-3 flex items-center gap-2 rounded-full px-3 py-2" aria-hidden="true">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-700 text-white"><x-icon name="video" class="h-4 w-4" /></span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white text-ink-soft"><x-icon name="mic" class="h-4 w-4" /></span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-rose-500 text-white"><x-icon name="phone-x" class="h-4 w-4" /></span>
                </span>
            </div>
        </div>
    </div>
</section>

{{-- Why choose us (also the "About Us" anchor) --}}
<section id="about" class="section-pad scroll-mt-20">
    <div class="wrap">
        <div class="panel reveal px-5 py-7 sm:px-10">
            <h2 class="sec-title">Why Choose {{ config('app.name') }}?</h2>
            <p class="sec-sub max-w-2xl">{{ config('app.name') }} connects patients with verified doctors. Doctors set their own hours, so you only book time that is really free.</p>
            <ul class="mt-6 grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($why as [$icon, $title])
                    <li class="flex flex-col items-center text-center {{ $loop->last ? 'col-span-2 sm:col-span-1' : '' }}">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 ring-1 ring-brand-100"><x-icon :name="$icon" class="h-7 w-7" stroke="1.5" /></span>
                        <h3 class="mt-3 text-[0.8rem] font-semibold leading-tight text-navy">{{ $title }}</h3>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- Testimonials: shown only when real, approved patient quotes are configured (config('doctorapp.testimonials')). --}}
@if (count($testimonials))
    <section id="testimonials" class="section-pad scroll-mt-20">
        <div class="wrap" x-data="slider()">
            <div class="reveal flex items-end justify-between gap-3">
                <h2 class="sec-title">What Our Patients Say</h2>
                <div class="flex gap-2">
                    <button type="button" @click="prev()" :disabled="!canPrev" class="flex h-10 w-10 items-center justify-center rounded-full border border-line bg-white text-navy disabled:opacity-40" aria-label="Previous quote"><x-icon name="chevron-left" class="h-5 w-5" /></button>
                    <button type="button" @click="next()" :disabled="!canNext" class="flex h-10 w-10 items-center justify-center rounded-full border border-line bg-white text-navy disabled:opacity-40" aria-label="Next quote"><x-icon name="chevron-right" class="h-5 w-5" /></button>
                </div>
            </div>
            <div x-ref="track" class="slider-track reveal mt-4">
                @foreach ($testimonials as $t)
                    <figure class="panel w-[min(22rem,85vw)] p-5">
                        <x-icon name="sparkles" class="h-6 w-6 text-brand-400" />
                        <blockquote class="mt-2 text-sm leading-relaxed text-ink-soft">“{{ $t['quote'] }}”</blockquote>
                        <figcaption class="mt-4 flex items-center gap-3 text-sm font-semibold text-navy">
                            <x-avatar :name="$t['name']" :src="$t['photo'] ?? null" size="h-10 w-10 text-sm" />
                            <span>{{ $t['name'] }}@if (!empty($t['rating']))<span class="mt-0.5 flex gap-0.5 text-amber-500" aria-label="{{ (int) $t['rating'] }} out of 5">@for ($s = 0; $s < (int) $t['rating']; $s++)<x-icon name="star" class="h-3.5 w-3.5 fill-current" />@endfor</span>@endif</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- FAQ --}}
<section id="faq" class="section-pad scroll-mt-20">
    <div class="wrap">
        <div>
            <h2 class="sec-title reveal">Frequently Asked Questions</h2>
            <div class="reveal mt-4 space-y-2.5" style="--d:80ms">
                @foreach ($faq as [$q, $a])
                    <details class="group rounded-xl border border-line bg-white px-5 shadow-card">
                        <summary class="flex min-h-[52px] cursor-pointer items-center justify-between gap-4 text-sm font-semibold text-navy">
                            {{ $q }}
                            <x-icon name="chevron-down" class="h-5 w-5 shrink-0 text-ink-soft transition-transform duration-300 group-open:rotate-180" />
                        </summary>
                        <p class="pb-4 pr-8 text-sm leading-relaxed text-ink-soft">{{ $a }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </div>
</section>
@endsection
