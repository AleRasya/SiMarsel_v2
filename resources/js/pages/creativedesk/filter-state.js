// Global filter state of the CreativeDesk Dashboard (SAV-19): URL state, defaults, reset count and the
// contract filter sent to every panel. Pure: no DOM, no fetch. Parameter names follow SAV-16 so the page URL
// and the API query are the same, e.g. ?date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video.
import { PRESETS, presetRange } from './period';
import { toQueryString } from './filter-contract';

export const ALL = 'all';
export const TYPES = ['Video', 'Carousel', 'Singlepost'];

const DATE = /^\d{4}-\d{2}-\d{2}$/;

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

// How many global controls differ from the default; Divisi/Editor belong to the Kontribusi panel and do not count.
export function activeCount(state, defaults) {
    return [state.type !== defaults.type, state.app !== defaults.app, state.from !== defaults.from || state.to !== defaults.to]
        .filter(Boolean).length;
}

// URL query for the state; values equal to the default are left out so a clean URL means the default view.
export function toUrlQuery(state, defaults) {
    const filter = toContractFilter(state);

    if (state.from === defaults.from && state.to === defaults.to) {
        filter.dateFrom = filter.dateTo = null;
    }

    return toQueryString(filter);
}

// State from a URL query. Unknown, malformed or unavailable values are dropped (the page still loads);
// appIds, when given, limits Apps to the options the backend returned.
export function fromUrlQuery(search, defaults, appIds = null) {
    const params = new URLSearchParams(search);
    const state = { ...defaults };

    const from = params.get('date_from');
    const to = params.get('date_to');
    if (DATE.test(from ?? '') && DATE.test(to ?? '') && from <= to) {
        Object.assign(state, { from, to });
    }

    const type = params.getAll('types[]').find((value) => TYPES.includes(value));
    if (type) state.type = type;

    const app = params.getAll('apps[]').find((value) => /^app:\d+$/.test(value) && (!appIds || appIds.includes(value)));
    if (app) state.app = app;

    return state;
}
