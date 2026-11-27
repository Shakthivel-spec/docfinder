// Admin add/edit forms open in a pop-up instead of a separate page.
//
//   <a data-modal href="/admin/doctors/create">Add doctor</a>
//
// The server returns the form as a fragment for XHR requests (layouts/modal.blade.php). Submitting is done with fetch():
// validation errors (422 JSON) are shown next to their fields inside the pop-up, a successful save reloads the page you
// came from (so the list is fresh and the flash message shows). Without JS the link is a normal link to the full page.

let dialog;
let opener = null;

function ensureDialog() {
    if (dialog) return dialog;
    dialog = document.createElement('dialog');
    dialog.id = 'app-modal';
    dialog.setAttribute('aria-labelledby', 'modal-title');
    dialog.className = 'm-auto w-[calc(100%-1.5rem)] max-w-3xl overflow-hidden rounded-xl border border-line bg-white p-0 text-ink shadow-2xl backdrop:bg-black/45';
    dialog.innerHTML = '<div data-modal-scroll class="max-h-[90vh] overflow-y-auto"></div>';
    document.body.appendChild(dialog);

    // Click on the backdrop (the dialog element itself) closes it.
    dialog.addEventListener('mousedown', (e) => { if (e.target === dialog) close(); });
    dialog.addEventListener('close', () => { opener?.focus?.(); opener = null; });
    dialog.addEventListener('click', (e) => {
        const closer = e.target.closest('[data-modal-close]');
        if (closer) { e.preventDefault(); close(); }
    });
    dialog.addEventListener('submit', submit);
    return dialog;
}

const scroller = () => dialog.querySelector('[data-modal-scroll]');
function close() { if (dialog?.open) dialog.close(); }

function show(html) {
    scroller().innerHTML = html;
    // A form inside the pop-up is handled here, not by the page-level double-submit guard.
    scroller().querySelectorAll('form[data-once]').forEach((f) => f.removeAttribute('data-once'));
    window.Alpine?.initTree(scroller());
    const first = scroller().querySelector('input:not([type=hidden]):not([type=file]), select, textarea');
    first?.focus({ preventScroll: true });
}

async function open(link) {
    ensureDialog();
    opener = link;
    scroller().innerHTML = '<p class="p-8 text-center text-sm text-ink-muted" role="status">Loading…</p>';
    if (!dialog.open) dialog.showModal();
    try {
        const res = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
        if (res.redirected && !res.url.startsWith(location.origin)) throw new Error('left');
        if (!res.ok) throw new Error(String(res.status));
        const html = await res.text();
        // A session that expired answers with the sign-in page: fall back to a normal navigation.
        if (!html.includes('data-modal-content')) { location.href = link.href; return; }
        show(html);
    } catch {
        close();
        location.href = link.href; // graceful fallback: the full page
    }
}

function clearErrors(form) {
    form.querySelectorAll('.js-field-error').forEach((n) => n.remove());
    form.querySelectorAll('[aria-invalid=true]').forEach((n) => { n.setAttribute('aria-invalid', 'false'); n.classList.remove('input-error'); });
    const alert = dialog.querySelector('[data-modal-alert]');
    if (alert) { alert.classList.add('hidden'); alert.textContent = ''; }
}

function banner(message) {
    const alert = dialog.querySelector('[data-modal-alert]');
    if (!alert) return;
    alert.textContent = message;
    alert.classList.remove('hidden');
    scroller().scrollTo({ top: 0, behavior: 'smooth' });
}

function showErrors(form, errors, message) {
    let firstField = null;
    Object.entries(errors || {}).forEach(([key, messages]) => {
        const base = key.split('.')[0];
        const field = form.querySelector(`[name="${key}"], [name="${base}"], [name="${base}[]"]`);
        const text = Array.isArray(messages) ? messages[0] : String(messages);
        if (!field) { banner(text); return; }
        field.setAttribute('aria-invalid', 'true');
        if (field.matches('input, select, textarea')) field.classList.add('input-error');
        const p = document.createElement('p');
        p.className = 'field-error js-field-error';
        p.textContent = text;
        // After the field's wrapper (the relative box of x-field), or after the fieldset for checkbox groups.
        const anchor = field.closest('fieldset') || field.closest('.relative') || field;
        anchor.insertAdjacentElement('afterend', p);
        firstField ??= field;
    });
    banner(message || 'Please fix the highlighted fields.');
    firstField?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    firstField?.focus?.({ preventScroll: true });
}

async function submit(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    event.preventDefault();
    if (form.dataset.busy === '1') return; // double click
    form.dataset.busy = '1';
    clearErrors(form);

    const buttons = [...form.querySelectorAll('[type=submit], button:not([type])')];
    const labels = buttons.map((b) => b.textContent);
    buttons.forEach((b) => { b.disabled = true; b.textContent = 'Saving…'; });
    const restore = () => { form.dataset.busy = ''; buttons.forEach((b, i) => { b.disabled = false; b.textContent = labels[i]; }); };

    try {
        const res = await fetch(form.action, {
            method: 'POST', // PUT / PATCH arrive as _method in the form data
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
            },
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.redirect) { location.reload(); return; }
        if (res.status === 422) { restore(); showErrors(form, data.errors, data.message); return; }
        if (res.status === 419 || res.status === 401) { banner('Your session expired. Reload the page and sign in again.'); restore(); return; }
        banner(data.message || 'Something went wrong. Please try again.');
    } catch {
        banner('Could not reach the server. Check your connection and try again.');
    }
    restore();
}

document.addEventListener('click', (e) => {
    const link = e.target.closest?.('a[data-modal]');
    if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    open(link);
});
