@extends('layouts.guest')
@section('title', 'Choose a new password')

@section('content')
    <h1 class="display text-3xl">Choose a new password</h1>
    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5" data-once>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" type="email" label="Email address" :value="$email" required autocomplete="username" />
        <x-field name="password" type="password" label="New password" required autocomplete="new-password" help="At least 8 characters, with letters and numbers." />
        <x-field name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
        <button type="submit" class="btn-primary w-full">Reset password</button>
    </form>
@endsection
