@extends('layouts.guest')
@section('title', 'Activate your doctor account')

@section('content')
    <h1 class="display text-3xl">Activate your account</h1>
    <p class="mt-2 text-ink-soft">Hello {{ $doctor->name }}. Choose a password to finish setting up your doctor account.</p>

    <form method="POST" action="{{ request()->fullUrl() }}" class="mt-8 space-y-5" data-once>
        @csrf
        <x-field name="email" type="email" label="Email address" :value="$doctor->email" readonly class="opacity-70" />
        <x-field name="password" type="password" label="Password" required autocomplete="new-password" help="At least 8 characters, with letters and numbers." />
        <x-field name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
        <div>
            <label class="flex items-start gap-2.5 text-sm text-slate-700">
                <input type="checkbox" name="accept_terms" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                <span>I agree to the <a href="{{ route('terms') }}" target="_blank" class="font-medium text-brand-700 underline">Terms of Service</a> and <a href="{{ route('privacy') }}" target="_blank" class="font-medium text-brand-700 underline">Privacy Policy</a>, including my duty of confidentiality towards patients.</span>
            </label>
            @error('accept_terms')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary w-full">Activate account</button>
    </form>
@endsection
