@props(['name', 'src' => null, 'size' => 'h-12 w-12 text-base'])
@php($initials = collect(preg_split('/\s+/', trim(preg_replace('/^(Dr\.?|Mr\.?|Ms\.?|Mrs\.?)\s+/i', '', $name))))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''))
@if ($src)
    <img src="{{ $src }}" alt="" class="{{ $size }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <span class="{{ $size }} inline-flex shrink-0 items-center justify-center rounded-full bg-sand font-semibold text-ink-soft" aria-hidden="true">{{ $initials }}</span>
@endif
