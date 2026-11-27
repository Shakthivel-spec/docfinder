@props(['dark' => false])
{{-- Decorative background effects shared by the landing hero and the sign-in pages: a faint dot grid, pulsing rings,
     a running ECG line, floating medical icon bubbles and twinkling crosses. Pure CSS/SVG, no images, hidden from
     assistive tech, and calm for people who prefer reduced motion (see app.css). `dark` = for use over a deep-teal wash. --}}
@php
    $ink = $dark ? 'text-white' : 'text-brand-700';
    $ring = $dark ? 'border-white/20' : 'border-brand-500/25';
    $bubble = $dark ? 'border-white/25 bg-white/10 text-white' : 'border-white/80 bg-white/70 text-brand-700';
    // [icon, position, size, motion, delay (s), shown from]
    $bubbles = [
        ['stethoscope', 'left-[47%] top-[15%]', 'h-12 w-12', 'animate-float', 0, 'lg:flex'],
        ['activity', 'right-[26%] top-[7%]', 'h-11 w-11', 'animate-float-alt', 1.2, 'sm:flex'],
        ['shield', 'right-[3%] top-[34%]', 'h-12 w-12', 'animate-float-slow', .6, 'sm:flex'],
        ['heart', 'left-[51%] bottom-[34%]', 'h-10 w-10', 'animate-float-alt', 2, 'lg:flex'],
        ['calendar-check', 'right-[9%] bottom-[30%]', 'h-11 w-11', 'animate-float', 1.8, 'lg:flex'],
        ['hospital', 'left-[44%] bottom-[21%]', 'h-10 w-10', 'animate-float-slow', .3, 'xl:flex'],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 overflow-hidden '.$ink]) }} aria-hidden="true">
    {{-- Flowing paths (behind everything else) --}}
    <x-hero-paths :dark="$dark" />

    {{-- Soft colour blobs --}}
    <div class="blob -left-24 top-10 h-80 w-80 {{ $dark ? 'bg-brand-400/25' : 'bg-brand-300/30' }}"></div>
    <div class="blob -bottom-28 right-[20%] h-96 w-96 animate-drift-slow {{ $dark ? 'bg-brand-300/15' : 'bg-brand-200/40' }}"></div>

    {{-- Dot grid, fading out toward the left --}}
    <div class="absolute inset-0 opacity-[.16] [background-image:radial-gradient(currentColor_1.2px,transparent_1.6px)] [background-size:28px_28px] [mask-image:radial-gradient(ellipse_70%_80%_at_72%_50%,#000,transparent)]"></div>

    {{-- Pulsing rings behind the photo --}}
    <div class="absolute right-[14%] top-1/2 hidden h-0 w-0 lg:block">
        @foreach ([26, 38, 50] as $i => $size)
            <span class="absolute -translate-x-1/2 -translate-y-1/2 animate-ring rounded-full border {{ $ring }}" style="width:{{ $size }}rem;height:{{ $size }}rem;animation-delay:{{ $i * 0.9 }}s"></span>
        @endforeach
    </div>

    {{-- ECG line running across --}}
    <svg class="absolute inset-x-0 bottom-[19%] hidden h-20 w-full opacity-40 sm:block" viewBox="0 0 1200 120" preserveAspectRatio="none" fill="none">
        <path class="animate-ecg-run" pathLength="1000" vector-effect="non-scaling-stroke" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
              d="M0 60H180L200 60L215 30L235 95L255 15L275 60H520L540 60L555 35L575 90L595 20L615 60H900L920 60L935 32L955 92L975 18L995 60H1200"/>
    </svg>

    {{-- Floating icon bubbles --}}
    @foreach ($bubbles as [$icon, $pos, $size, $motion, $delay, $from])
        <span class="absolute {{ $pos }} {{ $size }} hidden {{ $from }} items-center justify-center rounded-2xl border backdrop-blur-md shadow-glass {{ $bubble }} {{ $motion }}" style="animation-delay:{{ $delay }}s">
            <x-icon :name="$icon" class="h-1/2 w-1/2" />
        </span>
    @endforeach

    {{-- Twinkling crosses --}}
    @foreach ([['left-[42%] top-[30%]', 0], ['right-[18%] top-[22%]', .8], ['right-[36%] bottom-[22%]', 1.5], ['left-[56%] top-[58%]', 2.2], ['right-[5%] bottom-[16%]', 1.1]] as [$pos, $delay])
        <x-icon name="plus" class="absolute {{ $pos }} hidden h-4 w-4 animate-flash opacity-60 sm:block" stroke="2.5" style="animation-delay:{{ $delay }}s" />
    @endforeach
</div>
