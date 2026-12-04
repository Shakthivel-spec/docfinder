<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <meta name="description" content="@yield('title') of {{ config('app.name') }}: book and consult doctors online.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-paper">
<header class="border-b border-line bg-white">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-3">
        <a href="{{ url('/') }}" aria-label="{{ config('app.name') }} home"><x-logo /></a>
        <nav class="flex flex-wrap items-center justify-end gap-x-4 gap-y-1 text-sm font-medium text-brand-700" aria-label="Legal pages">
            <a href="{{ route('privacy') }}" class="hover:underline @if (request()->routeIs('privacy')) underline @endif">Privacy</a>
            <a href="{{ route('terms') }}" class="hover:underline @if (request()->routeIs('terms')) underline @endif">Terms</a>
            <a href="{{ route('delete-account') }}" class="hover:underline @if (request()->routeIs('delete-account')) underline @endif">Delete account</a>
        </nav>
    </div>
</header>
<main id="main" class="mx-auto max-w-3xl px-5 py-8">
    <article class="card-pad space-y-4 text-[15px] leading-relaxed text-ink-soft [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:text-ink [&_h2]:mt-6 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:text-ink [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-6 [&_a]:text-brand-700 [&_a]:underline">
        @yield('body')
        <p class="border-t border-line pt-4 text-sm text-ink-muted">Last updated: {{ config('doctorapp.legal.updated') }}</p>
    </article>
    <p class="mt-6 text-center text-sm"><a href="{{ url('/') }}" class="font-medium text-brand-700 hover:underline">← Back to {{ config('app.name') }}</a></p>
</main>
</body>
</html>
