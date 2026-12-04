// Global filter state of the CreativeDesk Dashboard (SAV-19): URL state, defaults, backend 422 error
// mapping, reset count, and the contract filter sent to every panel. Pure: no DOM, no fetch.
// Parameter names follow SAV-16 so the page URL and the API query are the same, e.g.
// ?date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video.
import { PRESETS, presetRange } from './period';
import { toQueryString } from './filter-contract';

export const ALL = 'all';
export const TYPES = ['Video', 'Carousel', 'Singlepost'];

export const DATE_FROM_INVALID_MESSAGE = 'Tanggal mulai tidak valid.';
export const DATE_TO_INVALID_MESSAGE = 'Tanggal akhir tidak valid.';
export const PERIOD_INVALID_MESSAGE = 'Periode tidak valid.';
export const APP_UNAVAILABLE_MESSAGE = 'App tidak tersedia. Pilih ulang.';

export const defaultState = (today) => ({ type: ALL, app: null, ...presetRange('this_month', today) });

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

// How many global controls differ from the default (or carry an unresolved 422 error so Reset stays available).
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

    // Preserve a half-specified range (e.g. only date_from in URL) without throwing client-side.
    if (Boolean(filter.dateFrom) !== Boolean(filter.dateTo)) {
        const params = new URLSearchParams();
        if (filter.dateFrom) params.set('date_from', filter.dateFrom);
        if (filter.dateTo) params.set('date_to', filter.dateTo);
        for (const app of filter.apps) params.append('apps[]', app);
        for (const type of filter.types) params.append('types[]', type);

        return params.toString();
    }

    return toQueryString(filter);
}

// Read URL query into global filter state without validating dates or Apps on the client;
// invalid values are preserved as-is so the backend (422) is the single source of truth.
export function fromUrlQuery(search, defaults) {
    const params = new URLSearchParams(search);
    const state = { ...defaults };

    if (params.has('date_from') || params.has('date_to')) {
        state.from = params.get('date_from') ?? '';
        state.to = params.get('date_to') ?? '';
    }

    const type = params.getAll('types[]').find((value) => TYPES.includes(value));
    if (type) state.type = type;

    const rawApp = params.getAll('apps[]').find((value) => value !== '');
    if (rawApp !== undefined) state.app = rawApp;

    return state;
}

// Map a backend 422 response (raw http() error or describeError() validation shape) into concise
// global filter messages for period and App, without mutating filter state or URL.
export function extractValidationErrors(error) {
    if (!error || (error.kind !== 'validation' && error.status !== 422)) {
        return { period: null, app: null };
    }

    const fields = error.fields
        ?? Object.fromEntries(
            Object.entries(error.data?.errors ?? {}).map(([key, messages]) => [
                key,
                Array.isArray(messages) ? messages[0] : messages,
            ]),
        );

    let period = null;
    if ('date_from' in fields) {
        period = DATE_FROM_INVALID_MESSAGE;
    } else if ('date_to' in fields) {
        period = DATE_TO_INVALID_MESSAGE;
    } else if ('month' in fields || 'filter' in fields) {
        period = PERIOD_INVALID_MESSAGE;
    }

    const hasAppError = 'apps' in fields || Object.keys(fields).some((key) => key.startsWith('apps.'));
    const app = hasAppError ? APP_UNAVAILABLE_MESSAGE : null;

    return { period, app };
}
