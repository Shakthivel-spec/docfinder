@props(['series', 'unit' => 'appointments', 'height' => 'h-44', 'period' => 'day'])
{{-- Daily bar chart. $series: list of ['label' => 'Oct 18', 'count' => 3].
     Bars are focusable and show their value on hover, focus and tap; a hidden table gives screen readers the same data. --}}
@php
    $rows = array_values($series);
    $n = count($rows);
    $max = max(1, (int) collect($rows)->max('count'));
    $top = $max <= 4 ? 4 : (int) (ceil($max / 4) * 4); // axis tops out on a multiple of 4 so the mid line is a whole number
    $step = $n > 16 ? 5 : ($n > 8 ? 2 : 1);
@endphp
<figure {{ $attributes }}>
    <div class="flex gap-3">
        <div class="flex {{ $height }} flex-col justify-between text-caption text-ink-muted" style="font-variant-numeric: tabular-nums" aria-hidden="true">
            <span>{{ $top }}</span><span>{{ $top / 2 }}</span><span>0</span>
        </div>
        <div class="relative min-w-0 flex-1">
            <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                <div class="border-t border-slate-100"></div><div class="border-t border-slate-100"></div><div class="border-t border-slate-200"></div>
            </div>
            <ul class="relative flex {{ $height }} items-end gap-1 sm:gap-1.5">
                @foreach ($rows as $i => $day)
                    <li class="group relative flex h-full min-w-0 flex-1 items-end rounded-t-md outline-none focus-visible:ring-2 focus-visible:ring-brand-500" tabindex="0"
                        aria-label="{{ $day['label'] }}: {{ $day['count'] }} {{ $unit }}">
                        <div class="w-full rounded-t-md bg-brand-500 transition-colors group-hover:bg-brand-700 group-focus-visible:bg-brand-700"
                             style="height: {{ $day['count'] > 0 ? max(3, $day['count'] / $top * 100) : 0 }}%"></div>
                        <span class="pointer-events-none absolute -top-9 left-1/2 z-10 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2 py-1 text-caption text-white shadow group-hover:block group-focus-visible:block" aria-hidden="true">{{ $day['label'] }}: {{ $day['count'] }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-2 flex gap-1.5 text-caption text-ink-muted max-sm:hidden" aria-hidden="true">
                @foreach ($rows as $i => $day)
                    <span class="min-w-0 flex-1 text-center">{{ $i % $step === 0 ? $day['label'] : '' }}</span>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-caption text-ink-muted sm:hidden" aria-hidden="true">
                <span>{{ $rows[0]['label'] ?? '' }}</span><span>{{ $rows[$n - 1]['label'] ?? '' }}</span>
            </div>
        </div>
    </div>
    <table class="sr-only">
        <caption>{{ ucfirst($unit) }} per {{ $period }}</caption>
        <thead><tr><th>{{ ucfirst($period) }}</th><th>{{ ucfirst($unit) }}</th></tr></thead>
        <tbody>@foreach ($rows as $day)<tr><td>{{ $day['label'] }}</td><td>{{ $day['count'] }}</td></tr>@endforeach</tbody>
    </table>
</figure>
