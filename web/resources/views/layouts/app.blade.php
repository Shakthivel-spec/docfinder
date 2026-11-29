<!DOCTYPE html>
<html lang="en" class="admin h-full">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }} {{ ucfirst(auth()->user()?->role->value ?? 'Admin') }}</title>
    {{-- Before first paint: enable JS-only effects and restore the sidebar rail, so nothing jumps. --}}
    <script>document.documentElement.classList.add('js');try{if(JSON.parse(localStorage.getItem('nav-rail'))===1)document.documentElement.dataset.rail='1'}catch(e){}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full">
@php
    $user = auth()->user();
    $home = route($user->role->homeRoute());
    $area = ucfirst($user->role->value);
    $inboxRoute = $user->role->value.'.inbox.index';
    $unreadNotes = $user->unreadNotifications()->count();
    $groups = \App\Support\Navigation::grouped($user);
    $crumbs = \App\Support\Navigation::breadcrumbs($user, $__env->yieldContent('title'));
    // "Back": the page one level up (the last crumb that is a link); none on the dashboard itself.
    $backUrl = $crumbs ? (collect($crumbs)->reverse()->first(fn ($c) => $c['url'])['url'] ?? $home) : null;
    // The top-bar search reuses the appointments list's own search.
    $search = $user->hasPermission('manage_appointments')
        ? ['url' => route('admin.appointments.index'), 'placeholder' => 'Search appointments by reference, patient or doctor', 'label' => 'Search appointments']
        : ($user->isDoctor() ? ['url' => route('doctor.appointments.index'), 'placeholder' => 'Search your appointments by reference or patient', 'label' => 'Search appointments'] : null);
@endphp
<div id="nav-progress" aria-hidden="true"></div>
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded-md focus:bg-white focus:px-3 focus:py-2">Skip to content</a>

<div x-data="shell()" @keydown.escape.window="closeDrawer()" class="min-h-full lg:flex">
    {{-- Phone top bar: the console navigates with a drawer (too many destinations for a tab bar). --}}
    <header class="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-white px-3 lg:hidden">
        @if ($backUrl)
            <a href="{{ $backUrl }}" data-back class="flex h-11 w-11 items-center justify-center rounded-md text-ink-soft hover:bg-sand" aria-label="Back"><x-icon name="arrow-left" class="h-6 w-6" /></a>
        @endif
        <button type="button" class="flex h-11 w-11 items-center justify-center rounded-md text-ink-soft hover:bg-sand" @click="openDrawer($event)" aria-label="Open menu" :aria-expanded="drawer">
            <x-icon name="menu" class="h-6 w-6" />
        </button>
        <a href="{{ $home }}" class="flex items-center gap-2 font-semibold"><img src="{{ asset('brand/mark.png') }}" alt="" width="28" height="28" class="h-7 w-7 object-contain">{{ config('app.name') }} <span class="font-normal text-ink-muted">{{ $area }}</span></a>
        <a href="{{ route($inboxRoute) }}" class="relative ml-auto flex h-11 w-11 items-center justify-center rounded-md text-ink-soft hover:bg-sand" aria-label="Notifications{{ $unreadNotes ? ', '.$unreadNotes.' unread' : '' }}" data-bell>
            <x-icon name="bell" class="h-5 w-5" />@if ($unreadNotes)<span class="absolute right-1.5 top-1.5 min-w-[1.1rem] rounded-full bg-brand-700 px-1 text-center text-[0.65rem] font-semibold leading-[1.1rem] text-white">{{ $unreadNotes > 99 ? '99+' : $unreadNotes }}</span>@endif
        </a>
    </header>

    {{-- Backdrop (drawer only) --}}
    <div x-show="drawer" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-ink/40 lg:hidden" @click="closeDrawer()" aria-hidden="true"></div>

    {{-- Sidebar. Sticky on desktop (collapsible to an icon rail), a drawer below lg. --}}
    <aside id="sidebar"
           class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col border-r border-line bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:z-20 lg:h-screen lg:shrink-0 lg:translate-x-0"
           :class="{ 'translate-x-0': drawer }"
           :inert="sidebarHidden"
           :role="small ? 'dialog' : null" :aria-modal="small && drawer ? 'true' : null" aria-label="Navigation">
        <div class="rail-center flex h-14 shrink-0 items-center justify-between border-b border-line px-4 short:h-12">
            <a href="{{ $home }}" class="flex items-center gap-2 font-semibold tracking-tight" title="{{ config('app.name') }}">
                <img src="{{ asset('brand/mark.png') }}" alt="" width="32" height="32" class="h-8 w-8 shrink-0 object-contain">
                <span class="rail-hide">{{ config('app.name') }}</span>
                <span class="rail-hide text-xs font-normal text-ink-muted">{{ $area }}</span>
            </a>
            <button type="button" class="flex h-11 w-11 items-center justify-center rounded-md text-ink-muted hover:bg-sand lg:hidden" @click="closeDrawer()" aria-label="Close menu"><x-icon name="x" class="h-6 w-6" /></button>
        </div>

        <nav class="nav-scroll flex-1 overflow-y-auto px-3 pb-3" aria-label="Main">
            @foreach ($groups as $group)
                @php($gk = $group['title'] ?? '')
                <div>
                    @if ($gk !== '')
                        <button type="button" class="nav-heading rail-hide" @click="toggleGroup(@js($gk))" :aria-expanded="isOpen(@js($gk)) ? 'true' : 'false'">
                            <span>{{ $gk }}</span>
                            <span class="transition-transform" :class="isOpen(@js($gk)) ? '' : '-rotate-90'"><x-icon name="chevron-down" class="h-3.5 w-3.5" /></span>
                        </button>
                        <div class="rail-only mx-3 my-2 border-t border-line"></div>
                    @endif
                    <div class="space-y-0.5 {{ $gk === '' ? 'mt-3' : '' }}" x-show="isOpen(@js($gk))">
                        @foreach ($group['items'] as $item)
                            @php($active = request()->routeIs($item['match']))
                            <a href="{{ route($item['route']) }}" class="nav-link rail-center {{ $active ? 'nav-link-active' : '' }}" title="{{ $item['label'] }}"
                               @if ($active) aria-current="page" @endif
                               @if ($loop->parent->first && $loop->first) x-ref="drawerFirst" @endif>
                                <span class="nav-ico bg-{{ $item['tone'] }}-100 text-{{ $item['tone'] }}-700"><x-icon :name="$item['icon']" class="h-4 w-4" /></span>
                                <span class="rail-hide flex-1 truncate">{{ $item['label'] }}</span>
                                @if (! empty($item['badge']))<span class="rail-hide rounded-full bg-brand-700 px-2 py-0.5 text-xs font-semibold text-white" aria-label="{{ $item['badge'] }} unread">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div class="shrink-0 border-t border-line p-3 short:p-2">
            <div class="rail-center flex items-center gap-3 p-1">
                <a href="{{ route('account.profile') }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-md hover:bg-sand" title="My profile and photo">
                    <x-avatar :name="$user->name" :src="$user->photoUrl()" size="h-8 w-8 text-xs" />
                    <div class="rail-hide min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                        <p class="truncate text-xs text-ink-muted">{{ $user->email }}</p>
                    </div>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="rail-hide">
                    @csrf
                    <button class="flex h-10 w-10 items-center justify-center rounded-md text-ink-muted hover:bg-sand hover:text-ink" title="Sign out" aria-label="Sign out">
                        <x-icon name="logout" />
                    </button>
                </form>
            </div>
            {{-- In the collapsed rail the sign-out button must stay reachable --}}
            <form method="POST" action="{{ route('logout') }}" class="rail-only">
                @csrf
                <button class="mx-auto mt-1 flex h-10 w-10 items-center justify-center rounded-md text-ink-muted hover:bg-sand hover:text-ink" title="Sign out" aria-label="Sign out"><x-icon name="logout" /></button>
            </form>
        </div>
    </aside>

    <div class="min-w-0 flex-1">
        {{-- Desktop top bar --}}
        <div class="sticky top-0 z-20 hidden h-14 items-center gap-4 border-b border-line bg-white px-6 lg:flex xl:px-10">
            <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-ink-muted hover:bg-sand hover:text-ink" @click="toggleRail()" :aria-label="rail ? 'Expand sidebar' : 'Collapse sidebar'" :aria-pressed="rail">
                <x-icon name="panel-left-close" class="h-5 w-5" />
            </button>

            @if ($search)
                <form method="GET" action="{{ $search['url'] }}" class="relative w-full max-w-lg" role="search">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input type="search" name="q" placeholder="{{ $search['placeholder'] }}" class="input !min-h-[36px] !pl-9" aria-label="{{ $search['label'] }}">
                </form>
            @endif

            <p class="ml-auto text-sm text-ink-soft tnum">{{ now($user->displayTimezone())->format('l, j F Y') }}</p>
            <a href="{{ route($inboxRoute) }}" class="relative flex h-9 w-9 items-center justify-center rounded-md text-ink-soft hover:bg-sand" aria-label="Notifications{{ $unreadNotes ? ', '.$unreadNotes.' unread' : '' }}" data-bell>
                <x-icon name="bell" class="h-5 w-5" />@if ($unreadNotes)<span class="absolute -right-0.5 -top-0.5 min-w-[1.1rem] rounded-full bg-brand-700 px-1 text-center text-[0.65rem] font-semibold leading-[1.1rem] text-white">{{ $unreadNotes > 99 ? '99+' : $unreadNotes }}</span>@endif
            </a>
        </div>

        <main id="main">
            <div class="mx-auto w-full max-w-[1680px] px-4 py-4 sm:px-6 lg:py-4 xl:px-10">
                @if ($backUrl)
                    <div class="mb-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <a href="{{ $backUrl }}" data-back class="inline-flex min-h-[36px] items-center gap-1.5 rounded-md border border-line bg-white px-3 text-sm font-medium text-ink-soft hover:bg-sand hover:text-ink"><x-icon name="arrow-left" class="h-4 w-4" />Back</a>
                        <x-breadcrumbs :items="$crumbs" class="!mb-0" />
                    </div>
                @endif
                <x-flash />
                @include('partials.upcoming-banner')
                @yield('content')
            </div>
        </main>
    </div>
</div>
<script>
// Back goes to the page the visitor really came from (when it is on this site); otherwise to the parent page in the link.
document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-back]');
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    try {
        if (history.length > 1 && document.referrer && new URL(document.referrer).origin === location.origin && document.referrer !== location.href) { e.preventDefault(); history.back(); }
    } catch (err) { /* follow the link */ }
});
</script>
@stack('scripts')
</body>
</html>
