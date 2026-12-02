import Alpine from 'alpinejs';
import { PRESETS, calendarDays, formatRange, monthLabel, pickDate, presetRange, shiftMonth } from './period';

export const CONTENT_TYPES = [
    { value: 'all', label: 'Semua' },
    { value: 'Video', label: 'Video' },
    { value: 'Carousel', label: 'Carousel' },
    { value: 'Singlepost', label: 'Singlepost' },
];

// UI of the Dashboard shell (SAV-18). The filter here is display state only:
// options, URL state, reset and the API calls belong to SAV-19.
Alpine.data('creativeDeskDashboard', (today) => {
    let onThemeChange = null;

    return {
        darkMode: document.documentElement.getAttribute('data-ck-theme') === 'dark',
        contentTypes: CONTENT_TYPES,
        presets: PRESETS,
        // shortcut: no app options until SAV-19 loads them from the API.
        apps: [],
        type: 'all',
        app: null,
        preset: 'this_month',
        ...presetRange('this_month', today),
        picking: false,
        month: today.slice(0, 7),
        open: null,

        init() {
            this.darkMode = window.localStorage?.getItem('simarsel.createKonten.theme') === 'dark';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', this.darkMode ? 'dark' : 'light');

            onThemeChange = (event) => {
                this.darkMode = Boolean(event?.detail?.darkMode);
            };
            window.addEventListener('creative-desk:theme-changed', onThemeChange);
        },

        destroy() {
            if (onThemeChange) {
                window.removeEventListener('creative-desk:theme-changed', onThemeChange);
                onThemeChange = null;
            }
        },

        selectType(value) {
            this.type = value;
        },

        // Arrow keys move the selection inside the segmented control (radio group pattern).
        moveType(step, event) {
            const values = this.contentTypes.map((item) => item.value);
            const next = values[(values.indexOf(this.type) + step + values.length) % values.length];

            this.type = next;
            event.currentTarget.querySelector(`[data-type="${next}"]`)?.focus();
        },

        get appLabel() {
            return this.apps.find((item) => item.value === this.app)?.label ?? 'Semua';
        },

        selectApp(value) {
            this.app = value;
            this.close();
        },

        get periodLabel() {
            return formatRange(this.from, this.to);
        },

        selectPreset(value) {
            this.preset = value;
            this.picking = false;

            if (value !== 'custom') {
                Object.assign(this, presetRange(value, today));
                this.month = this.to.slice(0, 7);
                this.close();
            }
        },

        get monthName() {
            return monthLabel(this.month);
        },

        get days() {
            return calendarDays(this.month);
        },

        shiftMonth(delta) {
            this.month = shiftMonth(this.month, delta);
        },

        pick(date) {
            this.preset = 'custom';
            Object.assign(this, pickDate(this, date));
        },

        inRange(date) {
            return date >= this.from && date <= this.to;
        },

        toggle(name) {
            this.open = this.open === name ? null : name;
        },

        // Escape and outside clicks close the panel; Escape also returns focus to its trigger.
        close(focus = false) {
            const name = this.open;
            this.open = null;
            this.picking = false;

            if (focus && name) {
                this.$refs[`${name}Trigger`]?.focus();
            }
        },
    };
});
