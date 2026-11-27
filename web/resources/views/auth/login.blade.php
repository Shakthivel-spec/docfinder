@php
    // One sign-in page for each web audience. It only signs in accounts of its own role (see LoginController).
    $copy = [
        'admin' => ['title' => 'Admin login', 'h1' => 'Welcome Back!', 'lead' => 'Manage your healthcare platform from one place.', 'sub' => 'Secure access to your '.config('app.name').' administration portal.', 'icon' => 'shield', 'action' => route('admin.login.store')],
        'doctor' => ['title' => 'Doctor login', 'h1' => 'Doctor sign-in', 'lead' => 'Your schedule, patients and consultation notes.', 'sub' => 'Use the email your hospital registered for you.', 'icon' => 'stethoscope', 'action' => route('doctor.login.store')],
        'patient' => ['title' => 'Patient login', 'h1' => 'Patient sign-in', 'lead' => 'Your appointments, reminders and support, on the web.', 'sub' => 'New here? Continue with Google or Microsoft to create your account.', 'icon' => 'users', 'action' => route('patient.login.store')],
    ][$portal->value];
@endphp
@extends('layouts.guest')
@section('title', $copy['title'])

@section('content')
  <div class="lg-grid">
   <div class="lg-head">
    <span class="lg-icon flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100"><x-icon :name="$copy['icon']" class="h-5 w-5" /></span>
    <h1 class="lg-title display leading-tight">{{ $copy['h1'] }}</h1>
    <p class="lg-lead font-medium text-navy/80">{{ $copy['lead'] }}</p>
    <p class="lg-sub text-sm text-ink-soft">{{ $copy['sub'] }}</p>
   </div>

   <div class="lg-main">

    <form method="POST" action="{{ $copy['action'] }}" class="lg-form" data-once>
        @csrf
        <x-field name="email" type="email" label="Email Address" icon="mail" placeholder="you@example.com" required autofocus autocomplete="username" />
        <x-field name="password" type="password" label="Password" icon="lock" placeholder="Enter your password" required autocomplete="current-password" />
        <div class="flex items-center justify-between gap-4">
            <label class="flex min-h-[36px] cursor-pointer items-center gap-2 text-sm text-ink-soft">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-700 focus:ring-brand-700">
                Remember Me
            </label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-brand-700 hover:underline">Forgot Password?</a>
        </div>
        <button type="submit" class="group btn-primary btn-lg w-full">Sign In <x-icon name="arrow-right" class="h-4 w-4 transition-transform group-hover:translate-x-1" /></button>
    </form>
   </div>

   <div class="lg-alt">
    <div class="lg-or flex items-center gap-3 text-xs font-medium text-ink-muted" aria-hidden="true"><span class="h-px flex-1 bg-line"></span>or continue with<span class="h-px flex-1 bg-line"></span></div>
    <div class="lg-social grid grid-cols-2">
        <a href="{{ route('auth.social.redirect', ['provider' => 'google', 'portal' => $portal->value]) }}" class="btn-secondary btn-lg w-full justify-center gap-2.5" data-social="google">
            <svg class="h-5 w-5" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.4 5.7c4.3-4 6.7-9.9 6.7-17.4z"/><path fill="#FBBC05" d="M10.5 28.7c-.5-1.4-.8-3-.8-4.7s.3-3.2.8-4.7l-7.9-6.1C.9 16.4 0 20.1 0 24s.9 7.6 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.4-5.7c-2.1 1.4-4.8 2.3-8.5 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>
            Google
        </a>
        <a href="{{ route('auth.social.redirect', ['provider' => 'microsoft', 'portal' => $portal->value]) }}" class="btn-secondary btn-lg w-full justify-center gap-2.5" data-social="microsoft">
            <svg class="h-5 w-5" viewBox="0 0 23 23" aria-hidden="true"><path fill="#F25022" d="M1 1h10v10H1z"/><path fill="#7FBA00" d="M12 1h10v10H12z"/><path fill="#00A4EF" d="M1 12h10v10H1z"/><path fill="#FFB900" d="M12 12h10v10H12z"/></svg>
            Microsoft
        </a>
    </div>

    {{-- The three sign-ins are separate doors: each only opens for its own role. --}}
    <p class="lg-portals text-center text-xs text-ink-soft" data-portal-links>
        Sign in as
        @foreach (['admin' => 'Admin', 'doctor' => 'Doctor', 'patient' => 'Patient'] as $key => $label)
            @if ($key === $portal->value)<strong class="text-ink">{{ $label }}</strong>@else<a href="{{ route($key.'.login') }}" class="font-medium text-brand-700 hover:underline">{{ $label }}</a>@endif{{ $key === 'patient' ? '' : ' · ' }}
        @endforeach
    </p>

    <ul class="lg-trust flex flex-wrap items-center justify-center gap-x-5 gap-y-1.5 border-t border-line text-xs font-medium text-ink-soft">
        <li class="flex items-center gap-1.5"><x-icon name="lock" class="h-4 w-4 text-brand-700" /> Secure access</li>
        <li class="flex items-center gap-1.5"><x-icon name="shield" class="h-4 w-4 text-brand-700" /> Protected healthcare platform</li>
    </ul>
   </div>
  </div>
@endsection
