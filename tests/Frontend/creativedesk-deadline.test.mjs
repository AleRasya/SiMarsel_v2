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

const mod = await loadCreativeDeskModule('deadline.js', {
    CustomEvent: FakeCustomEvent,
    document: { querySelector: () => ({ content: 'test-token' }) },
    fetch: async (url, options) => {
        calls.push({ url, options });

        return reply();
    },
});

const deadline = mod.default;
const { FILTER_ERROR_EVENT, FILTER_EVENT, RETRY_EVENT, allZero, createDeadlinePanel, linkOf, isEmpty, labelOf, mapDeadlines } = mod;
const decode = (url) => decodeURIComponent(url);

// Example `data` from docs/api/creative-desk-dashboard.md (today = 2026-12-01, current month).
const response = {
    filter: { mode: 'current_month', date_from: '2026-12-01', date_to: '2026-12-31', platform_ids: [], types: [] },
    today: '2026-12-01',
    timezone: 'Asia/Jakarta',
    upcoming_days: 3,
    categories: [
        { key: 'upcoming', label: 'Upcoming', count: 5, deadline_from: '2026-12-02', deadline_to: '2026-12-04' },
        { key: 'due_today', label: 'Due Today', count: 2, deadline_from: '2026-12-01', deadline_to: '2026-12-01' },
        { key: 'overdue', label: 'Overdue', count: 0, deadline_from: null, deadline_to: null },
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

test('categories, labels and counts are kept as the backend sends them', () => {
    const panel = deadline();

    panel.show(response);
    assert.equal(panel.state, 'ready');
    assert.deepEqual(
        plain(panel.categories).map((c) => [c.key, labelOf(c), c.count]),
        [
            ['upcoming', 'Upcoming', 5],
            ['due_today', 'Due Today', 2],
            ['overdue', 'Overdue', 0],
        ],
    );
    assert.equal(labelOf({ key: 'overdue' }), 'overdue');
    assert.equal(panel.today, '2026-12-01');
    assert.equal(panel.timezone, 'Asia/Jakarta');
    assert.equal(panel.upcomingDays, 3);
});

test('zero counts differ from an empty response', () => {
    const zero = { ...response, categories: response.categories.map((c) => ({ ...c, count: 0 })) };
    const panel = deadline();

    panel.show(zero);
    assert.equal(panel.state, 'ready');
    assert.equal(allZero(panel.categories), true);

    panel.show({ categories: [] });
    assert.equal(panel.state, 'empty');
    assert.equal(allZero(panel.categories), false);
    assert.equal(isEmpty(null), true);
});

test('Worksheet links (SAV-32) carry the category range and active filter, open-ended Overdue, and none without contents', () => {
    const filter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [1], types: ['Video'] };

    assert.equal(
        decode(linkOf(response.categories[0], filter)),
        '/creative-desk/create-konten?deadline=upcoming&date_from=2026-12-02&date_to=2026-12-04&platform_ids[]=1&types[]=Video',
    );
    assert.equal(
        decode(linkOf({ key: 'overdue', label: 'Overdue', count: 3, deadline_from: null, deadline_to: '2026-11-30' }, {})),
        '/creative-desk/create-konten?deadline=overdue&date_to=2026-11-30',
    );
    // No contents, or contents without a usable range: the card is not a link.
    assert.equal(linkOf(response.categories[2], filter), null);
    assert.equal(linkOf({ key: 'due_today', count: 4, deadline_from: null, deadline_to: null }, filter), null);

    const panel = createDeadlinePanel({ target: null });
    panel.activeFilter = { platformIds: [2] };
    assert.equal(decode(panel.linkTo(response.categories[1])), '/creative-desk/create-konten?deadline=due_today&date_from=2026-12-01&date_to=2026-12-01&platform_ids[]=2');
});

test('load fetches GET /api/creative-desk/dashboard/deadlines with SAV-16 filter params and maps response', async () => {
    calls.length = 0;
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

    const panel = createDeadlinePanel();
    const filter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', platformIds: [1], types: ['Video'] };

    const pending = panel.load(filter);
    assert.equal(panel.state, 'loading');
    await pending;

    assert.equal(calls.length, 1);
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/deadlines?date_from=2026-12-01&date_to=2026-12-31&platform_ids[]=1&types[]=Video');
    assert.equal(panel.state, 'ready');
    assert.deepEqual(
        plain(panel.categories).map((c) => [c.key, c.count, c.deadline_from, c.deadline_to]),
        [
            ['upcoming', 5, '2026-12-02', '2026-12-04'],
            ['due_today', 2, '2026-12-01', '2026-12-01'],
            ['overdue', 0, null, null],
        ],
    );
});

test('filter change events trigger load, stale out-of-order responses are ignored, and retry reloads active filter', async () => {
    const target = makeTarget();
    const resolvers = [];
    const seenFilters = [];

    const panel = createDeadlinePanel({
        target,
        fetchDeadlines: (filter) => {
            seenFilters.push(plain(filter));

            return new Promise((resolve, reject) => resolvers.push({ resolve, reject }));
        },
    });

    panel.init();
    assert.equal(target.count(FILTER_EVENT), 1);
    assert.equal(target.count(RETRY_EVENT), 1);

    // Rapid filter switch: first request resolves AFTER second request.
    target.dispatch(FILTER_EVENT, { filter: { types: ['Video'] } });
    target.dispatch(FILTER_EVENT, { filter: { types: ['Carousel'] } });
    assert.equal(panel.state, 'loading');
    assert.deepEqual(seenFilters, [{ types: ['Video'] }, { types: ['Carousel'] }]);

    const secondData = {
        ...response,
        categories: response.categories.map((c) => ({ ...c, count: c.key === 'overdue' ? 4 : 0 })),
    };

    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

    resolvers[1].resolve(secondData);
    await flush();
    assert.equal(panel.state, 'ready');
    assert.equal(panel.categories[2].count, 4);

    // Late first response must NOT overwrite the active Carousel result.
    resolvers[0].resolve(response);
    await flush();
    assert.equal(panel.categories[2].count, 4);

    // Retry for another panel is ignored; retry for deadline re-fetches activeFilter (Carousel).
    target.dispatch(RETRY_EVENT, { panel: 'queue' });
    assert.equal(seenFilters.length, 2);

    target.dispatch(RETRY_EVENT, { panel: 'deadline' });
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
    const panel = createDeadlinePanel({ target: targetBus });
    panel.show(response);
    assert.equal(panel.categories.length, 3);

    // 422 validation error
    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Apps tidak ditemukan.', errors: { 'platform_ids.0': ['Apps tidak ditemukan.'] } }),
    });
    await panel.load({ platformIds: [999] });
    assert.equal(panel.state, 'error');
    assert.equal(panel.categories.length, 0);
    assert.equal(panel.error.kind, 'validation');
    assert.equal(panel.errorMessage, 'Apps tidak ditemukan.');
    assert.equal(targetBus.dispatched.length, 1);
    assert.equal(targetBus.dispatched[0].type, FILTER_ERROR_EVENT);
    assert.deepEqual(plain(targetBus.dispatched[0].detail.fields), { 'platform_ids.0': 'Apps tidak ditemukan.' });

    // Network failure (must not dispatch FILTER_ERROR_EVENT)
    reply = async () => {
        throw new TypeError('Failed to fetch');
    };
    await panel.load({});
    assert.equal(panel.state, 'error');
    assert.equal(panel.error.kind, 'network');
    assert.equal(targetBus.dispatched.length, 1);

    // Malformed payload (missing categories array)
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { today: '2026-12-01' } }) });
    await panel.load({});
    assert.equal(panel.state, 'error');
    assert.equal(panel.error.kind, 'invalid');
    assert.equal(panel.errorMessage, 'Format data deadline tidak sesuai.');

    assert.throws(() => mapDeadlines({ categories: [{ key: 'upcoming', count: '5' }] }), {
        name: 'TypeError',
        message: 'Format data deadline tidak sesuai.',
    });
});
