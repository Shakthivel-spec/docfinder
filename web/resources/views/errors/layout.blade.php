<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-paper">
{{-- Standalone on purpose: error pages must render without a session, a signed-in user or any database access. --}}
<main class="flex min-h-screen items-center justify-center px-5 py-12">
    <div class="w-full max-w-md">
        <a href="{{ url('/') }}" class="mb-8 block text-lg font-semibold tracking-tight">{{ config('app.name') }}</a>
        <div class="card p-7">
            <p class="text-sm font-medium text-ink-muted tnum">@yield('code')</p>
            <h1 class="display mt-1 text-3xl">@yield('heading')</h1>
            <p class="mt-3 text-sm leading-relaxed text-ink-soft">@yield('message')</p>
            <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                @hasSection('actions')
                    @yield('actions')
                @else
                    <a href="{{ url('/') }}" class="btn-primary">Go to home</a>
                    <a href="javascript:history.back()" class="btn-secondary">Go back</a>
                @endif
            </div>
        </div>
    </div>
</main>
</body>
</html>
