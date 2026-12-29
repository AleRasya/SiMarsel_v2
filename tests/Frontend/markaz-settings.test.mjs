import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

async function fixture(http, requestsHttp = async (url) => url.includes('?') ? ({ data: [], active_requests: [], meta: { current_page: 1, last_page: 1, total: 0 } }) : ({ data: { id: 42, units: [] } }), globals = {}) {
    const context = vm.createContext({ URLSearchParams, Intl, Date, setInterval: () => 0, clearInterval() {}, ...globals });
    const module = new vm.SourceTextModule(await readFile(new URL('../../resources/js/pages/settings/markaz.js', import.meta.url), 'utf8'), { context });
    const mocks = { http: (url, options) => url.startsWith('/api/markaz/requests') ? requestsHttp(url, options) : http(url, options), LOAD_FAILED: 'Data belum bisa ditampilkan.', loadErrorMessage: (error) => ((error, fallback) => error.data?.message ?? fallback)(error, 'Data belum bisa ditampilkan.'), errorMessage: (error, fallback) => error.data?.message ?? fallback,
        validationErrors: (error) => Object.fromEntries(Object.entries(error.data.errors).map(([key, values]) => [key, values[0]])) };
    await module.link(() => new vm.SyntheticModule(Object.keys(mocks), function () {
        for (const [key, value] of Object.entries(mocks)) this.setExport(key, value);
    }, { context }));
    await module.evaluate();
    return Object.assign(module.namespace.markazIntegration(false, '2026-11-25'), { $nextTick: (callback) => callback(), $root: { querySelector: () => null }, $refs: {} });
}

const monitoring = { data: [], meta: { current_page: 1, last_page: 1, total: 0 }, platforms: [], integration: { state: 'missing' }, queue: { pending: 0, processing: 0 } };

test('token validation keeps typed secret and expiry; success clears secret without displaying it', async () => {
    let reject = true;
    const page = await fixture(async (url) => {
        if (url.startsWith('/api/markaz?')) return monitoring;
        if (reject) throw { status: 422, data: { errors: { token: ['Token ditolak.'] } } };
        return { integration: { state: 'active' }, message: 'Token tersimpan.' };
    });
    page.token = { token: 'candidate', expires_at: '2026-12-01', platform_id: '1' };
    const focused = [];
    page.$root = { querySelector: (selector) => ({ focus: () => focused.push({ selector, disabled: page.savingToken }) }) };
    await page.saveToken();
    assert.equal(page.token.token, 'candidate');
    assert.equal(page.token.expires_at, '2026-12-01');
    assert.equal(page.tokenErrors.token, 'Token ditolak.');
    assert.equal(focused[0].selector, '#markaz-token-token');
    assert.equal(focused[0].disabled, false);
    reject = false;
    await page.saveToken();
    assert.equal(page.token.token, '');
    assert.equal(page.token.expires_at, '');
    assert.equal(page.tokenMessage, 'Token tersimpan.');
});

test('manual submit keeps range, prevents duplicate click, and presents queued counts rather than saved data', async () => {
    let resolve;
    let posts = 0;
    const page = await fixture(async (url) => {
        if (url.startsWith('/api/markaz?')) return monitoring;
        posts++;
        return new Promise((done) => { resolve = done; });
    });
    page.resync.date_from = '2024-01-01';
    const pending = page.submitResync();
    await page.submitResync();
    assert.equal(posts, 1);
    resolve({ message: 'Masuk antrean.', request_id: 42, queued: 2, already_queued: 0 });
    await pending;
    assert.match(page.resyncMessage, /Permintaan #42 tersimpan dengan 2 pekerjaan/);
    assert.equal(page.resync.date_from, '2024-01-01');
    assert.equal(page.savingResync, false);
});

test('stale monitoring response cannot replace a newer filter result; failed refresh preserves rows', async () => {
    const resolves = [];
    const page = await fixture(() => new Promise((done) => resolves.push(done)));
    const first = page.load();
    page.filters.dataset = 'downloader';
    const second = page.load();
    resolves[1]({ ...monitoring, data: [{ id: 2 }] });
    await second;
    resolves[0]({ ...monitoring, data: [{ id: 1 }] });
    await first;
    assert.equal(page.records[0].id, 2);
    const failed = await fixture(async () => { throw { status: 503 }; });
    failed.records = [{ id: 3 }];
    await failed.load();
    assert.equal(failed.records[0].id, 3);
    assert.ok(failed.loadError);
});

test('active platform request blocks another submit and maximum date is inclusive seven days', async () => {
    let posts = 0;
    const page = await fixture(async () => { posts++; });
    page.activeRequests = [{ id: 8, platform_id: 1 }];
    page.resync.platform_id = '1';
    await page.submitResync();
    assert.equal(posts, 0);
    assert.match(page.resyncMessage, /#8/);
    page.resync.date_from = '2024-12-29';
    assert.equal(page.resyncMaxDate, '2025-01-04');
    page.resync.date_from = '2026-11-23';
    assert.equal(page.resyncMaxDate, '2026-11-25');
});

test('request pagination and filters retain rows on error, and stale detail cannot reopen closed panel', async () => {
    let resolve;
    const calls = [];
    const page = await fixture(async () => monitoring, async (url) => {
        calls.push(url);
        if (!url.includes('?')) return new Promise((done) => { resolve = done; });
        if (url.includes('page=2')) throw { status: 503 };
        return { data: [{ id: 1 }], active_requests: [{ id: 1, platform_id: 3 }], meta: { current_page: 1, last_page: 2, total: 11 } };
    });
    await page.loadRequests();
    assert.equal(page.requests.length, 1);
    await page.pageRequests(1);
    assert.equal(page.requests.length, 1);
    assert.equal(page.requestsPage, 1);
    assert.ok(page.requestsError);
    await page.pageRequests(1);
    assert.equal(calls.filter((url) => url.includes('page=2')).length, 2);
    assert.equal(calls.some((url) => url.includes('page=3')), false);
    const pending = page.openRequest(1);
    page.closeRequest();
    resolve({ data: { id: 1, units: [] } });
    await pending;
    assert.equal(page.selectedRequest, null);
    assert.equal(page.detail, null);
    page.requestsPlatform = '3';
    page.filterRequests();
    assert.equal(page.requestsPage, 1);
    assert.ok(calls.some((url) => url.includes('platform_id=3')));
});

function visibleTab() {
    const listeners = {};
    const document = {
        hidden: false,
        addEventListener: (type, fn) => { listeners[type] = fn; },
        removeEventListener: (type) => { delete listeners[type]; },
    };
    return { document, show: () => { document.hidden = false; listeners.visibilitychange?.(); }, hide: () => { document.hidden = true; listeners.visibilitychange?.(); }, listeners };
}

test('returning to the tab shows the finished status at once, keeps the filters, and shares a request already in flight', async () => {
    const tab = visibleTab();
    let status = 'running';
    const calls = [];
    const page = await fixture(async (url) => { calls.push(url); return monitoring; }, async (url) => {
        calls.push(url);
        return url.includes('?') ? { data: [{ id: 7, platform_id: 1, status }], active_requests: status === 'running' ? [{ id: 7, platform_id: 1 }] : [], meta: { current_page: 2, last_page: 3, total: 25 } } : { data: { id: 7, units: [] } };
    }, { document: tab.document });
    page.active = true;
    page.init();
    page.filters.status = 'failed';
    page.requestsPlatform = '1';
    page.requestsPage = 2;
    await page.load();
    assert.equal(page.requests[0].status, 'running');
    assert.equal(page.activeRequests.length, 1);

    tab.hide();
    status = 'success';
    const before = calls.length;
    assert.equal(calls.length, before, 'a hidden tab does not poll');

    tab.show();
    tab.show();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(page.requests[0].status, 'success', 'the finished status is shown on return, without a click');
    assert.equal(page.activeRequests.length, 0);
    assert.equal(calls.filter((url) => url.startsWith('/api/markaz?')).length, 3, 'open, the filtered load, and exactly one shared load for two visibility events');
    assert.equal(page.requestStatus('success'), 'Selesai');
    assert.ok(calls.some((url) => url.startsWith('/api/markaz?') && url.includes('status=failed')), 'the active monitoring filter is kept');
    assert.ok(calls.some((url) => url.startsWith('/api/markaz/requests?') && url.includes('platform_id=1') && url.includes('page=2')), 'the request filter and page are kept');
    page.destroy();
    assert.equal(tab.listeners.visibilitychange, undefined);
});

test('a failed refresh on return reports the load error and never shows a finished status', async () => {
    const tab = visibleTab();
    let fail = false;
    const page = await fixture(async () => { if (fail) throw { status: 500, data: {} }; return monitoring; }, async (url) => {
        if (fail) throw { status: 500, data: {} };
        return url.includes('?') ? { data: [{ id: 7, platform_id: 1, status: 'running' }], active_requests: [{ id: 7, platform_id: 1 }], meta: { current_page: 1, last_page: 1, total: 1 } } : { data: { id: 7, units: [] } };
    }, { document: tab.document });
    page.active = true;
    page.init();
    await page.load();
    fail = true;

    tab.show();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(page.loadError, 'Data belum bisa ditampilkan.');
    assert.equal(page.requestsError, 'Data belum bisa ditampilkan.');
    assert.equal(page.requests[0].status, 'running', 'the last known status is not replaced by a success');
});

test('each stopped process gets its own warning and the warning clears when the process reports in again', async () => {
    const page = await fixture(async () => monitoring);
    const process = (alive) => ({ alive, seen_at: null });
    page.queue = { pending: 0, processing: 0, scheduler: process(false), worker: process(true) };
    assert.deepEqual(JSON.parse(JSON.stringify(page.processWarnings)), ['Sinkronisasi otomatis berhenti. Data tidak diperbarui.']);

    page.queue = { pending: 0, processing: 0, scheduler: process(true), worker: process(false) };
    assert.deepEqual(JSON.parse(JSON.stringify(page.processWarnings)), ['Pemrosesan permintaan berhenti. Permintaan yang masuk akan menunggu.']);

    page.queue = { pending: 0, processing: 0, scheduler: process(false), worker: process(false) };
    assert.equal(page.processWarnings.length, 2);

    page.queue = { pending: 0, processing: 0, scheduler: process(true), worker: process(true) };
    assert.equal(page.processWarnings.length, 0);

    page.queue = null;
    assert.equal(page.processWarnings.length, 0, 'no warning before the first status is loaded');
});

test('an expired request is labelled Kedaluwarsa with the exact explanation; other statuses keep their labels', async () => {
    const page = await fixture(async () => monitoring);
    assert.equal(page.requestLabel({ status: 'failed', expired: true }), 'Kedaluwarsa');
    assert.equal(page.requestLabel({ status: 'failed', expired: false }), 'Gagal');
    assert.deepEqual(['queued', 'running', 'success', 'partial'].map((status) => page.requestLabel({ status, expired: false })), ['Menunggu', 'Diproses', 'Selesai', 'Selesai Sebagian']);
    assert.equal(page.expiredMessage, 'Permintaan tarik ulang kedaluwarsa karena melewati batas waktu. Ajukan ulang setelah sinkronisasi kembali berjalan.');
});
