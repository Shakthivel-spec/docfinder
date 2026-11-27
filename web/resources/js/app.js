import Alpine from 'alpinejs';
import { availabilityEditor } from './availability-editor';
import { carousel } from './carousel';
import { counter } from './counter';
import { shell } from './shell';
import { slider } from './slider';
import { slotPicker } from './slot-picker';
import { enhanceTables } from './tables';
import './effects';
import './modal';

window.Alpine = Alpine;

document.addEventListener('DOMContentLoaded', () => enhanceTables());

Alpine.data('shell', shell);
Alpine.data('carousel', carousel);
Alpine.data('counter', counter);
Alpine.data('slotPicker', slotPicker);
Alpine.data('slider', slider);
Alpine.data('availabilityEditor', availabilityEditor);

// Prevent accidental double submission of any form that opts in.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-once')) return;

    if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
    }
    form.dataset.submitting = '1';
    form.querySelectorAll('[type=submit]').forEach((btn) => {
        btn.disabled = true;
        btn.dataset.label = btn.textContent;
        btn.textContent = 'Please wait…';
    });
});

// Scroll reveal: .reveal elements fade and slide in once, when they enter the viewport.
// Without JS (or with IntersectionObserver missing) nothing is hidden, see the .js prefix in app.css.
document.addEventListener('DOMContentLoaded', () => {
    const items = document.querySelectorAll('.reveal');
    if (!('IntersectionObserver' in window)) return items.forEach((el) => el.classList.add('in'));
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
    }), { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    items.forEach((el) => io.observe(el));
});

Alpine.start();
