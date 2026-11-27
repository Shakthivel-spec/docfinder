@extends('layouts.site')
@section('title', 'Your details')

@section('content')
@php($fee = $doctor->consultation_fee > 0 ? $currency.' '.number_format($doctor->consultation_fee) : 'Free')
<section class="bg-tint">
    <div class="mx-auto max-w-3xl px-5 py-10 sm:px-8">
        <a href="{{ route('doctors.show', $doctor->user_id) }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-medium text-ink-soft hover:text-brand-700"><x-icon name="arrow-left" class="h-4 w-4" /> Change time</a>
        <p class="eyebrow mt-2">Step 3 of 4</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight text-navy">Your details</h1>

        <div class="card-float mt-6 p-5">
            <p class="font-semibold text-navy">{{ $doctor->displayName() }} <span class="font-normal text-ink-soft">· {{ $doctor->specialty->name }}</span></p>
            @if ($doctor->user->hospital)<p class="text-sm text-ink-soft">{{ $doctor->user->hospital->name }}</p>@endif
            <p class="mt-2 text-sm"><strong class="text-navy">{{ $start->format('l, j F Y') }}</strong> at <strong class="text-navy">{{ $start->format('g:i A') }}</strong> ({{ $start->format('T') }}) · {{ $doctor->duration_minutes }} min video consultation</p>
            <p class="mt-2 text-sm">Consultation fee: <strong class="text-navy">{{ $fee }}</strong>@if ($online) <span class="text-ink-soft">· you will pay securely with PhonePe after the next step.</span>@endif</p>
        </div>

        <form method="POST" action="{{ route('booking.request') }}" class="card-float mt-4 space-y-5 p-5" data-once>
            @csrf
            <input type="hidden" name="doctor" value="{{ $doctor->user_id }}">
            <input type="hidden" name="starts_at" value="{{ $start->utc()->toIso8601String() }}">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="name" label="Full name" :value="old('name', $draft['name'] ?? '')" required autocomplete="name" />
                <x-field name="email" type="email" label="Email" :value="old('email', $draft['email'] ?? '')" required autocomplete="email" help="We send a 6-digit code here, then your confirmation." />
                <x-field name="phone" type="tel" label="Phone (optional)" :value="old('phone', $draft['phone'] ?? '')" autocomplete="tel" />
            </div>
            <x-textarea name="note" label="Anything the doctor should know? (optional)" :value="old('note', $draft['note'] ?? '')" rows="3" maxlength="500" />
            <label class="flex items-start gap-3 text-sm text-ink-soft">
                <input type="checkbox" name="accept_terms" value="1" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('accept_terms'))>
                <span>I agree to the <a href="{{ route('terms') }}" target="_blank" class="font-medium text-brand-700 underline">Terms</a> and <a href="{{ route('privacy') }}" target="_blank" class="font-medium text-brand-700 underline">Privacy Policy</a>.</span>
            </label>
            @error('accept_terms')<p class="field-error">You need to accept the terms to book.</p>@enderror
            <button class="btn-primary btn-lg w-full">Send me a code</button>
        </form>
    </div>
</section>
@endsection
