@extends('layouts.site')
@section('title', 'Consult Expert Doctors Anytime, Anywhere')

@section('content')
@php
    $str = fn ($n, $word) => \Illuminate\Support\Str::plural($word, $n);

    // Hero carousel. Photographs are licensed stock (credits: public/images/hero/CREDITS.md).
    // image, alt, width, height, object-position, multiply (portraits on white: tint the backdrop mint), headline, text, [primary CTA], [secondary CTA]
    $slides = [
        [
            'illustration', 'A woman doctor in a white coat with a stethoscope', 880, 1100, 'object-[50%_8%]', false,
            'Consult Expert Doctors Anytime, Anywhere',
            'Book appointments with verified doctors and get quality healthcare, by video from the app.',
            ['Book an Appointment', route('doctors.index')], ['Explore Doctors', route('doctors.index').'#results'],
        ],
        [
            'doctor-male.webp', 'An Indian doctor in a white coat with a stethoscope', 840, 1050, 'object-[50%_6%]', true,
            'Find the Right Specialist, Book in Minutes',
            'Search by speciality, see who has a free slot and book in a few taps.',
            ['Find Doctors', route('doctors.index')], ['Browse Specialities', '#specialties'],
        ],
        [
            'consultation.webp', 'An Indian doctor examining a senior patient in a clinic room', 700, 788, 'object-[50%_20%]', false,
            'Care That Listens, Doctors Who Understand',
            'One-to-one consultations with doctors who take the time to understand you.',
            ['See How It Works', '#how'], ['Explore Doctors', route('doctors.index').'#results'],
        ],
        [
            'doctor-teleconsult.webp', 'An Indian doctor in a white coat on a video consultation', 746, 933, 'object-[50%_6%]', false,
            'Video Consultation From the Comfort of Home',
            'Meet your doctor face to face on a secure video call, in the Doctor Around mobile app.',
            ['Get the App', '#get-app'], ['Explore Doctors', route('doctors.index').'#results'],
        ],
    ];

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

{{-- Hero. Full-bleed: each slide's photo is the background of the whole hero (a blurred copy fills every edge, the sharp
     photo stands at the right and fades into it, no frame), with animated graphics on top (components/hero-fx).
     On desktop the block (headline, CTAs, numbers, search bar) fits the first screen; below lg it stacks. --}}
<section id="top" x-data="carousel({ count: {{ count($slides) }}, interval: 6500 })" @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false"
         @keydown.left="prev()" @keydown.right="next()" @touchstart.passive="onTouchStart($event)" @touchend.passive="onTouchEnd($event)"
         role="region" aria-roledescription="carousel" aria-label="Doctor Around highlights"
         class="relative isolate overflow-hidden bg-[#e6f6f3] lg:h-[clamp(490px,calc(100svh-64px),920px)]">
    {{-- 1. Background photos (cover), cross-fading --}}
    <div class="absolute inset-0 -z-20" aria-hidden="true">
        @foreach ($slides as $i => $s)
            <div class="hero-pane hero-fill absolute inset-0 {{ $i === 0 ? 'is-active' : '' }}" :class="{ 'is-active': current === {{ $i }} }">
                @if ($s[0] !== 'illustration')
                    <img src="{{ asset('images/hero/'.$s[0]) }}" alt="" class="h-full w-full scale-125 object-cover opacity-80 blur-2xl" @if ($i) loading="lazy" @endif>
                @endif
            </div>
        @endforeach
    </div>
    {{-- 2. Light wash: keeps the left (text) side readable and tints every photo the same teal --}}
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-[#e6f6f3]/90 via-[#e6f6f3]/70 to-[#e6f6f3]/40 lg:bg-gradient-to-r lg:from-[#e6f6f3] lg:via-[#e6f6f3]/80 lg:to-[#e6f6f3]/10" aria-hidden="true"></div>
    {{-- 3. Animated graphics --}}
    <x-hero-fx class="-z-[5]" />

    <div class="wrap flex h-full flex-col">
        <div class="grid min-h-0 flex-1 items-center gap-4 py-6 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-14 lg:py-5">
            {{-- Text: the four panes share one grid cell, so the block never changes height while it cross-fades. --}}
            <div class="relative z-10 min-w-0">
                <span class="inline-flex animate-fade-up items-center gap-2 rounded-full bg-white/80 px-3.5 py-1 text-xs font-medium text-brand-800 ring-1 ring-brand-100 backdrop-blur"><span class="h-1.5 w-1.5 animate-flash rounded-full bg-brand-600"></span>Your Health, Our Priority</span>
                <div class="mt-3 grid">
                    @foreach ($slides as $i => [, , , , , , $title, $text, $cta, $cta2])
                        <div class="hero-pane hero-text col-start-1 row-start-1 {{ $i === 0 ? 'is-active' : '' }}" :class="{ 'is-active': current === {{ $i }} }"
                             role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ count($slides) }}" :aria-hidden="current !== {{ $i }} ? 'true' : 'false'">
                            @php
                                $words = preg_split('/\s+/', trim($title));
                                $nw = count($words);
                                $hlFrom = max(0, $nw - 2); // the last two words carry the drifting gradient
                                $tag = $i === 0 ? 'h1' : 'h2';
                            @endphp
                            <{{ $tag }} class="hero-title" aria-label="{{ $title }}">@foreach ($words as $wi => $word)<span class="w {{ $wi >= $hlFrom ? 'hero-hl' : '' }}" style="--i:{{ $wi }}" aria-hidden="true">{{ $word }}</span>{{ ' ' }}@endforeach</{{ $tag }}>
                            <p class="mt-3 max-w-[30rem] text-[0.95rem] leading-relaxed text-navy/80">{{ $text }}</p>
                            <div class="mt-5 flex flex-wrap gap-3">
                                <a href="{{ $cta[1] }}" class="group btn-primary btn-shimmer btn-lg" :tabindex="current === {{ $i }} ? 0 : -1">{{ $cta[0] }} <x-icon name="arrow-right" class="h-5 w-5 transition-transform group-hover:translate-x-1" /></a>
                                <a href="{{ $cta2[1] }}" class="btn-outline btn-lg bg-white/70 backdrop-blur" :tabindex="current === {{ $i }} ? 0 : -1">{{ $cta2[0] }}</a>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Live numbers: real counts from the platform (they count up when the page loads). --}}
                <ul class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3 lg:mt-7" aria-label="At a glance">
                    @foreach ([
                        ['stethoscope', $doctorCount, $str($doctorCount, 'Verified Doctor')],
                        ['users', $patientCount, $str($patientCount, 'Registered Patient')],
                        ['heart', $specialties->count(), $str($specialties->count(), 'Speciality')],
                    ] as $i => [$icon, $n, $label])
                        <li class="flex items-center gap-3 {{ $i ? 'xl:border-l xl:border-brand-300/60 xl:pl-6' : '' }}">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/90 text-brand-700 ring-1 ring-brand-100"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            <span class="leading-tight"><span class="block text-lg font-bold text-navy tnum" x-data="counter({ to: {{ (int) $n }} })" x-text="value">{{ $n }}</span><span class="block text-xs text-ink-soft">{{ $label }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Sharp photo stage. On desktop it is pinned to the right edge of the hero (full height, no frame); on phones it
                 sits under the text, full width. --}}
            <div class="relative z-[1] -mx-4 h-[340px] sm:-mx-8 sm:h-[420px] lg:absolute lg:inset-y-0 lg:right-0 lg:mx-0 lg:h-auto lg:w-[60%]">
                @foreach ($slides as $i => [$file, $alt, $w, $h, $pos, $multiply])
                    <div class="hero-pane hero-img absolute inset-y-0 right-1/2 translate-x-1/2 lg:right-0 lg:translate-x-0 {{ $i === 0 ? 'is-active' : '' }}" :class="{ 'is-active': current === {{ $i }} }" style="aspect-ratio: {{ $w }} / {{ $h }}" aria-hidden="true">
                        @if ($file === 'illustration')
                            <x-doctor-illustration class="h-full w-full" />
                        @else
                            <img src="{{ asset('images/hero/'.$file) }}" alt="{{ $alt }}" width="{{ $w }}" height="{{ $h }}"
                                 class="h-full w-full object-cover {{ $pos }} {{ $multiply ? 'mix-blend-multiply' : '' }} hero-photo-mask"
                                 @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif>
                        @endif
                        @if ($i === 3)
                            {{-- Decorative video-call frame (no real call, no person other than the doctor). --}}
                            <span class="glass-strong absolute left-[18%] top-5 inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold text-navy"><span class="h-2 w-2 animate-flash rounded-full bg-rose-500"></span>Secure video call</span>
                            <span class="glass-strong absolute bottom-[26%] left-1/2 flex -translate-x-1/2 items-center gap-2 rounded-full p-1.5 lg:bottom-[24%]">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-700 text-white"><x-icon name="video" class="h-4 w-4" /></span>
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white text-ink-soft"><x-icon name="mic" class="h-4 w-4" /></span>
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-rose-500 text-white"><x-icon name="phone-x" class="h-4 w-4" /></span>
                            </span>
                        @endif
                    </div>
                @endforeach

                {{-- Chips float over the photo --}}
                <span class="glass-strong absolute left-3 top-[48%] z-10 hidden animate-float-alt items-center gap-3 rounded-xl px-3.5 py-2.5 sm:flex lg:left-[4%]">
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-700 text-white"><x-icon name="video" class="h-[18px] w-[18px]" /></span>
                    <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Video Consultation</span><span class="block text-xs text-ink-soft">Consult from home</span></span>
                </span>
                <span class="glass-strong absolute right-4 top-6 z-10 hidden animate-float items-center gap-3 rounded-xl px-3.5 py-2.5 sm:flex lg:right-8 lg:top-8">
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-100 text-brand-700"><x-icon name="calendar-check" class="h-[18px] w-[18px]" /></span>
                    <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Instant Booking</span><span class="block text-xs text-ink-soft">Pick a free slot</span></span>
                </span>

                {{-- Dots only: no previous/next arrow buttons on the home page (swipe or use the dots) --}}
                <div class="absolute inset-x-4 bottom-3 z-20 flex items-center justify-between sm:inset-x-8 lg:bottom-[7.2rem] lg:inset-x-auto lg:right-8 lg:gap-5">
                    <div class="glass-strong flex items-center gap-2 rounded-full px-3 py-2.5" role="tablist" aria-label="Choose slide">
                        @foreach ($slides as $i => $s)
                            <button type="button" role="tab" @click="go({{ $i }})" :aria-selected="current === {{ $i }}" aria-label="Slide {{ $i + 1 }}"
                                    class="hero-dot {{ $i === 0 ? 'is-on' : '' }}" :class="{ 'is-on': current === {{ $i }} }"></button>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Search, docked at the bottom of the hero --}}
        <div class="relative z-10 pb-5 lg:pb-6" aria-label="Find a doctor" role="search">
            <form action="{{ route('doctors.index') }}#results" method="GET"
                  class="grid items-center gap-3 rounded-2xl border border-white bg-white/90 p-3 shadow-glass backdrop-blur-xl sm:p-4 md:grid-cols-[1fr_1fr_auto] lg:grid-cols-[auto_1.2fr_1fr_auto] lg:gap-4">
                <h2 class="flex items-center gap-3 text-[0.95rem] font-semibold leading-tight text-navy md:col-span-3 lg:col-span-1 lg:pr-2">
                    <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 sm:flex"><x-icon name="stethoscope" class="h-5 w-5" /></span>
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
    <p class="sr-only" aria-live="polite" x-text="'Slide ' + (current + 1) + ' of ' + count"></p>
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
