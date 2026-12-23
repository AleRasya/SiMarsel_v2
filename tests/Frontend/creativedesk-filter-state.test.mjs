import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

const state = await loadCreativeDeskModule('filter-state.js');
const today = '2026-12-01';
const defaults = plain(state.defaultState(today));
const decode = (query) => decodeURIComponent(query);

const ALPINE_STUB = 'export default { data() {} };';

async function mountDashboard({ search = '', platforms = [{ id: 1, slug: 'jadiasn', name: 'JADIASN' }], onPanelFetch = null } = {}) {
    const listeners = new Map();
    const dispatched = [];
    const replaceCalls = [];
    const fetchCalls = [];
    let currentUrl = `/creative-desk/dashboard${search}`;

    class FakeCustomEvent {
        constructor(type, init = {}) {
            this.type = type;
            this.detail = init.detail;
        }
    }

    const windowStub = {
        location: { pathname: '/creative-desk/dashboard', search },
        history: {
            state: null,
            replaceState(_state, _title, nextUrl) {
                replaceCalls.push(nextUrl);
                currentUrl = nextUrl;
                const queryIndex = nextUrl.indexOf('?');
                windowStub.location.search = queryIndex >= 0 ? nextUrl.slice(queryIndex) : '';
            },
        },
        localStorage: { getItem: () => null },
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, new Set());
            listeners.get(type).add(fn);
        },
        removeEventListener(type, fn) {
            listeners.get(type)?.delete(fn);
        },
        dispatchEvent(event) {
            dispatched.push({ type: event.type, detail: event.detail });
            for (const fn of listeners.get(event.type) ?? []) {
                fn(event);
            }
            return true;
        },
    };

    let onVisibility = null;
    const documentStub = {
        visibilityState: 'visible',
        addEventListener(type, fn) {
            if (type === 'visibilitychange') onVisibility = fn;
        },
        removeEventListener() {},
        documentElement: {
            getAttribute: () => null,
            setAttribute() {},
        },
        querySelector: () => ({ content: 'csrf-token' }),
    };

    const fetchStub = async (url) => {
        fetchCalls.push(url);
        if (url === '/api/creative-desk/dashboard/filters') {
            return {
                ok: true,
                status: 200,
                json: async () => ({ data: { platforms, types: ['Video', 'Carousel', 'Singlepost'] } }),
            };
        }

        if (onPanelFetch) {
            return onPanelFetch(url);
        }

        return { ok: true, status: 200, json: async () => ({ data: {} }) };
    };

    const globals = { window: windowStub, document: documentStub, CustomEvent: FakeCustomEvent, fetch: fetchStub };
    const apiMod = await loadCreativeDeskModule('api.js', globals);
    const mod = await loadCreativeDeskModule('dashboard.js', globals, { alpinejs: ALPINE_STUB });

    const watchers = [];
    const vm = mod.createCreativeDeskDashboard(today);
    vm.$refs = {};
    vm.$nextTick = (cb) => cb();
    vm.$watch = (getter, cb) => {
        watchers.push({ getter, cb, prev: getter() });
    };

    const flushWatchers = () => {
        for (const watcher of watchers) {
            const next = watcher.getter();
            if (next !== watcher.prev) {
                watcher.prev = next;
                watcher.cb();
            }
        }
    };

    vm.init();
    await new Promise((resolve) => setTimeout(resolve, 0));

    return {
        vm,
        mod,
        apiMod,
        windowStub,
        dispatched,
        replaceCalls,
        fetchCalls,
        flushWatchers,
        changeVisibility(state) {
            documentStub.visibilityState = state;
            onVisibility();
        },
        getUrl: () => currentUrl,
        emit422(error) {
            windowStub.dispatchEvent(new FakeCustomEvent(mod.FILTER_ERROR_EVENT, { detail: error }));
        },
        async requestPanel(path = 'deadlines') {
            const latestFilter = dispatched.filter((e) => e.type === mod.FILTER_EVENT).at(-1)?.detail?.filter;
            try {
                return await apiMod.fetchDashboard(path, latestFilter);
            } catch (error) {
                const described = apiMod.describeError(error);
                if (described.kind === 'validation') {
                    windowStub.dispatchEvent(new FakeCustomEvent(mod.FILTER_ERROR_EVENT, { detail: described }));
                }
                return described;
            }
        },
    };
}

test('the default view is all types, all Apps and the current month', () => {
    assert.deepEqual(defaults, { type: 'all', app: null, from: '2026-12-01', to: '2026-12-31' });
    assert.equal(state.toUrlQuery(defaults, defaults), '');
    assert.equal(state.activeCount(defaults, defaults), 0);
});

test('the URL and the API share the SAV-16 parameters; "Semua" and the default period stay out', () => {
    const chosen = { type: 'Video', app: 1, from: '2026-11-01', to: '2026-11-30' };

    assert.equal(decode(state.toUrlQuery(chosen, defaults)), 'date_from=2026-11-01&date_to=2026-11-30&platform_ids[]=1&types[]=Video');
    assert.equal(decode(state.toUrlQuery({ ...defaults, type: 'Carousel' }, defaults)), 'types[]=Carousel');
    assert.deepEqual(plain(state.toContractFilter(chosen)), { dateFrom: '2026-11-01', dateTo: '2026-11-30', platformIds: [1], types: ['Video'] });
    assert.deepEqual(plain(state.toContractFilter(defaults)), { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [], types: [] });
});

test('reset counts only Tipe, Apps and Periode (plus unresolved 422 errors)', () => {
    assert.equal(state.activeCount({ ...defaults, type: 'Video' }, defaults), 1);
    assert.equal(state.activeCount({ type: 'Video', app: 1, from: '2026-11-01', to: '2026-11-30' }, defaults), 3);
    assert.equal(state.activeCount(defaults, defaults, { period: 'Tanggal mulai tidak valid.' }), 1);
    assert.equal(state.activeCount({ ...defaults, app: 999 }, defaults, { app: 'App tidak tersedia. Pilih ulang.' }), 1);
});

test('fromUrlQuery preserves URL parameters as-is so backend 422 validates dates and Apps', () => {
    assert.deepEqual(
        plain(state.fromUrlQuery('?date_from=2026-11-01&date_to=2026-11-30&platform_ids[]=1&types[]=Video', defaults)),
        { type: 'Video', app: 1, from: '2026-11-01', to: '2026-11-30' },
    );
    assert.deepEqual(
        plain(state.fromUrlQuery('?date_from=2026-02-30&date_to=2026-03-05&platform_ids[]=999', defaults)),
        { type: 'all', app: 999, from: '2026-02-30', to: '2026-03-05' },
    );
    assert.deepEqual(
        plain(state.fromUrlQuery('?date_from=2026-02-01', defaults)),
        { type: 'all', app: null, from: '2026-02-01', to: '' },
    );
});

test('extractValidationErrors maps backend 422 responses for date and App fields', () => {
    assert.deepEqual(
        plain(state.extractValidationErrors({ status: 422, data: { errors: { date_from: ['Tanggal mulai harus berformat YYYY-MM-DD.'] } } })),
        { period: 'Tanggal mulai tidak valid.', app: null },
    );
    assert.deepEqual(
        plain(state.extractValidationErrors({ kind: 'validation', fields: { date_to: 'Tanggal akhir tidak boleh sebelum tanggal mulai.' } })),
        { period: 'Tanggal akhir tidak boleh sebelum tanggal mulai.', app: null },
    );
    assert.deepEqual(
        plain(state.extractValidationErrors({ kind: 'validation', fields: { 'platform_ids.0': 'Apps tidak ditemukan.' } })),
        { period: null, app: 'App tidak tersedia. Pilih ulang.' },
    );
    assert.deepEqual(
        plain(state.extractValidationErrors({ kind: 'server', message: 'Server error', fields: {} })),
        { period: null, app: null },
    );
});

test('422 invalid date shows concise message, keeps filter and URL intact, and allows recovery via pick or Reset', async () => {
    const search = '?date_from=2026-02-30&date_to=2026-03-05';
    const ctx = await mountDashboard({ search });

    assert.equal(ctx.vm.from, '2026-02-30');
    assert.equal(ctx.vm.to, '2026-03-05');
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);

    ctx.emit422({ kind: 'validation', fields: { date_from: 'Tanggal mulai harus berformat YYYY-MM-DD.' } });

    assert.equal(ctx.vm.periodError, 'Tanggal mulai tidak valid.');
    assert.equal(ctx.vm.hasFilterError, true);
    assert.deepEqual(plain(ctx.vm.filterErrors), ['Tanggal mulai tidak valid.']);
    assert.equal(ctx.vm.from, '2026-02-30');
    assert.equal(ctx.vm.to, '2026-03-05');
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);
    assert.equal(ctx.vm.activeFilters, 1);

    // User fixes period by choosing a valid preset.
    ctx.vm.selectPreset('last_month');
    ctx.flushWatchers();

    assert.equal(ctx.vm.periodError, null);
    assert.equal(ctx.vm.hasFilterError, false);
    assert.equal(ctx.vm.from, '2026-11-01');
    assert.equal(ctx.vm.to, '2026-11-30');
    assert.equal(ctx.replaceCalls.length, 1);
    assert.equal(decode(ctx.getUrl()), '/creative-desk/dashboard?date_from=2026-11-01&date_to=2026-11-30');
    assert.equal(ctx.dispatched.filter((e) => e.type === ctx.mod.FILTER_EVENT).length, 2);

    // Trigger 422 on date_to and recover via Reset filter.
    ctx.emit422({ status: 422, data: { errors: { date_to: ['Tanggal akhir harus berformat YYYY-MM-DD.'] } } });
    assert.equal(ctx.vm.periodError, 'Tanggal akhir tidak valid.');

    ctx.vm.reset();
    ctx.flushWatchers();

    assert.equal(ctx.vm.periodError, null);
    assert.equal(ctx.vm.hasFilterError, false);
    assert.equal(ctx.vm.from, defaults.from);
    assert.equal(ctx.vm.to, defaults.to);
    assert.equal(ctx.getUrl(), '/creative-desk/dashboard');
    ctx.vm.destroy();
});

test('422 unavailable App shows concise message, keeps selection and URL intact, and allows recovery via selectApp or Reset', async () => {
    const search = '?platform_ids[]=999';
    const ctx = await mountDashboard({ search, platforms: [{ id: 1, slug: 'jadiasn', name: 'JADIASN' }] });

    // Loading /filters options does NOT auto-reset the App or set client-side errors.
    assert.equal(ctx.vm.optionsLoaded, true);
    assert.equal(ctx.vm.app, 999);
    assert.equal(ctx.vm.appError, null);
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);

    ctx.emit422({ kind: 'validation', fields: { 'platform_ids.0': 'Apps tidak ditemukan.' } });

    assert.equal(ctx.vm.appError, 'App tidak tersedia. Pilih ulang.');
    assert.equal(ctx.vm.hasFilterError, true);
    assert.deepEqual(plain(ctx.vm.filterErrors), ['App tidak tersedia. Pilih ulang.']);
    assert.equal(ctx.vm.app, 999);
    assert.equal(ctx.vm.appLabel, 'App tidak tersedia');
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);
    assert.equal(ctx.vm.activeFilters, 1);

    // User fixes selection by choosing a valid App.
    ctx.vm.selectApp(1);
    ctx.flushWatchers();

    assert.equal(ctx.vm.appError, null);
    assert.equal(ctx.vm.hasFilterError, false);
    assert.equal(ctx.vm.app, 1);
    assert.equal(ctx.vm.appLabel, 'JADIASN');
    assert.equal(ctx.replaceCalls.length, 1);
    assert.equal(decode(ctx.getUrl()), '/creative-desk/dashboard?platform_ids[]=1');
    assert.equal(ctx.dispatched.filter((e) => e.type === ctx.mod.FILTER_EVENT).length, 2);

    // Trigger 422 again and recover via Reset filter.
    ctx.emit422({ status: 422, data: { errors: { 'platform_ids.0': ['Apps tidak ditemukan.'] } } });
    assert.equal(ctx.vm.appError, 'App tidak tersedia. Pilih ulang.');

    ctx.vm.reset();
    ctx.flushWatchers();

    assert.equal(ctx.vm.appError, null);
    assert.equal(ctx.vm.hasFilterError, false);
    assert.equal(ctx.vm.app, null);
    assert.equal(ctx.vm.appLabel, 'Semua Apps');
    assert.equal(ctx.getUrl(), '/creative-desk/dashboard');
    ctx.vm.destroy();
});

test('date_from without date_to is sent to backend, surfaces 422 without resetting filter or URL, and recovers on fix/reset', async () => {
    const search = '?date_from=2026-02-01';
    const ctx = await mountDashboard({
        search,
        onPanelFetch: () => ({
            ok: false,
            status: 422,
            json: async () => ({ message: 'Tanggal akhir wajib diisi.', errors: { date_to: ['Tanggal akhir wajib diisi.'] } }),
        }),
    });

    await ctx.requestPanel('deadlines');

    const panelCalls = ctx.fetchCalls.filter((url) => url.startsWith('/api/creative-desk/dashboard/deadlines'));
    assert.equal(panelCalls.length, 1);
    assert.equal(decode(panelCalls[0]), '/api/creative-desk/dashboard/deadlines?date_from=2026-02-01');
    assert.equal(ctx.vm.periodError, 'Tanggal akhir tidak valid.');
    assert.equal(ctx.vm.hasFilterError, true);
    assert.equal(ctx.vm.from, '2026-02-01');
    assert.equal(ctx.vm.to, '');
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);
    assert.equal(ctx.vm.activeFilters, 1);

    ctx.vm.reset();
    ctx.flushWatchers();

    assert.equal(ctx.vm.periodError, null);
    assert.equal(ctx.vm.from, defaults.from);
    assert.equal(ctx.vm.to, defaults.to);
    assert.equal(ctx.getUrl(), '/creative-desk/dashboard');
    ctx.vm.destroy();
});

test('date_to without date_from is sent to backend, surfaces 422 without resetting filter or URL, and recovers on fix/reset', async () => {
    const search = '?date_to=2026-02-28';
    const ctx = await mountDashboard({
        search,
        onPanelFetch: () => ({
            ok: false,
            status: 422,
            json: async () => ({ message: 'Tanggal mulai wajib diisi.', errors: { date_from: ['Tanggal mulai wajib diisi.'] } }),
        }),
    });

    await ctx.requestPanel('deadlines');

    const panelCalls = ctx.fetchCalls.filter((url) => url.startsWith('/api/creative-desk/dashboard/deadlines'));
    assert.equal(panelCalls.length, 1);
    assert.equal(decode(panelCalls[0]), '/api/creative-desk/dashboard/deadlines?date_to=2026-02-28');
    assert.equal(ctx.vm.periodError, 'Tanggal mulai tidak valid.');
    assert.equal(ctx.vm.hasFilterError, true);
    assert.equal(ctx.vm.from, '');
    assert.equal(ctx.vm.to, '2026-02-28');
    assert.equal(ctx.replaceCalls.length, 0);
    assert.equal(ctx.getUrl(), `/creative-desk/dashboard${search}`);
    assert.equal(ctx.vm.activeFilters, 1);

    ctx.vm.selectPreset('last_month');
    ctx.flushWatchers();

    assert.equal(ctx.vm.periodError, null);
    assert.equal(ctx.vm.from, '2026-11-01');
    assert.equal(ctx.vm.to, '2026-11-30');
    assert.equal(decode(ctx.getUrl()), '/creative-desk/dashboard?date_from=2026-11-01&date_to=2026-11-30');
    ctx.vm.destroy();
});

test('the period control shows the preset a range matches', () => {
    assert.equal(state.presetOf('2026-12-01', '2026-12-31', today), 'this_month');
    assert.equal(state.presetOf('2026-11-01', '2026-11-30', today), 'last_month');
    assert.equal(state.presetOf('2026-11-05', '2026-11-09', today), 'custom');
});

test('returning to the tab notifies every panel again with the active filter', async () => {
    const ctx = await mountDashboard({ search: '?type=Video' });
    const sent = () => ctx.dispatched.filter((event) => event.type === ctx.mod.FILTER_EVENT);
    const before = sent().length;

    ctx.changeVisibility('hidden');
    assert.equal(sent().length, before);

    ctx.changeVisibility('visible');
    assert.equal(sent().length, before + 1);
    assert.deepEqual(sent().at(-1).detail, sent().at(-2).detail);
});
