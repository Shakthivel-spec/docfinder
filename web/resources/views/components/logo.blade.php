@props(['dark' => false, 'class' => '', 'tagline' => false, 'size' => 'h-11'])
{{-- Engal Doctor logo (cross + doctor + swoosh, with the wordmark). Transparent PNGs built from the brand artwork by
     scripts/build-brand.php. On dark backgrounds the full-colour logo sits on a white chip, because the wordmark is dark navy. --}}
@php
    $file = $tagline ? 'brand/logo-full.png' : 'brand/logo.png';
    $ratio = $tagline ? 1100 / 378 : 900 / 308;
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center '.$class]) }}>
    <span class="{{ $dark ? 'inline-flex items-center rounded-xl bg-white px-3 py-1.5 shadow-sm ring-1 ring-black/5' : 'inline-flex items-center' }}">
        <img src="{{ asset($file) }}" alt="{{ config('app.name') }}" width="{{ (int) round(44 * $ratio) }}" height="44"
             class="{{ $size }} w-auto select-none" decoding="async">
    </span>
</span>
