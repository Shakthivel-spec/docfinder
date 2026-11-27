/**
 * Date + slot picker. All availability comes from the backend (AvailabilityService, through the public
 * /api/v1/doctors/{id}/dates and /slots endpoints); this component only renders it and never decides
 * what is bookable. The server re-checks the chosen slot inside a locked transaction when booking.
 *
 * Usage: x-data="slotPicker({ datesUrl, slotsUrl, timezone })"
 */
export function slotPicker({ datesUrl, slotsUrl, timezone }) {
    return {
        timezone,
        dates: [],
        date: null,
        slots: [],
        selected: null,
        loadingDates: true,
        loadingSlots: false,
        error: null,

        async init() {
            await this.loadDates();
        },

        async request(url) {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('Could not load availability. Please try again.');
            return response.json();
        },

        async loadDates() {
            this.loadingDates = true;
            this.error = null;
            try {
                this.dates = (await this.request(datesUrl)).data;
                if (this.dates.length) await this.pickDate(this.dates[0].date);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loadingDates = false;
            }
        },

        async pickDate(date) {
            this.date = date;
            this.selected = null;
            this.loadingSlots = true;
            this.error = null;
            try {
                const separator = slotsUrl.includes('?') ? '&' : '?';
                this.slots = (await this.request(`${slotsUrl}${separator}date=${date}`)).data;
            } catch (e) {
                this.error = e.message;
                this.slots = [];
            } finally {
                this.loadingSlots = false;
            }
        },

        pickSlot(slot) {
            if (slot.available) this.selected = slot;
        },

        slotClass(slot) {
            if (this.selected && this.selected.starts_at === slot.starts_at) return 'slot-selected';
            return { available: 'slot-available', booked: 'slot-booked', unavailable: 'slot-unavailable' }[slot.state];
        },

        formatDate(date) {
            const d = new Date(`${date}T12:00:00`);
            return {
                weekday: d.toLocaleDateString(undefined, { weekday: 'short' }),
                day: d.getDate(),
                month: d.toLocaleDateString(undefined, { month: 'short' }),
            };
        },

        get availableSlots() {
            // Booked and unavailable slots are never offered.
            return this.slots.filter((s) => s.available);
        },
    };
}
