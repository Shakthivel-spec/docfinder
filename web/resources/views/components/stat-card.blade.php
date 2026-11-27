@props(['label', 'value', 'icon' => 'chart', 'hint' => null, 'href' => null])
{{-- One figure. Pass `href` to make the whole tile a link (a count that drills into its list). --}}
<div {{ $attributes->class(['card-pad relative !p-4', 'hover:border-ink-muted' => $href]) }}>
    <p class="truncate text-sm text-ink-soft">
        @if ($href)<a href="{{ $href }}" class="rounded after:absolute after:inset-0 after:rounded-lg">{{ $label }}</a>@else{{ $label }}@endif
    </p>
    <p class="stat-value mt-1">{{ is_numeric($value) ? number_format($value) : $value }}</p>
    @if ($hint)<p class="mt-0.5 truncate text-caption text-ink-muted">{{ $hint }}</p>@endif
</div>
