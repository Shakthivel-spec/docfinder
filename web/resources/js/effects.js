/** Thin progress bar while moving between pages. Progressive enhancement only. */
function progress() {
    const bar = document.getElementById('nav-progress');
    if (!bar) return;
    const start = () => { bar.classList.remove('done'); bar.classList.add('on'); };
    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download') || e.metaKey || e.ctrlKey || e.shiftKey) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.hash)) return;
        start();
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented) start(); });
    // Coming back via the back/forward cache must not leave the bar stuck on.
    window.addEventListener('pageshow', () => { bar.classList.remove('on'); bar.classList.remove('done'); });
}

document.addEventListener('DOMContentLoaded', progress);
