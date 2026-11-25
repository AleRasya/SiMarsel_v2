import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

async function fixture(http, requestsHttp = async (url) => url.includes('?') ? ({ data: [], active_requests: [], meta: { current_page: 1, last_page: 1, total: 0 } }) : ({ data: { id: 42, units: [] } })) {
    const context = vm.createContext({ URLSearchParams, Intl, Date });
    const module = new vm.SourceTextModule(await readFile(new URL('../../resources/js/pages/settings/markaz.js', import.meta.url), 'utf8'), { context });
    const mocks = { http: (url, options) => url.startsWith('/api/markaz/requests') ? requestsHttp(url, options) : http(url, options), errorMessage: (error, fallback) => error.data?.message ?? fallback,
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
