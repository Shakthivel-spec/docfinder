{{-- Fragment returned for XHR requests: an admin form shown inside the pop-up (see resources/js/modal.js). --}}
<div data-modal-content>
    <header class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
        <h2 class="text-lg font-semibold tracking-tight" id="modal-title">@yield('title')</h2>
        <button type="button" data-modal-close class="flex h-10 w-10 items-center justify-center rounded-md text-ink-muted hover:bg-sand" aria-label="Close">
            <x-icon name="x" class="h-5 w-5" />
        </button>
    </header>
    <div class="px-5 py-5" data-modal-body>
        <div data-modal-alert class="alert-error mb-4 hidden" role="alert"></div>
        @yield('content')
    </div>
</div>
