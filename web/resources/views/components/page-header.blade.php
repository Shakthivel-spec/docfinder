@props(['title', 'subtitle' => null])
{{-- Page title, one-line description and the page's actions (the slot). Breadcrumbs are rendered by the layout.
     Inside the admin pop-up (XHR) the title is in the modal header, so nothing is rendered here. --}}
@unless (request()->ajax())
<div {{ $attributes->class('mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between') }}>
    <div class="min-w-0">
        <h1 class="page-title">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm text-ink-soft">{{ $subtitle }}</p>@endif
    </div>
    @if (trim($slot))<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
@endunless
