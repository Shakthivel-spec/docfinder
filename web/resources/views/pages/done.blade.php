@extends('layouts.guest')
@section('title', $what === 'activated' ? 'Account ready' : 'Password updated')

@section('content')
    <p class="eyebrow">{{ $what === 'activated' ? 'Account activated' : 'Password updated' }}</p>
    <h1 class="display mt-1 text-3xl">Now open the app</h1>
    <p class="mt-3 text-ink-soft">
        @if ($what === 'activated')
            Your {{ config('app.name') }} account is ready. Sign in with your email and the password you just chose.
        @else
            Your password has been changed. Sign in on the {{ config('app.name') }} app with the new one.
        @endif
        Patients and doctors use the mobile app; this website is not used for consultations.
    </p>
    @include('pages.partials.app-links', ['app' => $app])
    <p class="mt-8 text-sm text-ink-muted">Clinic administrator? <a href="{{ route('admin.login') }}" class="font-medium text-brand-700 hover:underline">Sign in to the console</a>.</p>
@endsection
