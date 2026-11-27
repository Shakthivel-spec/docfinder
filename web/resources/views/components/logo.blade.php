@props(['dark' => false, 'class' => ''])
{{-- DocFinder mark: a rounded teal medical cross with a lighter inner cross, plus the wordmark. --}}
@php($gid = 'lg'.substr(md5(uniqid('', true)), 0, 6))
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 '.$class]) }}>
    <svg viewBox="0 0 40 40" class="h-9 w-9 shrink-0" aria-hidden="true">
        <defs><linearGradient id="{{ $gid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{{ $dark ? '#7fe3d6' : '#2fc4b2' }}"/><stop offset="1" stop-color="{{ $dark ? '#2fb7a6' : '#0b7f76' }}"/></linearGradient></defs>
        <path d="M15 3h10a3 3 0 0 1 3 3v6.5a.5.5 0 0 0 .5.5H35a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3h-6.5a.5.5 0 0 0-.5.5V34a3 3 0 0 1-3 3H15a3 3 0 0 1-3-3v-6.5a.5.5 0 0 0-.5-.5H5a3 3 0 0 1-3-3v-8a3 3 0 0 1 3-3h6.5a.5.5 0 0 0 .5-.5V6a3 3 0 0 1 3-3Z" fill="url(#{{ $gid }})"/>
        <path d="M18 12h4v6h6v4h-6v6h-4v-6h-6v-4h6v-6Z" fill="#fff" fill-opacity=".92"/>
    </svg>
    <span class="text-[1.4rem] font-bold leading-none tracking-tight {{ $dark ? 'text-white' : 'text-navy' }}">{{ config('app.name') }}</span>
</span>
