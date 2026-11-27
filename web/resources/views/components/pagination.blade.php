@props(['paginator', 'perPage' => true])
{{-- List footer: "Showing a-b of n", a records-per-page selector (keeps the active filters) and branded page links. --}}
@if ($paginator->total() > 0)
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $from = max(1, $current - 2);
        $to = min($last, $current + 2);
        $sizes = collect(\App\Http\Controllers\Controller::PER_PAGE_OPTIONS)->push($paginator->perPage())->unique()->sort()->values();
        $keep = collect(request()->except(['page', 'per_page']))->filter(fn ($v) => is_scalar($v) && $v !== '' && $v !== null);
    @endphp
    <div class="mt-5 flex flex-col gap-3 text-sm sm:flex-row sm:items-center sm:justify-between">
        <p class="text-ink-soft tnum">Showing <strong class="text-ink">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> of <strong class="text-ink">{{ number_format($paginator->total()) }}</strong></p>

        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            @if ($perPage)
                <form method="GET" class="flex items-center gap-2 text-ink-soft">
                    @foreach ($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <label for="per-page">Per page</label>
                    <select id="per-page" name="per_page" class="input !min-h-[36px] !w-auto !py-1 !pr-8 text-sm" onchange="this.form.submit()">
                        @foreach ($sizes as $size)<option value="{{ $size }}" @selected($size === $paginator->perPage())>{{ $size }}</option>@endforeach
                    </select>
                    <noscript><button class="btn-secondary btn-sm">Apply</button></noscript>
                </form>
            @endif

            @if ($last > 1)
                <nav aria-label="Pagination" class="flex items-center gap-1">
                    @if ($paginator->onFirstPage())
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-300" aria-hidden="true"><x-icon name="chevron-left" class="h-4 w-4" /></span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-brand-200 hover:bg-paper" aria-label="Previous page"><x-icon name="chevron-left" class="h-4 w-4" /></a>
                    @endif

                    @if ($from > 1)
                        <a href="{{ $paginator->url(1) }}" class="flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-2 tnum hover:border-brand-200 hover:bg-paper">1</a>
                        @if ($from > 2)<span class="px-1 text-slate-400" aria-hidden="true">…</span>@endif
                    @endif
                    @for ($p = $from; $p <= $to; $p++)
                        @if ($p === $current)
                            <span aria-current="page" class="flex h-9 min-w-9 items-center justify-center rounded-lg bg-brand-700 px-2 font-semibold text-white shadow-clay tnum">{{ $p }}</span>
                        @else
                            <a href="{{ $paginator->url($p) }}" class="flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-2 tnum transition hover:border-brand-200 hover:bg-paper" aria-label="Page {{ $p }}">{{ $p }}</a>
                        @endif
                    @endfor
                    @if ($to < $last)
                        @if ($to < $last - 1)<span class="px-1 text-slate-400" aria-hidden="true">…</span>@endif
                        <a href="{{ $paginator->url($last) }}" class="flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-2 tnum hover:border-brand-200 hover:bg-paper">{{ $last }}</a>
                    @endif

                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-brand-200 hover:bg-paper" aria-label="Next page"><x-icon name="chevron-right" class="h-4 w-4" /></a>
                    @else
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-300" aria-hidden="true"><x-icon name="chevron-right" class="h-4 w-4" /></span>
                    @endif
                </nav>
            @endif
        </div>
    </div>
@endif
