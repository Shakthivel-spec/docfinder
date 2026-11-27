@extends('layouts.app')
@section('title', 'Security')

@section('content')
    <x-page-header title="Security" subtitle="Two-step verification adds a code from your phone to your password." />

    @if ($required && ! $enabled)
        <div class="alert-warn mb-5" role="alert"><x-icon name="shield" class="h-5 w-5 shrink-0" /><p>Two-step verification is required for your account. Set it up below to continue using the console.</p></div>
    @endif

    @if ($recoveryCodes)
        <section class="card-pad mb-6 max-w-xl border-amber-300 bg-amber-50">
            <h2 class="section-title">Save your recovery codes</h2>
            <p class="mt-1 text-sm text-ink-soft">Each code works once if you lose your phone. They are shown only now: store them somewhere safe.</p>
            <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm" data-recovery-codes>
                @foreach ($recoveryCodes as $c)<li class="rounded bg-white px-3 py-1.5">{{ $c }}</li>@endforeach
            </ul>
        </section>
    @endif

    <section class="card-pad max-w-xl space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h2 class="section-title">Authenticator app</h2>
            <span class="badge {{ $enabled ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $enabled ? 'On' : 'Off' }}</span>
        </div>

        @if ($enabled)
            <p class="text-sm text-ink-soft">You enter a code from your authenticator app each time you sign in. {{ $codesLeft }} recovery {{ \Illuminate\Support\Str::plural('code', $codesLeft) }} left.</p>

            <details class="rounded-lg border border-line p-3">
                <summary class="cursor-pointer text-sm font-semibold">Create new recovery codes</summary>
                <form method="POST" action="{{ route('account.security.recovery') }}" class="mt-3 space-y-3" data-once>@csrf
                    <x-field name="password" type="password" label="Your password" required autocomplete="current-password" />
                    <x-field name="code" label="Current code" required autocomplete="one-time-code" />
                    <button class="btn-secondary">Create new codes</button>
                </form>
            </details>

            @unless ($required)
                <details class="rounded-lg border border-line p-3">
                    <summary class="cursor-pointer text-sm font-semibold text-rose-700">Turn off two-step verification</summary>
                    <form method="POST" action="{{ route('account.security.disable') }}" class="mt-3 space-y-3" data-once>@csrf @method('DELETE')
                        <x-field name="password" type="password" label="Your password" required autocomplete="current-password" />
                        <x-field name="code" label="Current code" required autocomplete="one-time-code" />
                        <button class="btn-secondary !text-rose-600">Turn off</button>
                    </form>
                </details>
            @endunless
        @elseif ($secret)
            <ol class="list-decimal space-y-2 pl-5 text-sm text-ink-soft">
                <li>In your authenticator app (Google Authenticator, Microsoft Authenticator, Authy…), add an account with a <strong>setup key</strong>.</li>
                <li>Enter this key: <code class="select-all rounded bg-paper px-2 py-1 font-mono text-ink" data-mfa-secret>{{ trim(chunk_split($secret, 4, ' ')) }}</code> (time-based).</li>
                <li>Type the 6-digit code the app shows to finish.</li>
            </ol>
            <p class="break-all text-xs text-ink-muted">Or open on your phone: <a class="underline" href="{{ $uri }}">{{ $uri }}</a></p>
            <form method="POST" action="{{ route('account.security.confirm') }}" class="space-y-3" data-once>@csrf
                <x-field name="code" label="6-digit code" required autocomplete="one-time-code" inputmode="numeric" />
                <button class="btn-primary">Turn on</button>
            </form>
        @else
            <p class="text-sm text-ink-soft">Protect your account even if your password is stolen. It takes a minute and works with any authenticator app.</p>
            <form method="POST" action="{{ route('account.security.begin') }}" data-once>@csrf<button class="btn-primary">Set up two-step verification</button></form>
        @endif
    </section>
@endsection
