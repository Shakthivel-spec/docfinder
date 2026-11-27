@extends('layouts.site')
@section('title', 'Download the app')
@section('description', 'Download the '.config('app.name').' Android app: book doctors and join video consultations.')

@section('content')
@php
    $notes = collect(preg_split('/\r?\n/', (string) ($r['release_notes'] ?? '')))->map('trim')->filter()->values();
    $offering = $apk || $play;
@endphp
<section class="bg-tint">
    <div class="mx-auto max-w-5xl px-5 py-12 sm:px-8">
        <p class="eyebrow">Get the app</p>
        <div class="mt-2 grid gap-10 lg:grid-cols-[1.1fr_0.9fr] lg:items-start">
            <div>
                <div class="flex items-center gap-4">
                    <x-logo class="!gap-3" />
                </div>
                <h1 class="mt-5 text-3xl font-bold tracking-tight text-navy sm:text-4xl">Download {{ config('app.name') }} for Android</h1>
                <p class="mt-3 max-w-xl text-ink-soft">Book doctors, pay securely and join video consultations from your phone. Patients and doctors use the mobile app.</p>

                @if (session('error'))<div class="alert-error mt-5" role="alert"><p>{{ session('error') }}</p></div>@endif

                @if ($offering)
                    <div class="mt-6 flex flex-wrap items-center gap-3">
                        @if ($play)
                            <a href="{{ $r['play_store_url'] }}" class="btn-primary btn-lg" rel="noopener"><x-icon name="download" class="h-5 w-5" /> Get it on Google Play</a>
                        @endif
                        @if ($apk)
                            <a href="{{ route('download.apk') }}" @class(['btn-lg', 'btn-primary' => ! $play, 'btn-secondary' => $play]) rel="noopener" download><x-icon name="download" class="h-5 w-5" /> Download APK</a>
                        @endif
                    </div>
                @else
                    <p class="mt-6 inline-flex items-center gap-2 rounded-lg bg-white px-4 py-3 text-sm text-ink-soft shadow-clay-sm"><x-icon name="smartphone" class="h-4 w-4 text-brand-700" /> The app is being prepared for release. Please check back soon.</p>
                @endif

                <dl class="mt-8 grid max-w-xl grid-cols-2 gap-4 rounded-2xl bg-white p-5 shadow-clay-sm sm:grid-cols-3">
                    <div><dt class="text-xs text-ink-muted">Latest version</dt><dd class="mt-0.5 font-semibold text-navy">{{ $r['version'] ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-ink-muted">Requires</dt><dd class="mt-0.5 font-semibold text-navy">{{ $r['min_android'] ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-ink-muted">File size</dt><dd class="mt-0.5 font-semibold text-navy">{{ $r['size_mb'] ? number_format((float) $r['size_mb'], 1).' MB' : '—' }}</dd></div>
                    <div class="col-span-2 sm:col-span-3"><dt class="text-xs text-ink-muted">Released</dt><dd class="mt-0.5 font-semibold text-navy">{{ $r['released_on'] ? \Carbon\CarbonImmutable::parse($r['released_on'])->format('j F Y') : '—' }}</dd></div>
                </dl>
                @if ($apk && filled($r['sha256'] ?? null))
                    <p class="mt-3 max-w-xl break-all text-xs text-ink-muted">SHA-256: <code>{{ $r['sha256'] }}</code></p>
                @endif
            </div>

            <div class="space-y-6">
                @if ($apk)
                <section class="rounded-2xl bg-white p-6 shadow-clay-sm">
                    <h2 class="text-lg font-semibold text-navy">How to install the APK</h2>
                    <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-ink-soft">
                        <li>Tap <strong>Download APK</strong> on your Android phone and wait for the file to finish.</li>
                        <li>Open the downloaded file. If Android asks, allow installs from your browser (Settings → Install unknown apps).</li>
                        <li>Tap <strong>Install</strong>, then open {{ config('app.name') }} and sign in.</li>
                        <li>You can switch the browser's "install unknown apps" permission off again afterwards.</li>
                    </ol>
                    <p class="mt-3 text-xs text-ink-muted">Only install the app from this page or from Google Play. Your phone may show a warning for apps installed outside the Play Store; that is normal for a direct download.</p>
                </section>
                @endif

                @if ($notes->isNotEmpty())
                    <section class="rounded-2xl bg-white p-6 shadow-clay-sm">
                        <h2 class="text-lg font-semibold text-navy">What's new{{ $r['version'] ? ' in '.$r['version'] : '' }}</h2>
                        <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-ink-soft">@foreach ($notes as $n)<li>{{ $n }}</li>@endforeach</ul>
                    </section>
                @endif
            </div>
        </div>

        @if (! empty($screenshots))
            <section class="mt-12" aria-labelledby="shots">
                <h2 id="shots" class="text-lg font-semibold text-navy">Screenshots</h2>
                <div class="mt-4 flex gap-4 overflow-x-auto pb-3">
                    @foreach ($screenshots as $shot)
                        <img src="{{ asset($shot) }}" alt="{{ config('app.name') }} app screen" loading="lazy" class="h-[420px] w-auto shrink-0 rounded-2xl shadow-clay-sm">
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</section>
@endsection
