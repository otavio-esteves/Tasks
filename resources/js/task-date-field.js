const monthFormat = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const dayFormat = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'full', timeZone: 'UTC' });

function localToday() {
    const now = new Date();

    return new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));
}

function toIso(date) {
    return date.toISOString().split('T', 1)[0];
}

function normalizeDateInput(text) {
    const value = text.trim();
    const parts = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(value) ?? /^(\d{2})(\d{2})(\d{4})$/.exec(value);

    return parts ? `${parts[3]}-${parts[2].padStart(2, '0')}-${parts[1].padStart(2, '0')}` : value;
}

function addDays(date, days) {
    const result = new Date(date);
    result.setUTCDate(result.getUTCDate() + days);

    return result;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskDateField', (wire, model, live, save) => ({
        calendarOpen: false,
        focusedDay: localToday(),

        get value() {
            return wire.$get(model) ?? '';
        },

        get display() {
            const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(this.value);

            return parts ? `${parts[3]}/${parts[2]}/${parts[1]}` : this.value;
        },

        get monthTitle() {
            return monthFormat.format(this.focusedDay);
        },

        get weeks() {
            const firstOfMonth = new Date(this.focusedDay);
            firstOfMonth.setUTCDate(1);
            const start = addDays(firstOfMonth, -firstOfMonth.getUTCDay());
            const lastOfMonth = new Date(firstOfMonth);
            lastOfMonth.setUTCMonth(lastOfMonth.getUTCMonth() + 1, 0);
            const weekCount = Math.ceil((firstOfMonth.getUTCDay() + lastOfMonth.getUTCDate()) / 7);

            return Array.from({ length: weekCount }, (_, week) => Array.from({ length: 7 }, (_, weekday) => {
                const date = addDays(start, week * 7 + weekday);

                return {
                    iso: toIso(date),
                    day: date.getUTCDate(),
                    label: dayFormat.format(date),
                    inMonth: date.getUTCMonth() === this.focusedDay.getUTCMonth(),
                    selectable: date.getUTCFullYear() >= 1 && date.getUTCFullYear() <= 9999,
                };
            }));
        },

        get focusedIso() {
            return toIso(this.focusedDay);
        },

        get todayIso() {
            return toIso(localToday());
        },

        update(text) {
            const normalized = normalizeDateInput(text);

            if (normalized !== this.value) {
                wire.$set(model, normalized, false);
            }
        },

        commit(value) {
            this.update(value);
            if (save) {
                wire.$call(save);
            } else if (live) {
                wire.$refresh();
            }
        },

        enter(event) {
            if (!live && !save) return;

            event.preventDefault();
            if (event.target.value === this.display && save) {
                wire.$call(save);
            } else {
                event.target.blur();
            }
        },

        openCalendar() {
            const value = normalizeDateInput(this.$refs.field.value);
            const date = new Date(`${value}T00:00:00Z`);
            this.focusedDay = !Number.isNaN(date.getTime()) && date.getUTCFullYear() >= 1 && toIso(date) === value
                ? date
                : localToday();

            this.calendarOpen = true;
            this.$refs.calendar.showModal();
            this.positionCalendar();
            this.focusCalendarDay();
        },

        positionCalendar() {
            const calendar = this.$refs.calendar;
            const field = this.$refs.field.getBoundingClientRect();
            const width = document.documentElement.clientWidth;
            const height = document.documentElement.clientHeight;
            const gap = 8;
            const below = field.bottom + gap;
            const above = field.top - calendar.offsetHeight - gap;
            const top = below + calendar.offsetHeight <= height - gap ? below : above;

            calendar.style.left = `${Math.max(gap, Math.min(field.left, width - calendar.offsetWidth - gap))}px`;
            calendar.style.top = `${Math.max(gap, Math.min(top, height - calendar.offsetHeight - gap))}px`;
        },

        closeCalendar() {
            this.$refs.calendar.close();
            this.calendarOpen = false;
            this.$refs.field.value = this.display;
            this.$refs.trigger.focus({ preventScroll: true });
        },

        selectDate(value) {
            this.closeCalendar();
            this.commit(value);
        },

        focusCalendarDay() {
            this.$nextTick(() => {
                this.positionCalendar();
                this.$refs.calendar.querySelector(`[data-day="${this.focusedIso}"]`)?.focus({ preventScroll: true });
            });
        },

        moveDay(amount) {
            const target = addDays(this.focusedDay, amount);
            if (target.getUTCFullYear() < 1 || target.getUTCFullYear() > 9999) return;

            this.focusedDay = target;
            this.focusCalendarDay();
        },

        moveMonth(amount, focusDay = false) {
            const target = new Date(this.focusedDay);
            target.setUTCDate(1);
            target.setUTCMonth(target.getUTCMonth() + amount);
            if (target.getUTCFullYear() < 1 || target.getUTCFullYear() > 9999) return;

            const lastOfMonth = new Date(target);
            lastOfMonth.setUTCMonth(lastOfMonth.getUTCMonth() + 1, 0);
            target.setUTCDate(Math.min(this.focusedDay.getUTCDate(), lastOfMonth.getUTCDate()));
            this.focusedDay = target;

            if (focusDay) {
                this.focusCalendarDay();
            } else {
                this.$nextTick(() => this.positionCalendar());
            }
        },
    }));
});
