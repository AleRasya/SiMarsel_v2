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

const mod = await loadCreativeDeskModule('queue.js', {
    CustomEvent: FakeCustomEvent,
    document: { querySelector: () => ({ content: 'test-token' }) },
    fetch: async (url, options) => {
        calls.push({ url, options });

        return reply();
    },
});

const queue = mod.default;
const { FILTER_ERROR_EVENT, FILTER_EVENT, RETRY_EVENT, allZero, amount, barWidth, createQueuePanel, isEmpty, linkOf, mapQueue } = mod;
const decode = (url) => decodeURIComponent(url);

const response = {
    filter: { mode: 'current_month', date_from: '2026-12-01', date_to: '2026-12-31', platform_ids: [], types: [] },
    date_basis: 'upload_date',
    date_basis_fallback: 'created_date',
    total: 12,
    mapped_total: 11,
    unmapped_count: 1,
    groups: [
        { key: 'script', label: 'Skrip', count: 3, criteria: {} },
        { key: 'editing', label: 'Editing', count: 4, criteria: {} },
        { key: 'qc', label: 'QC', count: 2, criteria: {} },
        { key: 'revision', label: 'Revisi', count: 1, criteria: {} },
        { key: 'upload', label: 'Upload', count: 1, criteria: {} },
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

test('groups, labels, and counts follow SAV-26 dynamically without fabricating percentages', () => {
    const panel = queue();

    panel.show(response);
    assert.equal(panel.state, 'ready');
    assert.equal(panel.total, 12);
    assert.equal(panel.mappedTotal, 11);
    assert.equal(panel.unmappedCount, 1);
    assert.equal(panel.maxCount, 4);
    assert.deepEqual(
        plain(panel.groups).map((g) => [g.key, g.label, g.count]),
        [
            ['script', 'Skrip', 3],
            ['editing', 'Editing', 4],
            ['qc', 'QC', 2],
            ['revision', 'Revisi', 1],
            ['upload', 'Upload', 1],
        ],
    );

    // Without backend percentage, amount shows count only; with percentage, shows count (pct%).
    assert.equal(amount({ count: 4, percentage: null }), '4');
    assert.equal(amount({ count: 4, percentage: 33.3 }), '4 (33,3%)');
    assert.equal(barWidth({ count: 4, percentage: null }, 4), 100);
    assert.equal(barWidth({ count: 2, percentage: null }, 4), 50);
    assert.equal(barWidth({ count: 2, percentage: 25 }, 4), 25);
});

test('Worksheet links (SAV-32) carry the SAV-26 group key and active filter, and none for empty groups', () => {
    const filter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [1], types: ['Video'], picIds: [7] };

    assert.equal(
        decode(linkOf(response.groups[3], filter)),
        '/creative-desk/create-konten?queue_group=revision&pic_ids[]=7&date_from=2026-12-01&date_to=2026-12-31&platform_ids[]=1&types[]=Video',
    );
    assert.equal(linkOf({ key: 'qc', label: 'QC', count: 0 }, filter), null);
    assert.equal(linkOf({ key: 'unknown', label: 'Lain', count: 2 }, filter), null);

    const panel = createQueuePanel({ target: null });
    panel.activeFilter = { dateFrom: '2026-12-01', dateTo: '2026-12-31' };
    assert.equal(decode(panel.linkTo(response.groups[0])), '/creative-desk/create-konten?queue_group=script&date_from=2026-12-01&date_to=2026-12-31');
});

test('zero counts differ from an empty response', () => {
    const zero = { ...response, total: 0, mapped_total: 0, unmapped_count: 0, groups: response.groups.map((g) => ({ ...g, count: 0 })) };
    const panel = queue();

    panel.show(zero);
    assert.equal(panel.state, 'ready');
    assert.equal(allZero(panel.groups), true);

    panel.show({ total: 0, groups: [] });
    assert.equal(panel.state, 'empty');
    assert.equal(isEmpty(null), true);
});

test('load fetches GET /api/creative-desk/dashboard/production-queue with SAV-16 params', async () => {
    calls.length = 0;
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

    const panel = createQueuePanel();
    const filter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [1], types: ['Video'] };

    const pending = panel.load(filter);
    assert.equal(panel.state, 'loading');
    await pending;

    assert.equal(calls.length, 1);
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/production-queue?date_from=2026-12-01&date_to=2026-12-31&platform_ids[]=1&types[]=Video');
    assert.equal(panel.state, 'ready');
    assert.equal(panel.groups.length, 5);
});

test('filter change events trigger load, stale responses are ignored, and retry reloads active filter', async () => {
    const target = makeTarget();
    const resolvers = [];
    const seenFilters = [];
    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

    const panel = createQueuePanel({
        target,
        fetchQueue: (filter) => {
            seenFilters.push(plain(filter));

            return new Promise((resolve, reject) => resolvers.push({ resolve, reject }));
        },
    });

    panel.init();
    assert.equal(target.count(FILTER_EVENT), 1);
    assert.equal(target.count(RETRY_EVENT), 1);

    target.dispatch(FILTER_EVENT, { filter: { types: ['Video'] } });
    target.dispatch(FILTER_EVENT, { filter: { types: ['Carousel'] } });
    assert.equal(panel.state, 'loading');
    assert.deepEqual(seenFilters, [{ types: ['Video'] }, { types: ['Carousel'] }]);

    const secondData = { ...response, total: 2, mapped_total: 2, unmapped_count: 0, groups: response.groups.map((g) => ({ ...g, count: g.key === 'qc' ? 2 : 0 })) };
    resolvers[1].resolve(secondData);
    await flush();
    assert.equal(panel.state, 'ready');
    assert.equal(panel.total, 2);

    // Late first response must NOT overwrite active Carousel result.
    resolvers[0].resolve(response);
    await flush();
    assert.equal(panel.total, 2);

    // Unrelated retry ignored; queue retry reloads Carousel.
    target.dispatch(RETRY_EVENT, { panel: 'deadline' });
    assert.equal(seenFilters.length, 2);

    target.dispatch(RETRY_EVENT, { panel: 'queue' });
    assert.equal(seenFilters.length, 3);
    assert.deepEqual(seenFilters[2], { types: ['Carousel'] });

    resolvers[2].resolve(secondData);
    await flush();
    assert.equal(panel.state, 'ready');

    panel.destroy();
    assert.equal(target.count(FILTER_EVENT), 0);
    assert.equal(target.count(RETRY_EVENT), 0);
});

test('API errors (422, network) and malformed payloads enter error state without stale counts and forward 422 to global filter', async () => {
    const targetBus = makeTarget();
    const panel = createQueuePanel({ target: targetBus });
    panel.show(response);
    assert.equal(panel.groups.length, 5);

    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Apps tidak ditemukan.', errors: { 'platform_ids.0': ['Apps tidak ditemukan.'] } }),
    });
    await panel.load({ platformIds: [999] });
    assert.equal(panel.state, 'error');
    assert.equal(panel.groups.length, 0);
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

    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { total: 5 } }) });
    await panel.load({});
    assert.equal(panel.state, 'error');
    assert.equal(panel.error.kind, 'invalid');
    assert.equal(panel.errorMessage, 'Format data antrean produksi tidak sesuai.');

    assert.throws(() => mapQueue({ groups: [{ key: 'script', count: '3' }] }), {
        name: 'TypeError',
        message: 'Format data antrean produksi tidak sesuai.',
    });
});
