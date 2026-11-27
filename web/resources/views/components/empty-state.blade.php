@props(['icon' => 'calendar', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'empty']) }}>
    <x-icon :name="$icon" class="h-6 w-6 text-ink-muted" />
    <h3 class="mt-3 text-base font-semibold">{{ $title }}</h3>
    @if ($text)<p class="mt-1 max-w-sm text-sm text-ink-soft">{{ $text }}</p>@endif
    @if (trim($slot))<div class="mt-5">{{ $slot }}</div>@endif
</div>
