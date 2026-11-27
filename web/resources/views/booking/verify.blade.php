@extends('layouts.site')
@section('title', 'Confirm your email')

@section('content')
<section class="bg-tint">
    <div class="mx-auto max-w-xl px-5 py-10 sm:px-8">
        <a href="{{ route('doctors.show', $doctorId) }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-medium text-ink-soft hover:text-brand-700"><x-icon name="arrow-left" class="h-4 w-4" /> Start again</a>
        <p class="eyebrow mt-2">Step 4 of 4</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight text-navy">Enter your code</h1>
        <p class="mt-2 text-ink-soft">We emailed a 6-digit code to <strong class="text-navy">{{ $email }}</strong>. It expires in 10 minutes. Your slot is not reserved until you confirm.</p>

        <form method="POST" action="{{ route('booking.confirm') }}" class="card-float mt-6 space-y-4 p-5" data-once>
            @csrf
            <div>
                <label for="code" class="label">6-digit code</label>
                <input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus required
                       class="input text-center text-2xl font-semibold tracking-[0.5em] {{ $errors->has('code') ? 'input-error' : '' }}" placeholder="••••••">
                @error('code')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary btn-lg w-full">Confirm booking</button>
        </form>
        <form method="POST" action="{{ route('booking.resend') }}" class="mt-3 text-center">@csrf<button class="btn-ghost btn-sm">Send a new code</button></form>
    </div>
</section>
@endsection
