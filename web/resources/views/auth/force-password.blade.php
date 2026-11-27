@extends('layouts.guest')
@section('title', 'Change your password')

@section('content')
    <h1 class="display text-3xl">Change your password</h1>
    <p class="mt-2 text-ink-soft">For your security you need to choose a new password before continuing.</p>
    <form method="POST" action="{{ route('password.change') }}" class="mt-8 space-y-5" data-once>
        @csrf
        <x-field name="current_password" type="password" label="Current password" required autocomplete="current-password" />
        <x-field name="password" type="password" label="New password" required autocomplete="new-password" help="At least 8 characters, with letters and numbers." />
        <x-field name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
        <button type="submit" class="btn-primary w-full">Update password</button>
    </form>
@endsection
