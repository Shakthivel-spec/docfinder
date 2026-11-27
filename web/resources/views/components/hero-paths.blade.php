@props(['dark' => false])
{{-- Flowing background paths (the "Background Paths" hero look): two mirrored fans of thin curves whose strokes draw themselves
     and fade, all different speeds. Pure SVG + CSS (app.css .hero-path), decorative, calm under prefers-reduced-motion. --}}
@php
    $paths = [];
    for ($i = 0; $i < 22; $i++) {
        $y = 40 + $i * 14;
        $paths[] = [
            // a long S-curve that fans out as $i grows
            'd' => sprintf('M-60 %d C 160 %d, 300 %d, 520 %d S 880 %d, 1260 %d', $y, $y - 130 + $i * 6, $y + 150 - $i * 5, $y + 20 + $i * 4, $y - 90 + $i * 5, $y + 70 + $i * 7),
            'w' => round(0.5 + $i * 0.035, 2),
            'o' => round(0.16 + $i * 0.012, 2),
            'delay' => round(-($i * 0.97), 2),
            'dur' => 12 + ($i % 7) * 2,
        ];
    }
@endphp
<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 overflow-hidden '.($dark ? 'text-white' : 'text-brand-600')]) }} aria-hidden="true">
    <svg class="absolute inset-0 h-full w-full" viewBox="0 0 1200 520" preserveAspectRatio="xMidYMid slice" fill="none">
        @foreach ($paths as $p)
            <path class="hero-path" pathLength="1" d="{{ $p['d'] }}" stroke-width="{{ $p['w'] }}" style="opacity:{{ $p['o'] }};animation-delay:{{ $p['delay'] }}s;animation-duration:{{ $p['dur'] }}s" />
        @endforeach
        <g transform="translate(1200 520) rotate(180)">
            @foreach ($paths as $p)
                <path class="hero-path" pathLength="1" d="{{ $p['d'] }}" stroke-width="{{ $p['w'] }}" style="opacity:{{ $p['o'] * .8 }};animation-delay:{{ $p['delay'] - 4 }}s;animation-duration:{{ $p['dur'] + 3 }}s" />
            @endforeach
        </g>
    </svg>
</div>
