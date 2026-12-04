// Global filter state of the CreativeDesk Dashboard (SAV-19): URL state, defaults, validation, reset count,
// and the contract filter sent to every panel. Pure: no DOM, no fetch. Parameter names follow SAV-16 so the
// page URL and the API query are the same, e.g. ?date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video.
import { PRESETS, presetRange } from './period';
import { toQueryString } from './filter-contract';

export const ALL = 'all';
export const TYPES = ['Video', 'Carousel', 'Singlepost'];

const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const APP_ID_PATTERN = /^app:\d+$/;

export const APP_UNAVAILABLE_MESSAGE = 'App tidak tersedia. Pilih ulang.';

export const defaultState = (today) => ({ type: ALL, app: null, ...presetRange('this_month', today) });

// Verify YYYY-MM-DD is a real calendar date (rejects e.g. 2026-02-30 or 2026-13-01).
export function isValidDate(value) {
    if (typeof value !== 'string') return false;

    const match = DATE_PATTERN.exec(value);
    if (!match) return false;

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const date = new Date(Date.UTC(year, month - 1, day));

    return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

// The preset a range matches (for the period control), or 'custom'.
export function presetOf(from, to, today) {
    const match = PRESETS.find((preset) => {
        if (preset.value === 'custom') return false;

        const range = presetRange(preset.value, today);

        return range.from === from && range.to === to;
    });

    return match?.value ?? 'custom';
}

// Contract filter for filter-contract.js / api.js. "Semua" sends nothing.
export const toContractFilter = ({ type, app, from, to }) => ({
    dateFrom: from,
    dateTo: to,
    apps: app ? [app] : [],
    types: type === ALL ? [] : [type],
});

// How many global controls differ from the default (or carry a URL validation error so Reset stays available).
export function activeCount(state, defaults, errors = {}) {
    const periodActive = Boolean(errors.period) || state.from !== defaults.from || state.to !== defaults.to;
    const appActive = Boolean(errors.app) || state.app !== defaults.app;

    return [state.type !== defaults.type, appActive, periodActive].filter(Boolean).length;
}

// URL query for the state; values equal to the default are left out so a clean URL means the default view.
export function toUrlQuery(state, defaults) {
    const filter = toContractFilter(state);

    if (state.from === defaults.from && state.to === defaults.to) {
        filter.dateFrom = filter.dateTo = null;
    }

    return toQueryString(filter);
}

// Validate a selected app id against the backend /filters options without auto-resetting it.
export function validateAppSelection(app, appIds) {
    if (!app) return null;
    if (!APP_ID_PATTERN.test(app)) return APP_UNAVAILABLE_MESSAGE;
    if (Array.isArray(appIds) && !appIds.includes(app)) return APP_UNAVAILABLE_MESSAGE;

    return null;
}

// Parse URL query into { state, errors }. Invalid dates or unavailable Apps are reported as errors
// instead of silently resetting to defaults or rewriting the URL.
export function parseUrlQuery(search, defaults, appIds = null) {
    const params = new URLSearchParams(search);
    const state = { ...defaults };
    const errors = { period: null, app: null };

    const hasFrom = params.has('date_from');
    const hasTo = params.has('date_to');
    if (hasFrom || hasTo) {
        const from = params.get('date_from') ?? '';
        const to = params.get('date_to') ?? '';

        if (!isValidDate(from)) {
            errors.period = 'Tanggal mulai tidak valid.';
        } else if (!isValidDate(to)) {
            errors.period = 'Tanggal akhir tidak valid.';
        } else if (from > to) {
            errors.period = 'Rentang tanggal tidak valid.';
        } else {
            Object.assign(state, { from, to });
        }
    }

    const type = params.getAll('types[]').find((value) => TYPES.includes(value));
    if (type) state.type = type;

    const rawApp = params.getAll('apps[]').find((value) => value !== '');
    if (rawApp !== undefined) {
        state.app = rawApp;
        errors.app = validateAppSelection(rawApp, appIds);
    }

    return { state, errors };
}

export function fromUrlQuery(search, defaults, appIds = null) {
    return parseUrlQuery(search, defaults, appIds).state;
}
