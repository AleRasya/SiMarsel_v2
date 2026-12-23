import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mapFilterOptions, toQueryString } from '../../resources/js/pages/creativedesk/filter-contract.js';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

// http.js reads the CSRF meta tag on import, and api.js calls fetch: stub both.
const calls = [];
let reply = async () => ({ ok: true, status: 200, json: async () => ({ data: {} }) });
const api = await loadCreativeDeskModule('api.js', {
    document: { querySelector: () => ({ content: 'test-token' }) },
    fetch: async (url, options) => {
        calls.push({ url, options });

        return reply();
    },
});
const fetchDashboard = async (...args) => plain(await api.fetchDashboard(...args));
const fetchFilterOptions = async () => plain(await api.fetchFilterOptions());
const describeError = (error) => plain(api.describeError(error));

const decode = (query) => decodeURIComponent(query);

test('the filter follows the SAV-16 contract and leaves "Semua" out', () => {
    assert.equal(toQueryString(), '');
    assert.equal(decode(toQueryString({ month: '2026-11' })), 'month=2026-11');
    assert.equal(
        decode(toQueryString({
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            platformIds: [1, 8],
            types: ['Video'],
            statuses: ['creative:1'],
            divisionIds: [1],
            picIds: [2],
        })),
        'date_from=2026-12-01&date_to=2026-12-31&platform_ids[]=1&platform_ids[]=8&types[]=Video&statuses[]=creative:1&division_ids[]=1&pic_ids[]=2',
    );
    assert.equal(decode(toQueryString({ platformIds: [], types: [null, ''], picIds: [0] })), 'pic_ids[]=0');
});

test('duplicates are dropped because the backend rejects them', () => {
    assert.equal(decode(toQueryString({ platformIds: [1, 1] })), 'platform_ids[]=1');
});

test('single-bound date ranges are forwarded to the backend; mixing month and date range still throws', () => {
    assert.equal(decode(toQueryString({ dateFrom: '2026-02-01' })), 'date_from=2026-02-01');
    assert.equal(decode(toQueryString({ dateTo: '2026-02-28' })), 'date_to=2026-02-28');
    assert.throws(() => toQueryString({ month: '2026-11', dateFrom: '2026-11-01', dateTo: '2026-11-30' }), TypeError);
});

test('master options keep the contract ids and the nullable fields', () => {
    const options = mapFilterOptions({
        platforms: [{ id: 1, slug: 'jadiasn', name: 'JADIASN' }],
        types: ['Video', 'Carousel', 'Singlepost'],
        statuses: [{ id: 'creative:1', label: 'Belum diedit' }],
        status_label: 'Status Produksi',
        divisions: [],
        pics: [{ id: 5, fullname: 'Raka Mantan PIC', is_active: false, division_id: null, division: null }],
        defaults: { mode: 'current_month', date_from: '2026-12-01', date_to: '2026-12-31' },
    });

    assert.deepEqual(options.apps, [{ value: 1, label: 'JADIASN' }]);
    assert.deepEqual(options.divisions, []);
    assert.deepEqual(options.pics, [{ value: 5, label: 'Raka Mantan PIC', isActive: false, divisionId: null, division: null }]);
    assert.equal(options.defaults.date_from, '2026-12-01');
    assert.deepEqual(mapFilterOptions(null).apps, []);
});

test('requests go through the shared client with the filter query and resolve `data`', async () => {
    calls.length = 0;
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { categories: [] } }) });

    assert.deepEqual(await fetchDashboard('deadlines', { types: ['Video'] }), { categories: [] });
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/deadlines?types[]=Video');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'test-token');

    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { platforms: [{ id: 1, slug: 'jadiasn', name: 'JADIASN' }] } }) });
    assert.deepEqual((await fetchFilterOptions()).apps, [{ value: 1, label: 'JADIASN' }]);
    assert.equal(calls[1].url, '/api/creative-desk/dashboard/filters');
});

test('failures become one shape a panel can show', async () => {
    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Apps tidak ditemukan.', errors: { 'platform_ids.0': ['Apps tidak ditemukan.'] } }),
    });

    const error = await fetchDashboard('deadlines', { platformIds: [999] }).catch((e) => e);
    assert.deepEqual(describeError(error), { kind: 'validation', message: 'Apps tidak ditemukan.', fields: { 'platform_ids.0': 'Apps tidak ditemukan.' } });

    assert.equal(describeError(new TypeError('Failed to fetch')).kind, 'network');
    assert.equal(describeError({ status: 401, data: {} }).kind, 'session');
    assert.deepEqual(describeError({ status: 500, data: { message: 'SQLSTATE[...]' } }), { kind: 'server', message: 'Data belum bisa ditampilkan. Coba refresh halaman.', fields: {} });
});

test('single-bound date ranges reach fetchDashboard so backend 422 validates them', async () => {
    calls.length = 0;
    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Tanggal akhir wajib diisi.', errors: { date_to: ['Tanggal akhir wajib diisi.'] } }),
    });

    const dateFromOnlyError = await fetchDashboard('deadlines', { dateFrom: '2026-02-01', dateTo: '' }).catch((e) => e);
    assert.equal(calls.length, 1);
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/deadlines?date_from=2026-02-01');
    assert.deepEqual(describeError(dateFromOnlyError), {
        kind: 'validation',
        message: 'Tanggal akhir wajib diisi.',
        fields: { date_to: 'Tanggal akhir wajib diisi.' },
    });

    calls.length = 0;
    reply = async () => ({
        ok: false,
        status: 422,
        json: async () => ({ message: 'Tanggal mulai wajib diisi.', errors: { date_from: ['Tanggal mulai wajib diisi.'] } }),
    });

    const dateToOnlyError = await fetchDashboard('deadlines', { dateFrom: '', dateTo: '2026-02-28' }).catch((e) => e);
    assert.equal(calls.length, 1);
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/deadlines?date_to=2026-02-28');
    assert.deepEqual(describeError(dateToOnlyError), {
        kind: 'validation',
        message: 'Tanggal mulai wajib diisi.',
        fields: { date_from: 'Tanggal mulai wajib diisi.' },
    });
});

test('mixed month and date range errors from toQueryString are described as filter errors, not network failures', async () => {
    calls.length = 0;

    const mixedPeriodError = await fetchDashboard('kpi', { month: '2026-12', dateFrom: '2026-12-01', dateTo: '2026-12-31' }).catch((e) => e);
    assert.equal(calls.length, 0);
    assert.deepEqual(describeError(mixedPeriodError), {
        kind: 'filter',
        message: 'A Dashboard filter takes either month or dateFrom/dateTo, not both.',
        fields: {},
    });
});
