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

{{-- Hero: soft blue gradient, a giant brand watermark, an arch-framed portrait with floating glass cards, quick-action cards and
     the search bar. One static composition (no carousel). The portrait is a drawn original artwork (components/doctor-illustration), not a photograph. Styles: .hero-v2 and friends in resources/css/app.css. --}}
<section id="top" role="region" aria-label="Engal Doctor highlights" class="hero-v2 relative isolate overflow-hidden">
    <span class="hero-watermark" aria-hidden="true">Engal Doctor</span>
    <div class="hero-glow left-[-8%] top-[18%] h-72 w-72 bg-[#8fb9ff]/60" aria-hidden="true"></div>
    <div class="hero-glow bottom-[10%] right-[-6%] h-80 w-80 bg-[#7fe3d6]/50" aria-hidden="true"></div>

    <div class="wrap relative">
        <div class="grid items-center gap-8 pb-6 pt-8 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,0.9fr)_minmax(0,0.65fr)] lg:gap-5 lg:pb-8 lg:pt-14 xl:gap-10">
            {{-- Text --}}
            <div class="relative z-10 min-w-0">
                <span class="inline-flex animate-fade-up items-center gap-2 rounded-full bg-white/80 px-3.5 py-1 text-xs font-semibold text-[#1d63e6] ring-1 ring-[#1d63e6]/15 backdrop-blur">
                    <span class="h-1.5 w-1.5 animate-flash rounded-full bg-[#12b8c8]"></span>Find · Book · Consult
                </span>
                <h1 class="mt-4 text-[clamp(2rem,4.3vw,3.35rem)] font-extrabold leading-[1.03] tracking-tight text-navy">
                    Consult Expert Doctors <span class="hero-grad">Anytime, Anywhere</span>
                </h1>
                <p class="mt-4 max-w-[30rem] text-[0.98rem] leading-relaxed text-navy/75">Book appointments with verified doctors and get quality healthcare, by video from the app.</p>
                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <a href="{{ route('doctors.index') }}" class="group inline-flex min-h-[48px] items-center gap-3 rounded-full bg-[#0b2a6f] py-1.5 pl-6 pr-1.5 text-[0.95rem] font-semibold text-white shadow-[0_14px_30px_-12px_rgba(11,42,111,.8)] transition hover:bg-[#0a2260]">
                        Book an Appointment
                        <span class="grid h-10 w-10 place-items-center rounded-full bg-white text-[#0b2a6f] transition-transform group-hover:rotate-45"><x-icon name="arrow-up-right" class="h-5 w-5" /></span>
                    </a>
                    <a href="{{ route('doctors.index') }}#results" class="inline-flex min-h-[48px] items-center rounded-full border border-[#1d63e6]/25 bg-white/70 px-6 text-[0.95rem] font-semibold text-[#0b2a6f] backdrop-blur transition hover:bg-white">Explore Doctors</a>
                </div>
                <ul class="mt-7 flex flex-wrap items-center gap-x-5 gap-y-3" aria-label="At a glance">
                    @foreach ([
                        ['stethoscope', $doctorCount, $str($doctorCount, 'Verified Doctor')],
                        ['users', $patientCount, $str($patientCount, 'Registered Patient')],
                        ['heart', $specialties->count(), $str($specialties->count(), 'Speciality')],
                    ] as $i => [$icon, $n, $label])
                        <li class="flex items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 text-[#1d63e6] ring-1 ring-[#1d63e6]/15"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            <span class="leading-tight"><span class="block text-lg font-bold text-navy tnum" x-data="counter({ to: {{ (int) $n }} })" x-text="value">{{ $n }}</span><span class="block text-xs text-ink-soft">{{ $label }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Portrait in an arch, with floating glass cards --}}
            <div class="relative mx-auto w-full max-w-[330px] sm:max-w-[360px] lg:max-w-none">
                <div class="hero-arch">
                    <x-doctor-illustration class="absolute inset-x-0 bottom-0 h-full w-full" />
                </div>
                <span class="glass-strong absolute -right-2 top-8 z-10 flex animate-float items-center gap-3 rounded-2xl px-3.5 py-2.5 sm:-right-6">
                    <span class="leading-none"><span class="block text-2xl font-extrabold text-[#1d63e6] tnum" x-data="counter({ to: {{ (int) $doctorCount }} })" x-text="value">{{ $doctorCount }}</span><span class="mt-1 block text-[0.68rem] font-medium text-ink-soft">{{ $str($doctorCount, 'Verified Doctor') }}</span></span>
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-[#1d63e6]/10 text-[#1d63e6]"><x-icon name="badge-check" class="h-5 w-5" /></span>
                </span>
                <span class="glass-strong absolute -left-3 bottom-[16%] z-10 flex animate-float-alt items-center gap-3 rounded-2xl px-3.5 py-2.5 sm:-left-8">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-[#1d63e6] text-white"><x-icon name="video" class="h-5 w-5" /></span>
                    <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Video Consultation</span><span class="block text-xs text-ink-soft">Consult from home</span></span>
                </span>
                <span class="glass-strong absolute -right-1 bottom-6 z-10 hidden animate-float items-center gap-2 rounded-full px-3 py-2 text-xs font-semibold text-navy sm:flex lg:-right-4">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ $specialties->count() }} {{ $str($specialties->count(), 'Speciality') }}
                </span>
            </div>

            {{-- Brand orb (desktop): the Engal Doctor mark in glass, in place of a photo --}}
            <div class="relative mx-auto hidden min-h-[22rem] w-full max-w-[17rem] lg:block" aria-hidden="true">
                <div class="hero-orb absolute left-1/2 top-4 -translate-x-1/2 animate-float-slow">
                    <img src="{{ asset('brand/mark.png') }}" alt="" width="256" height="256" class="h-[62%] w-[62%] object-contain drop-shadow-[0_18px_28px_rgba(29,99,230,.35)]">
                </div>
                <span class="glass-strong absolute bottom-10 left-0 flex animate-float-alt items-center gap-3 rounded-2xl px-3.5 py-2.5">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-[#12b8c8]/15 text-[#0e8f9c]"><x-icon name="calendar-check" class="h-[18px] w-[18px]" /></span>
                    <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Instant Booking</span><span class="block text-xs text-ink-soft">Pick a free slot</span></span>
                </span>
                <span class="glass-strong absolute bottom-[4.5rem] right-0 flex animate-float items-center gap-2 rounded-full px-3 py-2 text-xs font-semibold text-navy">
                    <x-icon name="shield" class="h-4 w-4 text-[#1d63e6]" />Secure &amp; private
                </span>
            </div>
        </div>

        {{-- Quick cards --}}
        <ul class="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Quick actions">
            @foreach ([
                ['search', 'Find a Doctor', 'Search by speciality', route('doctors.index')],
                ['calendar-check', 'Book a Slot', 'Pick a free time', '#how'],
                ['video', 'Video Consult', 'Join from the app', '#get-app'],
                ['shield', 'Secure & Private', 'Calls are never recorded', route('privacy')],
            ] as [$icon, $title, $sub, $href])
                <li>
                    <a href="{{ $href }}" class="group relative flex h-full items-center gap-3 rounded-2xl border border-white/80 bg-white/75 p-3.5 shadow-glass backdrop-blur-xl transition duration-200 hover:-translate-y-1 hover:bg-white sm:p-4">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-[#1d63e6]/10 text-[#1d63e6]"><x-icon :name="$icon" class="h-6 w-6" /></span>
                        <span class="min-w-0 leading-tight"><span class="block text-sm font-semibold text-navy">{{ $title }}</span><span class="mt-0.5 block text-xs text-ink-soft">{{ $sub }}</span></span>
                        <span class="absolute right-2.5 top-2.5 grid h-6 w-6 place-items-center rounded-full bg-emerald-400 text-white transition-transform group-hover:rotate-45"><x-icon name="arrow-up-right" class="h-3.5 w-3.5" /></span>
                    </a>
                </li>
            @endforeach
        </ul>

        {{-- Search --}}
        <div class="relative z-10 pb-6 pt-4 lg:pb-8" aria-label="Find a doctor" role="search">
            <form action="{{ route('doctors.index') }}#results" method="GET"
                  class="grid items-center gap-3 rounded-2xl border border-white bg-white/90 p-3 shadow-glass backdrop-blur-xl sm:p-4 md:grid-cols-[1fr_1fr_auto] lg:grid-cols-[auto_1.2fr_1fr_auto] lg:gap-4">
                <h2 class="flex items-center gap-3 text-[0.95rem] font-semibold leading-tight text-navy md:col-span-3 lg:col-span-1 lg:pr-2">
                    <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#1d63e6]/10 text-[#1d63e6] sm:flex"><x-icon name="stethoscope" class="h-5 w-5" /></span>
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
