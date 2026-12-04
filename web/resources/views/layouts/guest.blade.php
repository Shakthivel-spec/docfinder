<!DOCTYPE html>
<html lang="en" class="site h-full">
<head>
    <meta charset="utf-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Welcome') · {{ config('app.name') }}</title>
    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="guest relative h-[100dvh] overflow-hidden bg-deep">
<div id="nav-progress" aria-hidden="true"></div>

{{-- Full-screen photo background (fixed, decorative): a blurred copy covers every edge, the sharp photo of an Indian
     doctor stands at the right and fades into it (no frame), a deep-teal wash on the left keeps the form and footer
     readable, and animated graphics (components/hero-fx) sit on top. Credit: public/images/hero/CREDITS.md --}}
<div class="fixed inset-0 -z-10 overflow-hidden bg-deep" aria-hidden="true">
    <x-doctor-illustration class="absolute inset-y-[6%] right-0 h-[88%] w-auto max-w-none opacity-40 lg:right-[2%] lg:opacity-100" aria-hidden="true" role="presentation" />
    <div class="absolute inset-0 bg-gradient-to-b from-deep/80 via-brand-900/50 to-deep/90 lg:bg-gradient-to-r lg:from-deep lg:via-brand-900/70 lg:to-deep/10"></div>
    <div class="absolute inset-x-0 bottom-0 h-1/3 bg-gradient-to-t from-deep/90 to-transparent"></div>
    <x-hero-fx dark />
</div>

{{-- Content: form card on the left, headline and feature tiles over the photo on the right (lg+). The page is exactly one
     screen tall on every device and never scrolls: spacing is fluid (app.css, "Sign-in pages"), optional lines drop out on
     short screens, and a last-resort script (below) scales the card down if some content is still taller than the screen. --}}
<div class="relative mx-auto grid h-[100dvh] max-w-[1440px] overflow-hidden lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
    <div class="flex min-h-0 flex-col">
        <header class="g-header flex items-center justify-between px-5 sm:px-10">
            <a href="{{ url('/') }}" aria-label="{{ config('app.name') }} home"><x-logo dark size="h-8" /></a>
            <a href="{{ url('/') }}" class="group inline-flex items-center gap-1.5 text-sm font-medium text-white/90 transition hover:text-white"><x-icon name="arrow-left" class="h-4 w-4 transition-transform group-hover:-translate-x-1" /> <span><span class="max-[400px]:hidden">Back to </span>website</span></a>
        </header>

        <main id="main" class="g-main flex min-h-0 flex-1 items-center px-4 sm:px-10">
            <div id="g-fit" class="g-fit mx-auto w-full max-w-[27rem]">
                <div class="g-card animate-fade-up rounded-3xl border border-white/70 bg-white/90 shadow-[0_30px_80px_-20px_rgba(4,30,32,.7)] backdrop-blur-xl">
                    <x-flash />
                    @yield('content')
                </div>
            </div>
        </main>

        <footer class="g-footer px-5 text-center text-xs text-white/75 sm:px-10">
            &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved. Not an emergency service.
        </footer>
    </div>

    <aside class="relative hidden min-h-0 lg:block" aria-hidden="true">
        <span class="glass-strong absolute right-10 top-[14%] flex animate-float items-center gap-3 rounded-xl px-4 py-3 short:top-[9%]">
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-100 text-brand-700"><x-icon name="badge-check" class="h-5 w-5" /></span>
            <span class="leading-tight"><span class="block text-sm font-semibold text-navy">Verified Doctors</span><span class="block text-xs text-ink-soft">Checked by our team</span></span>
        </span>

        <div class="absolute inset-x-0 bottom-0 p-8 xl:p-10 short:p-6">
            <h2 class="max-w-md text-[1.9rem] font-bold leading-tight tracking-tight text-white short:text-2xl">Trusted Healthcare Management</h2>
            <p class="mt-2 max-w-md text-sm leading-relaxed text-white/80 short:hidden">One secure place to run your clinic network: doctors, patients, appointments and video consultations.</p>
            <ul class="mt-5 grid grid-cols-3 gap-3 short:mt-3">
                @foreach ([
                    ['users', 'Manage Doctors & Patients'],
                    ['calendar-check', 'Appointment Management'],
                    ['video', 'Video Consultation Management'],
                ] as [$icon, $label])
                    <li class="rounded-2xl border border-white/25 bg-white/15 p-3.5 backdrop-blur-xl short:p-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/90 text-brand-700"><x-icon :name="$icon" class="h-[18px] w-[18px]" /></span>
                        <span class="mt-2.5 block text-[0.8rem] font-semibold leading-snug text-white short:mt-1.5">{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </aside>
</div>
<script>
// Last resort so the page never scrolls: if the card is still taller than the space it has (a long error message, the
// activation form on a very small phone), scale it down just enough. Normal sign-in screens fit without this.
(function () {
    var box = document.getElementById('g-fit'), main = document.getElementById('main');
    if (!box || !main) return;
    function fit() {
        box.style.transform = '';
        var cs = getComputedStyle(main), room = main.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom), need = box.offsetHeight;
        if (need > room && room > 0) box.style.transform = 'scale(' + Math.max(0.5, room / need).toFixed(3) + ')';
    }
    fit();
    addEventListener('resize', fit);
    addEventListener('load', fit);
    if (window.ResizeObserver) new ResizeObserver(fit).observe(box);
})();
</script>
</body>
</html>
