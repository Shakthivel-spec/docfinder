@extends('layouts.guest')
@section('title', 'Two-step verification')

@section('content')
    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100"><x-icon name="shield" class="h-5 w-5" /></span>
    <h1 class="display mt-3 text-[1.75rem] leading-tight">Two-step verification</h1>
    <p class="mt-1 text-sm text-ink-soft">Open your authenticator app and enter the 6-digit code for {{ config('app.name') }}. Lost your phone? Use one of your recovery codes instead.</p>

    <form method="POST" action="{{ route('admin.login.mfa.verify') }}" class="mt-5 space-y-3.5" data-once>
        @csrf
        <x-field name="code" label="Code" icon="lock" placeholder="123456" required autofocus autocomplete="one-time-code" inputmode="text" />
        <button type="submit" class="btn-primary btn-lg w-full">Verify and sign in</button>
    </form>
    <p class="mt-4 text-center text-sm"><a href="{{ route('admin.login') }}" class="font-medium text-brand-700 hover:underline">Back to sign in</a></p>
@endsection
