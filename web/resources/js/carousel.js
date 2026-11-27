/**
 * Hero image carousel (cross-fade). Auto-advances, pauses while hovered/focused or when the tab is hidden,
 * supports prev/next, dots, keyboard arrows and touch swipe, and does not auto-play for people who
 * prefer reduced motion.
 *
 * Usage: x-data="carousel({ count: 5, interval: 6000 })"
 */
export function carousel({ count, interval = 6000 }) {
    return {
        count,
        current: 0,
        paused: false,
        timer: null,
        touchX: null,
        reduced: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false,

        init() {
            if (!this.reduced) this.start();
            document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));
        },

        start() {
            this.stop();
            if (this.reduced || this.count < 2) return;
            this.timer = setInterval(() => {
                if (!this.paused) this.next(false);
            }, interval);
        },

        stop() {
            clearInterval(this.timer);
            this.timer = null;
        },

        go(index, restart = true) {
            this.current = (index + this.count) % this.count;
            if (restart) this.start(); // a manual move resets the auto-advance clock
        },

        next(restart = true) {
            this.go(this.current + 1, restart);
        },

        prev() {
            this.go(this.current - 1);
        },

        onTouchStart(event) {
            this.touchX = event.changedTouches[0].clientX;
        },

        onTouchEnd(event) {
            if (this.touchX === null) return;
            const dx = event.changedTouches[0].clientX - this.touchX;
            this.touchX = null;
            if (Math.abs(dx) > 40) dx < 0 ? this.next() : this.prev();
        },
    };
}
