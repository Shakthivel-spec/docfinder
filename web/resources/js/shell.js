/**
 * App shell: the navigation sidebar.
 *
 *  - Below `lg` it is an off-canvas drawer. While closed its links are `inert`, so they cannot be reached by Tab
 *    or by a screen reader; opening it moves focus inside, Escape closes it and returns focus to the opener.
 *  - From `lg` up it is sticky and can collapse to an icon rail. The rail state lives on <html data-rail> (set by an
 *    inline script before first paint, so there is no flash) and is remembered in localStorage.
 *  - Menu groups can be folded; their state is remembered too.
 */
const store = {
    get(key, fallback) {
        try {
            const raw = window.localStorage.getItem(key);
            return raw === null ? fallback : JSON.parse(raw);
        } catch {
            return fallback;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
        } catch {
            /* private mode: the preference just won't persist */
        }
    },
};

export function shell() {
    const query = window.matchMedia('(max-width: 1023px)');

    return {
        drawer: false,
        small: query.matches,
        rail: document.documentElement.dataset.rail === '1',
        folded: store.get('nav-folded', {}),
        opener: null,

        init() {
            query.addEventListener('change', (e) => {
                this.small = e.matches;
                if (!e.matches) this.drawer = false;
            });
            this.$watch('drawer', (open) => {
                document.body.classList.toggle('overflow-hidden', open && this.small);
                if (open) {
                    this.$nextTick(() => this.$refs.drawerFirst?.focus());
                } else {
                    this.opener?.focus();
                }
            });
        },

        openDrawer(event) {
            this.opener = event?.currentTarget ?? null;
            this.drawer = true;
        },

        closeDrawer() {
            this.drawer = false;
        },

        toggleRail() {
            this.rail = !this.rail;
            if (this.rail) document.documentElement.dataset.rail = '1';
            else delete document.documentElement.dataset.rail;
            store.set('nav-rail', this.rail ? 1 : 0);
        },

        /** A group is open unless the user folded it; the rail always shows every icon. */
        isOpen(group) {
            return this.rail && !this.small ? true : !this.folded[group];
        },

        toggleGroup(group) {
            this.folded = { ...this.folded, [group]: !this.folded[group] };
            store.set('nav-folded', this.folded);
        },

        /** True when the sidebar must not be focusable: a small screen with the drawer shut. */
        get sidebarHidden() {
            return this.small && !this.drawer;
        },
    };
}
