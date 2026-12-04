<!DOCTYPE html>
<html lang="en" class="site scroll-smooth">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Consult Expert Doctors Anytime, Anywhere') · {{ config('app.name') }}</title>
    <meta name="description" content="@yield('description', 'Find verified doctors, pick a free slot and book online. Video consults in the '.config('app.name').' app.')">
    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="mesh min-h-full overflow-x-hidden">
@php
    // Section links work from every page: on the landing page they are in-page anchors, elsewhere they go home first.
    $home = request()->routeIs('home') ? '' : route('home');
    $user = auth()->user();
    $isAdmin = $user?->role === \App\Enums\Role::Admin;
    $nav = [
        ['Home', route('home'), request()->routeIs('home')],
        ['Find Doctors', route('doctors.index'), request()->routeIs('doctors.*')],
        ['Specialities', $home.'#specialties', false],
        ['How It Works', $home.'#how', false],
        ['About Us', $home.'#about', false],
        ['Contact', $home.'#contact', false],
    ];
    $contact = config('doctorapp.contact');
    $contactEmail = $contact['email'];
@endphp
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-white focus:px-3 focus:py-2">Skip to content</a>

<header class="sticky top-0 z-50 border-b border-line bg-white/95 backdrop-blur" x-data="{ open: false }" @keydown.escape.window="open = false">
    <div class="wrap flex h-16 items-center justify-between gap-4">
        <a href="{{ route('home') }}" aria-label="{{ config('app.name') }} home"><x-logo /></a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="Main">
            @foreach ($nav as [$label, $href, $active])
                <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                   class="relative px-3 py-2 text-[0.85rem] font-medium transition hover:text-brand-700 {{ $active ? 'text-navy after:absolute after:inset-x-3 after:-bottom-[11px] after:h-0.5 after:rounded-full after:bg-brand-700' : 'text-navy/85' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            @if ($isAdmin)
                <a href="{{ route('admin.dashboard') }}" class="btn-primary hidden sm:inline-flex"><x-icon name="layout-dashboard" class="h-4 w-4" /> Dashboard</a>
                <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">@csrf<button class="btn-secondary">Sign out</button></form>
            @else
                <a href="{{ route('admin.login') }}" class="btn-primary hidden sm:inline-flex"><x-icon name="user" class="h-4 w-4" /> Admin Login</a>
            @endif
            <button type="button" class="flex h-12 w-12 items-center justify-center rounded-lg border border-line bg-white text-navy hover:bg-brand-50 lg:hidden" @click="open = !open" :aria-expanded="open" aria-controls="mobile-nav" aria-label="Menu">
                <span x-show="!open"><x-icon name="menu" class="h-6 w-6" /></span><span x-show="open" x-cloak><x-icon name="x" class="h-6 w-6" /></span>
            </button>
        </div>
    </div>
    <nav id="mobile-nav" x-show="open" x-cloak x-transition.opacity class="border-t border-line bg-white px-5 pb-5 pt-2 lg:hidden" aria-label="Mobile">
        @foreach ($nav as [$label, $href, $active])
            <a href="{{ $href }}" @click="open = false" class="flex min-h-[48px] items-center border-b border-line/70 text-base font-medium {{ $active ? 'text-brand-700' : 'text-navy' }}">{{ $label }}</a>
        @endforeach
        <a href="{{ $home }}#get-app" @click="open = false" class="flex min-h-[48px] items-center border-b border-line/70 text-base font-medium text-navy">Download App</a>
        @if ($isAdmin)
            <a href="{{ route('admin.dashboard') }}" class="btn-primary btn-lg mt-4 w-full">Dashboard</a>
            <form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<button class="btn-secondary btn-lg w-full">Sign out</button></form>
        @else
            <a href="{{ route('admin.login') }}" class="btn-primary btn-lg mt-4 w-full"><x-icon name="user" class="h-4 w-4" /> Admin Login</a>
        @endif
    </nav>
</header>

<main id="main" class="overflow-x-clip">
    @unless (request()->routeIs('home'))
        <div class="wrap pt-4">
            <a href="{{ request()->routeIs('doctors.show') ? route('doctors.index') : route('home') }}" onclick="try{if(history.length>1&&document.referrer&&new URL(document.referrer).origin===location.origin){event.preventDefault();history.back();}}catch(e){}" class="inline-flex min-h-[40px] items-center gap-1.5 rounded-md border border-line bg-white px-3 text-sm font-medium text-ink-soft hover:bg-sand hover:text-ink"><x-icon name="arrow-left" class="h-4 w-4" />Back</a>
        </div>
    @endunless
    <div class="wrap"><x-flash /></div>
    @yield('content')
</main>

<footer id="contact" class="relative mt-8 scroll-mt-20 overflow-hidden bg-deep text-white/80">
    <div class="wrap relative grid gap-10 py-12 md:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1.3fr]">
        <div>
            <x-logo dark />
            <p class="mt-4 max-w-[16rem] text-sm leading-relaxed text-white/70">Your trusted partner for better healthcare.</p>
        </div>
        <nav aria-label="Quick links">
            <h2 class="text-sm font-semibold text-white">Quick Links</h2>
            <ul class="mt-4 space-y-2.5 text-sm">
                <li><a class="hover:text-white" href="{{ route('home') }}">Home</a></li>
                <li><a class="hover:text-white" href="{{ route('doctors.index') }}">Find Doctors</a></li>
                <li><a class="hover:text-white" href="{{ $home }}#specialties">Specialities</a></li>
                <li><a class="hover:text-white" href="{{ $home }}#how">How It Works</a></li>
            </ul>
        </nav>
        <nav aria-label="Company">
            <h2 class="text-sm font-semibold text-white">Company</h2>
            <ul class="mt-4 space-y-2.5 text-sm">
                <li><a class="hover:text-white" href="{{ $home }}#about">About Us</a></li>
                <li><a class="hover:text-white" href="{{ $home }}#contact">Contact Us</a></li>
                <li><a class="hover:text-white" href="{{ route('privacy') }}">Privacy Policy</a></li>
                <li><a class="hover:text-white" href="{{ route('terms') }}">Terms &amp; Conditions</a></li>
                <li><a class="hover:text-white" href="{{ route('delete-account') }}">Delete account</a></li>
                <li><a class="hover:text-white" href="{{ route('admin.login') }}">Staff sign in</a></li>
            </ul>
        </nav>
        <div>
            <h2 class="text-sm font-semibold text-white">Contact Us</h2>
            <ul class="mt-4 space-y-3 text-sm">
                @if ($contactEmail)<li class="flex items-start gap-3"><x-icon name="mail" class="mt-0.5 h-4 w-4 shrink-0 text-brand-300" /><a class="break-all hover:text-white" href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a></li>@endif
                @if ($contact['phone'])<li class="flex items-start gap-3"><x-icon name="smartphone" class="mt-0.5 h-4 w-4 shrink-0 text-brand-300" /><a class="hover:text-white" href="tel:{{ preg_replace('/[^+0-9]/', '', $contact['phone']) }}">{{ $contact['phone'] }}</a></li>@endif
                @if ($contact['address'])<li class="flex items-start gap-3"><x-icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-brand-300" /><span>{{ $contact['address'] }}</span></li>@endif
            </ul>
        </div>
    </div>
    <div class="relative border-t border-white/10">
        <p class="wrap py-5 text-center text-xs text-white/65">&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved. Not an emergency service: in an emergency call your local emergency number.</p>
    </div>
</footer>
</body>
</html>
