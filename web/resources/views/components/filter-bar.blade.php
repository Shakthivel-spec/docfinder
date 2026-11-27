@props(['reset', 'active' => 0, 'apply' => 'Filter'])
{{-- GET filter form, collapsed behind a slim "Filters" bar on every screen size (it opens by itself when a filter is
     already applied, so the active state is never hidden). Put the fields in the slot; Apply / Reset are added for you.
     Fields and buttons are compact (sizes in app.css under .filter-fields). --}}
<form method="GET" role="search" x-data="{ open: {{ $active ? 'true' : 'false' }} }" {{ $attributes->class('filter-bar card mb-4 overflow-hidden') }}>
    <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-2 text-left transition hover:bg-brand-50/60" @click="open = !open" :aria-expanded="open" aria-controls="filter-fields">
        <span class="flex items-center gap-2.5 text-sm font-medium text-ink">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><x-icon name="filter" class="h-4 w-4" /></span>
            Filters
            @if ($active)<span class="rounded-full bg-brand-700 px-2 py-0.5 text-xs font-semibold text-white">{{ $active }}</span>@endif
        </span>
        <x-icon name="chevron-down" class="h-4 w-4 text-ink-muted transition-transform duration-200" ::class="open ? 'rotate-180' : ''" />
    </button>
    <div id="filter-fields" x-show="open" x-cloak x-transition.opacity.duration.150ms class="border-t border-line px-4 pb-3 pt-3">
        <div class="flex flex-wrap items-end gap-3">
            <div class="filter-fields contents">{{ $slot }}</div>
            <div class="flex items-end gap-2">
                <button class="btn-primary">{{ $apply }}</button>
                <a href="{{ $reset }}" class="btn-secondary">Reset</a>
            </div>
        </div>
    </div>
</form>
