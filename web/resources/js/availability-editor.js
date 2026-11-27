/**
 * Weekly availability editor. Holds working windows and breaks per weekday and posts them
 * as hours[i][...] / breaks[i][...]; the backend re-validates overlaps and break containment.
 */
export function availabilityEditor({ hours, breaks, canManage }) {
    return {
        canManage,
        days: [
            { id: 1, name: 'Monday' }, { id: 2, name: 'Tuesday' }, { id: 3, name: 'Wednesday' },
            { id: 4, name: 'Thursday' }, { id: 5, name: 'Friday' }, { id: 6, name: 'Saturday' }, { id: 0, name: 'Sunday' },
        ],
        hours: hours.map((h) => ({ ...h })),
        breaks: breaks.map((b) => ({ ...b })),

        rows(list, day) {
            return list.map((r, index) => ({ r, index })).filter(({ r }) => r.weekday === day);
        },
        isOpen(day) {
            return this.hours.some((h) => h.weekday === day);
        },
        toggleDay(day) {
            if (!this.canManage) return;
            if (this.isOpen(day)) {
                this.hours = this.hours.filter((h) => h.weekday !== day);
                this.breaks = this.breaks.filter((b) => b.weekday !== day);
            } else {
                this.hours.push({ weekday: day, start_time: '09:00', end_time: '17:00' });
            }
        },
        addWindow(day) {
            this.hours.push({ weekday: day, start_time: '14:00', end_time: '18:00' });
        },
        addBreak(day) {
            this.breaks.push({ weekday: day, start_time: '13:00', end_time: '14:00' });
        },
        remove(list, index) {
            this[list].splice(index, 1);
        },
        copyToAll(day) {
            const src = this.hours.filter((h) => h.weekday === day);
            const srcBreaks = this.breaks.filter((b) => b.weekday === day);
            this.days.forEach((d) => {
                if (d.id === day) return;
                this.hours = this.hours.filter((h) => h.weekday !== d.id);
                this.breaks = this.breaks.filter((b) => b.weekday !== d.id);
                src.forEach((h) => this.hours.push({ ...h, weekday: d.id }));
                srcBreaks.forEach((b) => this.breaks.push({ ...b, weekday: d.id }));
            });
        },
    };
}
