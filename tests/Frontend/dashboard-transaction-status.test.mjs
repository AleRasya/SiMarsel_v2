import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule, plain } from './support/performance-module.mjs';

/** fetch() stand-in for GET /api/performance/transaction-statuses, answering from the fixtures. */
const requests = [];
let respond = null;

const browser = {
    document: { querySelector: () => null },
    window: { location: { search: '', pathname: '/dashboard' }, history: { replaceState() {} } },
    fetch: async (url) => {
        requests.push(url);
        const { status = 200, body } = await respond(new URL(url, 'http://localhost'));

        return { ok: status < 400, status, json: async () => body };
    },
};

const fixtures = await loadPerformanceModule('fixtures/index.js');
const { default: performanceTransactionStatus } = await loadPerformanceModule('transaction-status.js', browser);
const { default: performanceProductType } = await loadPerformanceModule('product-type.js', browser);

const flush = () => new Promise((resolve) => setImmediate(resolve));
const respondWith = (response) => () => Promise.resolve(plain(response));
const productTypeFor = (query, { metric }) => Promise.resolve(plain(fixtures.twoTypeProductType(metric)));

async function mount(factory, apply, { query = 'preset=today', resolve } = {}) {
    const calls = [];
    const component = factory({
        resolve: resolve && ((...args) => {
            calls.push(args);

            return resolve(...args);
        }),
    });

    component[apply](query);
    await flush();

    return { component, calls };
}

const mountStatus = (options) => mount(performanceTransactionStatus, 'applyStatusFilter', options);
const mountProductType = (options) => mount(performanceProductType, 'applyProductTypeFilter', options);

const barsOf = (component) => Object.fromEntries(plain(component.statusBars).map((bar) => [bar.label, bar]));

test('reads GET /api/performance/transaction-statuses with the global filter query', async () => {
    requests.length = 0;
    respond = () => ({ body: { data: plain(fixtures.hundredStatus) } });

    const component = performanceTransactionStatus();
    component.applyStatusFilter('platforms%5B%5D=app-a&preset=last_7_days');
    await flush();

    assert.deepEqual(requests, ['/api/performance/transaction-statuses?platforms%5B%5D=app-a&preset=last_7_days']);
    assert.equal(component.statusState, 'ready');
    assert.equal(barsOf(component).Success.value, '70');
});

test('a validation error of the endpoint is shown in its own chart', async () => {
    respond = () => ({ status: 422, body: { message: 'Preset wajib diisi.', errors: { preset: ['Preset wajib diisi.'] } } });

    const component = performanceTransactionStatus();
    component.applyStatusFilter('');
    await flush();

    assert.equal(component.statusState, 'error');
    assert.ok(component.statusError);
});

test('parent AC-01 / FE AC-01: five bars in order with count, share, nominal detail and the Tidak Berhasil subtotal 20', async () => {
    const { component } = await mountStatus({ resolve: respondWith(fixtures.hundredStatus) });
    const bars = plain(component.statusBars);

    assert.deepEqual(bars.map(({ label }) => label), ['Success', 'Pending', 'Expired', 'Canceled', 'Failed']);
    assert.deepEqual(bars.map(({ value, share }) => [value, share]), [['70', '70%'], ['10', '10%'], ['10', '10%'], ['6', '6%'], ['4', '4%']]);
    assert.deepEqual(bars.map(({ nominal }) => nominal), ['Rp 12.120.000', 'Rp 1.780.000', 'Rp 1.600.000', 'Rp 1.060.000', 'Rp 700.000'], 'the bar reads Nominal Bersih');
    assert.equal(component.statusNominalLabel, 'Nilai Pesanan (Nominal Bersih)');

    const subtotal = plain(component.statusSubtotal);
    assert.deepEqual([subtotal.label, subtotal.value, subtotal.share], ['Tidak Berhasil', '20', '20%'], 'the subtotal includes the Expired claim');
    assert.equal(component.statusUnknownNote, '');
});

test('the detail opens on focus or tap of a bar and closes again; a new filter closes it', async () => {
    const { component } = await mountStatus({ resolve: respondWith(fixtures.hundredStatus) });

    assert.equal(component.isStatusDetailOpen('expired'), false);
    component.openStatusDetail('expired');
    assert.equal(component.isStatusDetailOpen('expired'), true);
    assert.equal(component.isStatusDetailOpen('success'), false, 'one detail at a time');

    component.closeStatusDetail();
    assert.equal(component.statusDetailKey, null);

    component.openStatusDetail('success');
    component.applyStatusFilter('preset=yesterday');
    assert.equal(component.statusDetailKey, null);
});

test('FE AC-02: with the toggle on, 20% vs 25% reads "Turun 5 poin persentase"; off hides the comparison series', async () => {
    const { component, calls } = await mountStatus({ resolve: respondWith(fixtures.hundredStatus) });

    assert.equal(component.statusComparisonVisible, false, 'the comparison starts hidden');

    component.toggleStatusComparison();
    assert.equal(component.statusComparisonVisible, true);
    assert.deepEqual(plain(component.statusSubtotal.comparison), { share: '25%', width: '25%', change: 'Turun 5 poin persentase' });

    component.openStatusDetail('expired');
    assert.deepEqual(plain(barsOf(component).Expired.comparison), { share: '12,5%', width: '12.5%', change: 'Turun 2,5 poin persentase' });
    assert.equal(barsOf(component).Success.comparison.change, 'Naik 5 poin persentase');

    component.toggleStatusComparison();
    assert.equal(component.statusComparisonVisible, false);
    assert.equal(calls.length, 1, 'the toggle never reloads the data');
});

test('FE AC-03 / parent AC-05: Success 2 shows 1 pembelian and 1 klaim next to the bar, Pending 1', async () => {
    const { component } = await mountStatus({ resolve: respondWith(fixtures.claimSplitStatus()) });
    const bars = barsOf(component);

    assert.deepEqual([bars.Success.value, bars.Success.breakdown], ['2', '1 pembelian · 1 klaim']);
    assert.deepEqual([bars.Pending.value, bars.Pending.breakdown], ['1', '1 pembelian · 0 klaim']);
    assert.equal(component.statusUnknownNote, '', 'no note without checkouts without a status');

    const withUnknown = await mountStatus({ resolve: respondWith(fixtures.claimSplitStatus({ unknown: 1 })) });
    assert.equal(withUnknown.component.statusUnknownNote, 'Status belum tersedia: 1 checkout');
});

test('parent AC-05: a claim on another status counts once under that status', async () => {
    const { component } = await mountStatus({ resolve: respondWith(fixtures.claimOnOtherStatus) });
    const bars = barsOf(component);

    assert.deepEqual([bars.Success.value, bars.Success.breakdown], ['1', '1 pembelian · 0 klaim']);
    assert.deepEqual([bars.Expired.value, bars.Expired.breakdown], ['1', '0 pembelian · 1 klaim']);

    const total = plain(component.statusBars).reduce((sum, bar) => sum + Number(bar.purchases) + Number(bar.claims), 0);
    assert.equal(total, 3, 'purchases and claims add up to every checkout, nothing is counted twice');
});

test('a status of 0 stays a readable bar when complete; no divisor leaves the share empty; no coverage reads Belum tersedia', async () => {
    const zero = barsOf((await mountStatus({ resolve: respondWith(fixtures.claimSplitStatus()) })).component);
    assert.deepEqual([zero.Canceled.value, zero.Canceled.share, zero.Canceled.width], ['0', '0%', '0%']);

    const empty = plain((await mountStatus({ resolve: respondWith(fixtures.emptyCompleteStatus) })).component.statusBars);
    assert.equal(empty.length, 5);
    assert.ok(empty.every(({ value, share, width }) => value === '0' && share === '' && width === '0%'));

    const unavailable = plain((await mountStatus({ resolve: respondWith(fixtures.unavailableStatus) })).component.statusBars);
    assert.equal(unavailable.length, 5);
    assert.ok(unavailable.every(({ value }) => value === 'Belum tersedia'));
});

test('parent AC-04: only the Status comparison is on; Perdana vs Perpanjangan stays on the active period', async () => {
    const { component: status } = await mountStatus({ resolve: respondWith(fixtures.hundredStatus) });
    const { component: productType } = await mountProductType({ resolve: productTypeFor });

    status.toggleStatusComparison();

    assert.equal(status.statusComparisonVisible, true);
    assert.deepEqual([status.transactionStatus.comparison.date_from, status.transactionStatus.comparison.date_to], ['2026-11-09', '2026-11-09']);
    assert.match(barsOf(status).Success.comparison.change, /poin persentase$/);

    assert.equal(productType.productTypeComparisonShown, false);
    assert.equal(productType.productTypeComparisonVisible, false);
    assert.equal(productType.productTypeComparisonMessage, '');
});

test('a missing comparison is shown only in its own chart', async () => {
    const { component: status } = await mountStatus({ resolve: respondWith(fixtures.missingComparisonStatus) });
    const { component: productType } = await mountProductType({ resolve: productTypeFor });

    status.toggleStatusComparison();
    productType.toggleProductTypeComparison();

    assert.equal(status.statusComparisonVisible, false);
    assert.equal(status.statusComparisonMessage, 'Pembanding belum tersedia');
    assert.equal(barsOf(status).Success.value, '70', 'the active bars stay');
    assert.equal(productType.productTypeComparisonVisible, true);
    assert.equal(productType.productTypeComparisonMessage, '');
});

test('a failed load shows the error and drops the previous bars', async () => {
    let fail = false;
    const { component } = await mountStatus({
        resolve: () => (fail ? Promise.reject(new Error('Network')) : Promise.resolve(plain(fixtures.hundredStatus))),
    });

    fail = true;
    await component.loadStatus();

    assert.equal(component.statusState, 'error');
    assert.equal(component.transactionStatus, null);
    assert.ok(component.statusError);
});

test('Small share changes retain their direction in both composition charts', async () => {
    const { shareChange } = await loadPerformanceModule('composition.js');

    assert.equal(shareChange(0.04), 'Naik kurang dari 0,1 poin persentase');
    assert.equal(shareChange(-0.04), 'Turun kurang dari 0,1 poin persentase');
    assert.equal(shareChange(0), 'Tidak berubah');
});
