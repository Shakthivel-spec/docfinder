@extends('layouts.guest')
@section('title', 'Reset password')

@section('content')
    <h1 class="display text-3xl">Forgot your password?</h1>
    <p class="mt-2 text-ink-soft">Enter your email and we'll send you a link to choose a new one.</p>

    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5" data-once>
        @csrf
        <x-field name="email" type="email" label="Email address" required autofocus autocomplete="email" />
        <button type="submit" class="btn-primary w-full">Send reset link</button>
    </form>
    <p class="mt-8 text-center text-sm"><a href="{{ route('admin.login') }}" class="font-semibold text-brand-700 hover:underline">Back to sign in</a></p>
@endsection
