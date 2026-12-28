import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule, plain } from './support/performance-module.mjs';

/** fetch() stand-in for GET /api/performance/product-types, answering from the fixtures. */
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
const { default: performanceProductType } = await loadPerformanceModule('product-type.js', browser);
const { default: performanceTransactionStatus } = await loadPerformanceModule('transaction-status.js', browser);

const flush = () => new Promise((resolve) => setImmediate(resolve));

/** Answers like the backend: the fixture built for the requested metric. */
const respondWith = (fixture) => (query, { metric }) => Promise.resolve(plain(fixture(metric)));

async function mount({ query = 'preset=today', resolve } = {}) {
    const calls = [];
    const component = performanceProductType({
        resolve: resolve && ((...args) => {
            calls.push(plain(args));

            return resolve(...args);
        }),
    });

    component.applyProductTypeFilter(query);
    await flush();

    return { component, calls };
}

const bars = (component) => plain(component.productTypeBars.map(({ name, value, share }) => [name, value, share]));
const conversions = (component) => plain(component.productTypeConversions);

async function switchMetric(component, metric) {
    component.setProductTypeMetric(metric);
    await flush();
}

test('reads GET /api/performance/product-types with the filter query and the chosen metric', async () => {
    requests.length = 0;
    respond = (url) => ({ body: { data: plain(fixtures.twoTypeProductType(url.searchParams.get('metric'))) } });

    const component = performanceProductType();
    component.applyProductTypeFilter('platforms%5B%5D=app-a&preset=last_7_days');
    await flush();
    await switchMetric(component, 'revenue');

    assert.deepEqual(requests, [
        '/api/performance/product-types?platforms%5B%5D=app-a&preset=last_7_days&metric=success_payments',
        '/api/performance/product-types?platforms%5B%5D=app-a&preset=last_7_days&metric=revenue',
    ]);
    assert.deepEqual(bars(component)[0], ['Perdana', 'Rp 8.000.000', '40%']);
});

test('the metric starts on Transaksi Berhasil and both options are labelled', async () => {
    const { component, calls } = await mount({ resolve: respondWith(fixtures.twoTypeProductType) });

    assert.equal(component.productTypeMetric, 'success_payments');
    assert.deepEqual(calls[0][1], { metric: 'success_payments' });
    assert.deepEqual(plain(component.productTypeMetrics), [
        { value: 'success_payments', label: 'Transaksi Berhasil' },
        { value: 'revenue', label: 'Omzet' },
    ]);
});

test('parent AC-02 / FE AC-01: Omzet swaps values and shares from 80%/20% to 40%/60% in its own unit', async () => {
    const { component, calls } = await mount({ resolve: respondWith(fixtures.twoTypeProductType) });

    assert.deepEqual(bars(component), [['Perdana', '80', '80%'], ['Perpanjangan', '20', '20%']]);

    await switchMetric(component, 'revenue');

    assert.deepEqual(bars(component), [['Perdana', 'Rp 8.000.000', '40%'], ['Perpanjangan', 'Rp 12.000.000', '60%']]);
    assert.deepEqual(plain(component.productTypeBars.map(({ width }) => width)), ['40%', '60%']);
    assert.deepEqual(calls.map(([, options]) => options.metric), ['success_payments', 'revenue']);

    await switchMetric(component, 'revenue');
    await switchMetric(component, 'unknown');
    assert.equal(component.productTypeMetric, 'revenue', 'an unknown metric is ignored');
    assert.equal(calls.length, 2, 'the same or an unknown metric does not reload');
});

test('parent AC-03 / FE AC-01: Konversi per type stays the same when the metric changes', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.twoTypeProductType) });
    const before = conversions(component);

    await switchMetric(component, 'revenue');

    assert.deepEqual(conversions(component), before);
    assert.deepEqual(before.map(({ name, value, detail }) => [name, value, detail]), [
        ['Perdana', '80%', '80 dari 100 percobaan pembelian'],
        ['Perpanjangan', '50%', '20 dari 40 percobaan pembelian'],
    ]);
});

test('parent AC-03: other and empty types are their own groups; Konversi with a purchase without status is Sementara', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.mixedProductType) });
    const before = conversions(component);

    assert.deepEqual(bars(component), [
        ['Perdana', '60', '60%'],
        ['Perpanjangan', '20', '20%'],
        ['Bundling', '15', '15%'],
        ['Tidak diketahui', '5', '5%'],
    ]);

    await switchMetric(component, 'revenue');
    assert.deepEqual(plain(component.productTypeBars.map(({ share }) => share)), ['30%', '45%', '15%', '10%']);
    assert.deepEqual(conversions(component), before);

    assert.deepEqual(before.map(({ value }) => value), ['75%', '80%', '50%', '50%']);
    assert.deepEqual(before.at(-1), {
        id: 'unknown-3',
        name: 'Tidak diketahui',
        value: '50%',
        detail: '5 dari 10 percobaan pembelian',
        note: 'Sementara · 1 status belum tersedia',
    });
    assert.ok(before.slice(0, 3).every(({ note }) => note === ''));
});

test('FE AC-03 / parent AC-05: Perdana 1 payment, Omzet 300.000 and Konversi 1 of 2 (50%) without the claim', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.singlePurchaseProductType) });
    const [perdana] = conversions(component);

    assert.deepEqual(bars(component)[0], ['Perdana', '1', '100%']);
    assert.deepEqual([perdana.value, perdana.detail], ['50%', '1 dari 2 percobaan pembelian']);

    await switchMetric(component, 'revenue');
    assert.deepEqual(bars(component)[0], ['Perdana', 'Rp 300.000', '100%']);
    assert.deepEqual(conversions(component)[0], perdana);
});

test('no divisor leaves Konversi empty while the bar still reads 0', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.singlePurchaseProductType) });
    const renewal = conversions(component)[1];

    assert.deepEqual(bars(component)[1], ['Perpanjangan', '0', '0%']);
    assert.equal(renewal.value, '', 'no divisor leaves the percentage empty');
    assert.equal(renewal.detail, '0 dari 0 percobaan pembelian');
});

test('the detail names the chosen metric; the comparison shows the share change of that metric', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.twoTypeProductType) });

    component.openProductTypeDetail('first_purchase-0');
    assert.equal(component.isProductTypeDetailOpen('first_purchase-0'), true);

    const [perdana] = plain(component.productTypeBars);
    assert.deepEqual([perdana.id, perdana.metric, perdana.value, perdana.share], ['first_purchase-0', 'Transaksi Berhasil', '80', '80%']);

    component.toggleProductTypeComparison();
    assert.equal(component.productTypeComparisonVisible, true);
    assert.deepEqual(plain(component.productTypeBars[0].comparison), { share: '75%', width: '75%', change: 'Naik 5 poin persentase' });

    await switchMetric(component, 'revenue');
    assert.deepEqual([component.productTypeBars[0].metric, component.productTypeBars[0].value], ['Omzet', 'Rp 8.000.000']);
    assert.deepEqual(plain(component.productTypeBars[0].comparison), { share: '50%', width: '50%', change: 'Turun 10 poin persentase' });
});

test('FE AC-02: the product type comparison toggle works apart from Status Transaksi', async () => {
    const { component: productType } = await mount({ resolve: respondWith(fixtures.twoTypeProductType) });
    const status = performanceTransactionStatus({ resolve: () => Promise.resolve(plain(fixtures.hundredStatus)) });
    status.applyStatusFilter('preset=today');
    await flush();

    productType.toggleProductTypeComparison();

    assert.equal(productType.productTypeComparisonVisible, true);
    assert.deepEqual([productType.productType.comparison.date_from, productType.productType.comparison.date_to], ['2026-11-09', '2026-11-09']);
    assert.equal(status.statusComparisonShown, false);
    assert.equal(status.statusComparisonVisible, false);

    productType.toggleProductTypeComparison();
    assert.equal(productType.productTypeComparisonVisible, false);
});

test('a missing comparison reads Pembanding belum tersedia while the bars stay', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.missingComparisonProductType) });

    component.toggleProductTypeComparison();

    assert.equal(component.productTypeComparisonVisible, false);
    assert.equal(component.productTypeComparisonMessage, 'Periode ini tidak punya pembanding.');
    assert.deepEqual(bars(component), [['Perdana', '80', '80%'], ['Perpanjangan', '20', '20%']]);
});

test('a failed load shows the error and drops the previous bars', async () => {
    let fail = false;
    const { component } = await mount({
        resolve: (query, { metric }) => (fail ? Promise.reject(new Error('Network')) : Promise.resolve(plain(fixtures.twoTypeProductType(metric)))),
    });

    fail = true;
    await component.loadProductType();

    assert.equal(component.productTypeState, 'error');
    assert.equal(component.productType, null);
    assert.ok(component.productTypeError);
});
