/**
 * Counts a number up from 0 when it scrolls into view. The real value is already in the markup, so the page is
 * correct without JavaScript, and people who prefer reduced motion see the final number straight away.
 *
 * Usage: <span x-data="counter({ to: 12 })" x-text="value">12</span>
 */
export function counter({ to, duration = 1100 }) {
    return {
        value: to,

        init() {
            const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            if (reduced || !('IntersectionObserver' in window) || to <= 0) return;
            this.value = 0;
            const io = new IntersectionObserver((entries) => {
                if (!entries.some((e) => e.isIntersecting)) return;
                io.disconnect();
                const start = performance.now();
                const tick = (now) => {
                    const t = Math.min(1, (now - start) / duration);
                    this.value = Math.round(to * (1 - Math.pow(1 - t, 3)));
                    if (t < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            }, { threshold: 0.4 });
            io.observe(this.$el);
        },
    };
}
