import Alpine from 'alpinejs';
import { describeError, fetchFilterOptions } from './api';
import {
    ALL,
    activeCount,
    defaultState,
    parseUrlQuery,
    presetOf,
    toContractFilter,
    toUrlQuery,
    validateAppSelection,
} from './filter-state';
import { PRESETS, calendarDays, formatRange, monthLabel, pickDate, presetRange, shiftMonth } from './period';

// Values match the SAV-16 contract so they go to the URL and API unchanged.
export const CONTENT_TYPES = [
    { value: ALL, label: 'Semua' },
    { value: 'Video', label: 'Video' },
    { value: 'Carousel', label: 'Carousel' },
    { value: 'Singlepost', label: 'Singlepost' },
];

// Event every panel integration listens to; detail = { filter (contract filter), query }.
export const FILTER_EVENT = 'creativedesk-filter-change';
// Master options for panel-level controls (Divisi, Editor); detail = mapped /filters options.
export const OPTIONS_EVENT = 'creativedesk-filter-options';

// Dashboard shell (SAV-18) with global filter wiring (SAV-19): options from /filters, URL state, validation,
// reset, and one filter-change event for all panels.
Alpine.data('creativeDeskDashboard', (today) => {
    let onThemeChange = null;
    const defaults = defaultState(today);
    const parsed = parseUrlQuery(window.location.search, defaults);

    return {
        darkMode: document.documentElement.getAttribute('data-ck-theme') === 'dark',
        contentTypes: CONTENT_TYPES,
        presets: PRESETS,
        apps: [],
        optionsLoaded: false,
        optionsError: null,
        defaults,
        ...parsed.state,
        periodError: parsed.errors.period,
        appError: parsed.errors.app,
        preset: 'this_month',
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

            this.preset = this.periodError ? 'custom' : presetOf(this.from, this.to, today);
            this.month = this.to.slice(0, 7);
            this.$watch(
                () => [this.type, this.app, this.from, this.to, this.picking, this.periodError, this.appError].join('|'),
                () => this.apply(),
            );
            this.loadOptions();
            this.$nextTick(() => {
                if (!this.hasFilterError) {
                    this.apply();
                }
            });
        },

        destroy() {
            if (onThemeChange) {
                window.removeEventListener('creative-desk:theme-changed', onThemeChange);
                onThemeChange = null;
            }
        },

        async loadOptions() {
            this.optionsError = null;

            try {
                const options = await fetchFilterOptions();
                this.apps = options.apps;
                this.optionsLoaded = true;
                // Keep an unavailable URL app intact and surface a message instead of silently resetting it.
                this.appError = validateAppSelection(
                    this.app,
                    this.apps.map((item) => item.value),
                );
                window.dispatchEvent(new CustomEvent(OPTIONS_EVENT, { detail: options }));
            } catch (error) {
                this.optionsError = describeError(error).message;
            }
        },

        get filterErrors() {
            return [this.periodError, this.appError].filter(Boolean);
        },

        get hasFilterError() {
            return this.filterErrors.length > 0;
        },

        get filter() {
            return toContractFilter(this);
        },

        get activeFilters() {
            return activeCount(this, this.defaults, { period: this.periodError, app: this.appError });
        },

        // Keep the URL in step and tell every panel; skipped mid range pick or while a URL error is unresolved.
        apply() {
            if (this.picking || this.hasFilterError) return;

            const query = toUrlQuery(this, this.defaults);
            window.history.replaceState(window.history.state, '', `${window.location.pathname}${query ? `?${query}` : ''}`);
            window.dispatchEvent(new CustomEvent(FILTER_EVENT, { detail: { filter: this.filter, query } }));
        },

        reset() {
            this.periodError = null;
            this.appError = null;
            Object.assign(this, this.defaults, {
                preset: 'this_month',
                picking: false,
                month: this.defaults.to.slice(0, 7),
            });
            this.close();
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
            if (this.app === null) return 'Semua Apps';

            const found = this.apps.find((item) => item.value === this.app);
            if (found) return found.label;

            return this.appError || this.optionsLoaded ? 'App tidak tersedia' : 'Memuat Apps…';
        },

        selectApp(value) {
            this.appError = null;
            this.app = value;
            this.close();
        },

        get periodLabel() {
            return this.periodError ? 'Periode tidak valid' : formatRange(this.from, this.to);
        },

        selectPreset(value) {
            this.periodError = null;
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
            this.periodError = null;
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
