import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

const calls = [];
let reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

class FakeCustomEvent {
    constructor(type, init = {}) {
        this.type = type;
        this.detail = init.detail;
    }
}

const mod = await loadCreativeDeskModule('target.js', {
    CustomEvent: FakeCustomEvent,
    document: { querySelector: () => ({ content: 'test-token' }) },
    fetch: async (url, options) => {
        calls.push({ url, options });

        return reply();
    },
});

const target = mod.default;
const {
    FILTER_ERROR_EVENT,
    FILTER_EVENT,
    RETRY_EVENT,
    caption,
    createTargetPanel,
    formatCount,
    formatPercent,
    formatSigned,
    headline,
    isEmpty,
    mapKpi,
    meterWidth,
    reached,
} = mod;
const decode = (url) => decodeURIComponent(url);

const calendar = (values = {}) => ({
    target: 60,
    target_status: 'available',
    realization: 48,
    achievement: 80,
    difference: -12,
    remaining: 12,
    ...values,
});

const response = {
    filter: { mode: 'current_month', date_from: '2026-12-01', date_to: '2026-12-31', platform_ids: [], types: [] },
    calendar: calendar(),
    individual: [
        {
            account_id: 7,
            fullname: 'Budi PIC',
            username: 'budi',
            is_active: true,
            division: { id: 1, code_division: 'CRT', name: 'Creative' },
            kpi_type: 'creative',
            target: 20,
            target_status: 'available',
            realization: 15,
            achievement: 75,
            difference: -5,
            remaining: 5,
        },
        {
            account_id: 9,
            fullname: 'Raka Mantan',
            username: 'raka',
            is_active: false,
            division: null,
            kpi_type: 'marketing',
            target: 0,
            target_status: 'zero',
            realization: 3,
            achievement: null,
            difference: 3,
            remaining: 0,
        },
    ],
};

function makeTarget() {
    const listeners = new Map();
    const dispatched = [];

    return {
        dispatched,
        addEventListener(name, fn) {
            listeners.set(name, [...(listeners.get(name) ?? []), fn]);
        },
        removeEventListener(name, fn) {
            listeners.set(name, (listeners.get(name) ?? []).filter((item) => item !== fn));
        },
        dispatch(name, detail) {
            for (const fn of listeners.get(name) ?? []) fn({ detail });
        },
        dispatchEvent(event) {
            dispatched.push({ type: event.type, detail: event.detail });
            for (const fn of listeners.get(event.type) ?? []) fn(event);
            return true;
        },
        count(name) {
            return (listeners.get(name) ?? []).length;
        },
    };
}

test('values are formatted, never recalculated', () => {
    assert.equal(formatCount(60), '60 konten');
    assert.equal(formatCount(0), '0 konten');
    assert.equal(formatCount(null), null);
    assert.equal(formatPercent(80), '80,0%');
    assert.equal(formatPercent(110), '110,0%');
    assert.equal(formatPercent('N/A'), 'N/A');
    assert.equal(formatPercent(null), null);
    assert.equal(formatSigned(-12), '-12');
    assert.equal(formatSigned(2), '+2');
    assert.equal(formatSigned(0), '0');
});

test('target 0, target unavailable, realization 0 and realization missing read differently', () => {
    assert.equal(headline(calendar({ target: 0, target_status: 'zero', realization: 12, achievement: null })), '—');
    assert.match(caption(calendar({ target: 0, target_status: 'zero', achievement: null })), /Target bernilai 0/);

    assert.equal(headline(calendar({ target: null, target_status: 'unavailable', achievement: null })), '—');
    assert.match(caption(calendar({ target: null, target_status: 'unavailable', achievement: null })), /belum diatur/);
    assert.equal(headline(calendar({ realization: 0, achievement: 0 })), '0,0%');
    assert.equal(headline(calendar({ realization: null, achievement: null })), '—');
    assert.match(caption(calendar({ realization: null, achievement: null })), /menunggu data realisasi/);
    assert.equal(caption(calendar()), 'Realisasi 48 dari 60 konten pada periode terpilih.');
});

test('meter keeps a realization above target visible past the 100% line', () => {
    assert.equal(meterWidth(100), 80);
    assert.equal(meterWidth(200), 100);
    assert.equal(meterWidth(null), 0);
    assert.equal(reached(100), true);
    assert.equal(reached(99.9), false);
    assert.equal(reached(null), false);
});

test('calendar and individual targets are mapped separately with staff metadata and nullable fields preserved', () => {
    const mapped = plain(mapKpi(response));

    assert.equal(mapped.calendar.target, 60);
    assert.equal(mapped.calendar.target_status, 'available');
    assert.equal(mapped.individual.length, 2);
    assert.deepEqual(mapped.individual[0].division, { id: 1, code_division: 'CRT', name: 'Creative' });
    assert.equal(mapped.individual[1].is_active, false);
    assert.equal(mapped.individual[1].division, null);
    assert.equal(mapped.individual[1].target, 0);
    assert.equal(mapped.individual[1].achievement, null);

    // Empty check: both calendar target/realization null and individual empty -> empty; zero values -> ready.
    assert.equal(isEmpty({ calendar: null, individual: [] }), true);
    assert.equal(isEmpty({ calendar: calendar({ target: null, realization: null }), individual: [] }), true);
    assert.equal(isEmpty({ calendar: calendar({ target: null, realization: 0 }), individual: [] }), false);

    const panel = target();
    panel.show({ calendar: null, individual: [] });
    assert.equal(panel.state, 'empty');
});

test('load fetches GET /api/creative-desk/dashboard/kpi with SAV-16 params and maps response', async () => {
    calls.length = 0;
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

    const panel = createTargetPanel();
    const filter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [1], types: ['Video'] };

    const pending = panel.load(filter);
    assert.equal(panel.state, 'loading');
    await pending;

    assert.equal(calls.length, 1);
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/kpi?date_from=2026-12-01&date_to=2026-12-31&platform_ids[]=1&types[]=Video');
    assert.equal(panel.state, 'ready');
    assert.equal(panel.calendar.realization, 48);
    assert.equal(panel.individual.length, 2);
    assert.equal(panel.individual[0].fullname, 'Budi PIC');
});

test('filter change events trigger load, stale responses are ignored, and retry reloads active filter', async () => {
    const targetBus = makeTarget();
    const resolvers = [];
    const seenFilters = [];
    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

    const panel = createTargetPanel({
        target: targetBus,
        fetchKpi: (filter) => {
            seenFilters.push(plain(filter));

            return new Promise((resolve, reject) => resolvers.push({ resolve, reject }));
        },
    });

    panel.init();
    assert.equal(targetBus.count(FILTER_EVENT), 1);
    assert.equal(targetBus.count(RETRY_EVENT), 1);

    targetBus.dispatch(FILTER_EVENT, { filter: { types: ['Video'] } });
    targetBus.dispatch(FILTER_EVENT, { filter: { types: ['Carousel'] } });
    assert.equal(panel.state, 'loading');
    assert.deepEqual(seenFilters, [{ types: ['Video'] }, { types: ['Carousel'] }]);

    const secondData = { ...response, calendar: calendar({ realization: 10, achievement: 16.67 }) };
    resolvers[1].resolve(secondData);
    await flush();
    assert.equal(panel.state, 'ready');
    assert.equal(panel.calendar.realization, 10);

    // Late first response must NOT overwrite active Carousel result.
    resolvers[0].resolve(response);
    await flush();
    assert.equal(panel.calendar.realization, 10);

    // Retry for unrelated panel is ignored; retry for target or kpi reloads activeFilter.
    targetBus.dispatch(RETRY_EVENT, { panel: 'deadline' });
    assert.equal(seenFilters.length, 2);

    targetBus.dispatch(RETRY_EVENT, { panel: 'target' });
    assert.equal(seenFilters.length, 3);
    assert.deepEqual(seenFilters[2], { types: ['Carousel'] });

    resolvers[2].resolve(secondData);
    await flush();
    assert.equal(panel.state, 'ready');

    panel.destroy();
    assert.equal(targetBus.count(FILTER_EVENT), 0);
    assert.equal(targetBus.count(RETRY_EVENT), 0);
});

test('API errors (422, network) and malformed payloads enter error state without stale data and forward 422 to global filter', async () => {
    const targetBus = makeTarget();
    const panel = createTargetPanel({ target: targetBus });
    panel.show(response);
    assert.equal(panel.individual.length, 2);

    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Apps tidak ditemukan.', errors: { 'platform_ids.0': ['Apps tidak ditemukan.'] } }),
    });
    await panel.load({ platformIds: [999] });
    assert.equal(panel.state, 'error');
    assert.equal(panel.calendar, null);
    assert.equal(panel.individual.length, 0);
    assert.equal(panel.error.kind, 'validation');
    assert.equal(targetBus.dispatched.length, 1);
    assert.equal(targetBus.dispatched[0].type, FILTER_ERROR_EVENT);
    assert.deepEqual(plain(targetBus.dispatched[0].detail.fields), { 'platform_ids.0': 'Apps tidak ditemukan.' });

    reply = async () => {
        throw new TypeError('Failed to fetch');
    };
    await panel.load({});
    assert.equal(panel.state, 'error');
    assert.equal(panel.error.kind, 'network');
    assert.equal(targetBus.dispatched.length, 1);

    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { calendar: {} } }) });
    await panel.load({});
    assert.equal(panel.state, 'error');
    assert.equal(panel.error.kind, 'invalid');
    assert.equal(panel.errorMessage, 'Format data KPI tidak sesuai.');

    assert.throws(() => mapKpi({ calendar: {}, individual: [{ fullname: 'No ID' }] }), {
        name: 'TypeError',
        message: 'Format data KPI tidak sesuai.',
    });
});

test('concurrent KPI summary and Target panels share one in-flight /kpi request per filter', async () => {
    calls.length = 0;
    let release;
    reply = () => new Promise((resolve) => {
        release = () => resolve({ ok: true, status: 200, json: async () => ({ data: response }) });
    });

    const targetBus = makeTarget();
    const kpiPanel = createTargetPanel({ target: targetBus });
    const targetPanel = createTargetPanel({ target: targetBus });
    kpiPanel.init();
    targetPanel.init();

    targetBus.dispatch(FILTER_EVENT, { filter: { dateFrom: '2026-12-01', dateTo: '2026-12-31' } });
    assert.equal(calls.length, 1);
    assert.equal(kpiPanel.state, 'loading');
    assert.equal(targetPanel.state, 'loading');

    release();
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(kpiPanel.state, 'ready');
    assert.equal(targetPanel.state, 'ready');
    assert.equal(kpiPanel.calendar.realization, 48);
    assert.equal(targetPanel.individual.length, 2);

    kpiPanel.destroy();
    targetPanel.destroy();
});

test('total capaian is judged on the on-time count while realization stays separate', () => {
    const { mapKpi, headline, caption, onTime, lateNote } = mod;
    const mapped = mapKpi({ individual: [], calendar: { target: 10, target_status: 'available', realization: 10, achievement: 100, on_time_realization: 9, on_time_achievement: 90 } });

    assert.equal(mapped.calendar.realization, 10);
    assert.equal(headline(onTime(mapped.calendar)), '90,0%');
    assert.equal(caption(onTime(mapped.calendar)), 'Tepat waktu 9 dari 10 konten pada periode terpilih.');
    assert.equal(lateNote(mapped.calendar), '1 terlambat');
    assert.equal(lateNote({ realization: 10, on_time_realization: 10 }), '');
    assert.equal(lateNote({ realization: null, on_time_realization: null }), '');
});
