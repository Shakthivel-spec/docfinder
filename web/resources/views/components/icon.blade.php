@props(['name', 'class' => 'h-5 w-5', 'stroke' => 1.75])
{{-- Lucide icon (see App\Support\Icons). Decorative by default: put the meaning in nearby text or an aria-label on the control. --}}
<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="{{ $stroke }}" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes->merge(['class' => $class]) }}>{!! \App\Support\Icons::inner($name) !!}</svg>
