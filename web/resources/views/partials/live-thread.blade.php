{{-- Keeps a support conversation up to date without a page reload: every few seconds the thread is re-read and swapped in
     only when it changed (the reply box is outside the thread, so what someone is typing is never lost). Plain polling:
     works on any shared hosting, needs no websocket server and no paid vendor. Pauses while the tab is hidden. --}}
@push('scripts')
<script>
(function () {
    var box = document.querySelector('[data-live-messages]');
    if (!box) return;
    var busy = false;
    function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        fetch(location.href, { credentials: 'same-origin', headers: { Accept: 'text/html' }, cache: 'no-store' })
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) {
                if (!html) return;
                var next = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-live-messages]');
                if (next && next.innerHTML !== box.innerHTML) {
                    var nearBottom = window.innerHeight + window.scrollY >= document.body.scrollHeight - 160;
                    box.innerHTML = next.innerHTML;
                    if (nearBottom) window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
                }
            })
            .catch(function () {})
            .then(function () { busy = false; });
    }
    setInterval(refresh, {{ (int) ($interval ?? 8000) }});
    document.addEventListener('visibilitychange', refresh);
})();
</script>
@endpush
