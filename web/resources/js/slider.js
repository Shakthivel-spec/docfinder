/**
 * Scroll-snap slider with previous/next buttons and pagination dots.
 * The track is a normal horizontally scrollable element (touch, trackpad and keyboard scrolling keep working);
 * this component only adds the buttons and keeps the dots in sync.
 *
 * Usage: x-data="slider()" with an element marked x-ref="track" holding the slides.
 */
export function slider() {
    return {
        page: 0,
        pages: 1,

        init() {
            this.$nextTick(() => this.measure());
            window.addEventListener('resize', () => this.measure());
            this.$refs.track.addEventListener('scroll', () => this.sync(), { passive: true });
        },

        measure() {
            const t = this.$refs.track;
            this.pages = Math.max(1, Math.ceil((t.scrollWidth - 4) / t.clientWidth));
            this.sync();
        },

        sync() {
            const t = this.$refs.track;
            const max = t.scrollWidth - t.clientWidth;
            this.page = max <= 0 ? 0 : Math.round((t.scrollLeft / max) * (this.pages - 1));
        },

        go(page) {
            const t = this.$refs.track;
            const max = t.scrollWidth - t.clientWidth;
            t.scrollTo({ left: this.pages <= 1 ? 0 : (max * page) / (this.pages - 1), behavior: 'smooth' });
        },

        next() {
            this.go(Math.min(this.pages - 1, this.page + 1));
        },

        prev() {
            this.go(Math.max(0, this.page - 1));
        },

        get canPrev() {
            return this.page > 0;
        },

        get canNext() {
            return this.page < this.pages - 1;
        },
    };
}
