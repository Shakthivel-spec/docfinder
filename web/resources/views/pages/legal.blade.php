<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-paper">
<main class="mx-auto max-w-3xl px-5 py-10">
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="text-sm font-medium text-brand-700 hover:underline">← Back</a>
    <article class="card-pad mt-4 space-y-4 text-[15px] leading-relaxed text-ink-soft [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:text-ink [&_h2]:mt-6 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:text-ink [&_ul]:list-disc [&_ul]:pl-6">
        <div class="alert-warn"><x-icon name="exclamation" class="h-5 w-5 shrink-0" /><p><strong>Draft for legal review.</strong> This text is a starting template and must be reviewed by qualified counsel for your region and service category before launch.</p></div>
        @yield('body')
    </article>
</main>
</body>
</html>
