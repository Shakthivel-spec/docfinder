@props(['items' => []])
@if (count($items) > 1)
    <nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'mb-1.5']) }}>
        <ol class="-ml-1 flex flex-wrap items-center gap-1 text-caption text-ink-muted">
            @foreach ($items as $crumb)
                <li class="flex items-center gap-1">
                    @if (! $loop->first)<x-icon name="chevron-right" class="h-3.5 w-3.5 text-slate-300" />@endif
                    @if ($crumb['url'])
                        <a href="{{ $crumb['url'] }}" class="rounded px-1 font-medium transition hover:text-brand-700">{{ $crumb['label'] }}</a>
                    @else
                        <span class="max-w-[22rem] truncate px-1 font-semibold text-ink" aria-current="page">{{ $crumb['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
