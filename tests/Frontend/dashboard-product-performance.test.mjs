import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule, plain } from './support/performance-module.mjs';

/** Every request of the default source goes through this stand-in for fetch(). */
const requests = [];
let respond = () => ({ status: 404, body: {} });

const browser = {
    document: { querySelector: () => null },
    window: { location: { search: '', pathname: '/dashboard' }, history: { replaceState() {} } },
    fetch: async (url) => {
        requests.push(new URL(url, 'http://localhost'));
        const { status = 200, body } = await respond(new URL(url, 'http://localhost'));

        return { ok: status < 400, status, json: async () => body };
    },
};

const fixtures = await loadPerformanceModule('fixtures/index.js');
const { default: performanceProductPerformance } = await loadPerformanceModule('product-performance.js', browser);

const flush = () => new Promise((resolve) => setImmediate(resolve));

const QUERY = 'platforms%5B%5D=app-a&preset=last_7_days';
const COLUMNS = ['Produk', 'Total Transaksi', 'Transaksi Berhasil', 'Pending', 'Tidak Berhasil', 'Omzet', 'Kontribusi Transaksi (%)', 'Kontribusi Omzet (%)'];

/**
 * Mounts the table with a `resolve(query, controls)` that answers from `answer(controls)` and records every call.
 */
async function mount(answer, { query = QUERY } = {}) {
    const calls = [];
    const component = performanceProductPerformance({
        resolve: (value, controls) => {
            calls.push({ query: value, controls: plain(controls) });

            return Promise.resolve(answer(controls, calls.length)).then(plain);
        },
    });

    component.applyProductFilter(query);
    await flush();

    return { component, calls };
}

const respondWith = (fixture) => () => fixture;
const rowNamed = (component, name, platform) => plain(component.productRows.find((row) => row.name === name && (!platform || row.platform === platform)));
const cell = (row, key) => row.cells.find((item) => item.key === key).value;
const detail = (row, key) => Object.fromEntries(row.details.find((group) => group.key === key).items.map(({ label, value }) => [label, value]));
const lastControls = (calls) => calls.at(-1).controls;

test('parent AC-01 / FE AC-01: eight columns in order with the platform under each product, no Konversi or AOV', async () => {
    const { component } = await mount(respondWith(fixtures.groupPurchaseProducts));

    assert.deepEqual(plain(component.productColumns.map(({ label }) => label)), COLUMNS);
    assert.deepEqual(
        plain(component.productColumns.map(({ key }) => key)),
        plain(fixtures.groupPurchaseProducts.columns.map(({ key }) => key)),
        'the same eight columns, in the same order, as the backend dataset',
    );
    assert.ok(!component.productColumns.some(({ label }) => /Konversi|AOV/i.test(label)));

    const a = rowNamed(component, 'Produk A');
    assert.equal(a.platform, 'App A');
    assert.equal(a.cells.length, 7, 'one cell per metric column; the product is the row header');
    assert.equal(component.productState, 'ready');
});

test('FE AC-01: a product of the same name on two platforms stays two rows with their own platform', async () => {
    const { component } = await mount(respondWith(fixtures.sameNameProducts));

    assert.deepEqual(plain(component.productRows.map(({ name, platform }) => `${name} · ${platform}`)), ['Paket SKD · App A', 'Paket SKD · App B']);
    assert.deepEqual(plain(component.productRows.map(({ key }) => key)), ['app-a:name:paket skd', 'app-b:name:paket skd']);
    assert.equal(cell(rowNamed(component, 'Paket SKD', 'App A'), 'total_transactions'), '2', '"Paket SKD" and " paket  skd " in one row');
    assert.equal(cell(rowNamed(component, 'Paket SKD', 'App B'), 'total_transactions'), '1');
    assert.equal(new Set(component.productRows.map(({ detailId }) => detailId)).size, 2, 'each detail control has its own target');
});

test('parent AC-06 / FE AC-04: Total 3, Berhasil 1, Pending 1, Klaim 1 and Omzet 300.000 with the backend contributions', async () => {
    const { component } = await mount(respondWith(fixtures.groupPurchaseProducts));
    const a = rowNamed(component, 'Produk A');
    const b = rowNamed(component, 'Produk B');

    assert.deepEqual(a.cells.map(({ value }) => value), ['3', '1', '1', '0', 'Rp 300.000', '50%', '75%']);
    assert.deepEqual(b.cells.map(({ value }) => value), ['1', '1', '0', '0', 'Rp 100.000', '50%', '25%']);
    assert.deepEqual(detail(a, 'total'), { Klaim: '1' }, 'Rincian Total shows the claim; the group member row adds nothing');
});

test('parent AC-06: a Failed group purchase shows the recalculated contributions of the backend', async () => {
    const { component } = await mount(respondWith(fixtures.failedGroupPurchaseProducts));

    assert.deepEqual(plain(component.productRows.map(({ name }) => name)), ['Produk B', 'Produk A'], 'backend order: Omzet, largest first');
    assert.deepEqual(rowNamed(component, 'Produk A').cells.map(({ value }) => value), ['3', '0', '1', '1', 'Rp 0', '0%', '0%']);
    assert.deepEqual(rowNamed(component, 'Produk B').cells.map(({ value }) => value), ['1', '1', '0', '0', 'Rp 100.000', '100%', '100%']);
});

test('parent AC-03 / FE AC-02: the detail opens with its button and Expired, Canceled and Failed add up to Tidak Berhasil', async () => {
    const { component } = await mount(respondWith(fixtures.unsuccessfulDetailProducts));
    const a = rowNamed(component, 'Produk A');

    assert.equal(component.isProductDetailOpen(a.key), false);
    component.toggleProductDetail(a.key);
    assert.equal(component.isProductDetailOpen(a.key), true);

    const statuses = detail(a, 'unsuccessful');
    assert.deepEqual(statuses, { Expired: '10', Canceled: '6', Failed: '4' });
    assert.equal(Object.values(statuses).reduce((sum, value) => sum + Number(value), 0), 20);
    assert.equal(cell(a, 'unsuccessful_purchases'), '20');

    component.toggleProductDetail(a.key);
    assert.equal(component.isProductDetailOpen(a.key), false);
});

test('parent AC-02 / FE AC-01: search, sort and page only reload the product table, with the same global filter', async () => {
    const { component, calls } = await mount((controls) => (controls.page === 2 ? fixtures.secondPageProducts : fixtures.firstPageProducts));

    assert.deepEqual(lastControls(calls), { search: '', sort: 'revenue', page: 1 }, 'backend default order');

    component.productSearch = ' Paket ';
    component.searchProducts();
    await flush();
    assert.deepEqual(lastControls(calls), { search: 'Paket', sort: 'revenue', page: 1 });

    component.searchProducts();
    assert.equal(calls.length, 2, 'the same search does not reload');

    component.goToProductPage(2);
    await flush();
    assert.equal(lastControls(calls).page, 2);
    assert.deepEqual(plain(component.productRows.map(({ name }) => name)), ['Paket 02', 'Paket 01'], 'rows of the page the backend returned');
    assert.equal(component.productPagination.page, 'Halaman 2 dari 2');
    assert.equal(component.productPagination.hasNext, false);

    component.sortProducts('product');
    await flush();
    assert.deepEqual(lastControls(calls), { search: 'Paket', sort: 'product', page: 1 }, 'a new sort starts on page 1');

    component.sortProducts('pending_purchases');
    await flush();
    assert.deepEqual(lastControls(calls), { search: 'Paket', sort: 'pending_purchases', page: 1 });

    assert.ok(calls.every(({ query }) => query === QUERY), 'every table control keeps the global filter query');
});

test('the sort offers every column and renders the order the backend returned', async () => {
    const { component, calls } = await mount((controls) => (controls.sort === 'product' ? fixtures.productSortedProducts : fixtures.firstPageProducts));

    assert.deepEqual(plain(component.productSorts.map(({ label }) => label)), COLUMNS);
    assert.equal(component.productRows[0].name, 'Paket 12', 'Omzet by default');

    component.sortProducts('product');
    await flush();
    assert.equal(lastControls(calls).sort, 'product');
    assert.deepEqual(plain(component.productRows.slice(0, 3).map(({ name }) => name)), ['Paket 01', 'Paket 02', 'Paket 03']);
});

test('pages stay within the backend page count', async () => {
    const { component, calls } = await mount((controls) => (controls.page === 2 ? fixtures.secondPageProducts : fixtures.firstPageProducts));

    assert.equal(component.productPagination.page, 'Halaman 1 dari 2');
    assert.equal(component.productPagination.hasPrevious, false);

    component.goToProductPage(0);
    component.goToProductPage(1);
    assert.equal(calls.length, 1, 'page 1 is already shown');

    component.goToProductPage(5);
    await flush();
    assert.equal(lastControls(calls).page, 2, 'clamped to the last page');
});

test('parent AC-04: the contributions keep the main filter divisor while the search and page change', async () => {
    const contributions = (component) => {
        const a = rowNamed(component, 'Produk A');

        return [cell(a, 'transaction_contribution'), cell(a, 'revenue_contribution')];
    };

    const { component } = await mount((controls) => (controls.search ? fixtures.divisorSearchedProducts : fixtures.divisorProducts));
    assert.deepEqual(contributions(component), ['80%', '40%'], '80 of 100 transactions, Rp8 juta of Rp20 juta');

    component.productSearch = 'produk a';
    component.searchProducts();
    await flush();
    assert.deepEqual(plain(component.productRows.map(({ name }) => name)), ['Produk A']);
    assert.deepEqual(contributions(component), ['80%', '40%'], 'after the search');

    component.clearProductSearch();
    await flush();
    assert.deepEqual(contributions(component), ['80%', '40%'], 'after clearing the search');

    const paged = await mount(respondWith(fixtures.divisorSecondPageProducts));
    assert.equal(paged.component.productPagination.page, 'Halaman 2 dari 2');
    assert.deepEqual(contributions(paged.component), ['80%', '40%'], 'on page 2 of one row per page');
});

test('FE AC-02: a search without a match keeps the search and clearing it restores the products', async () => {
    const { component, calls } = await mount((controls) => (controls.search ? fixtures.noMatchProducts : fixtures.firstPageProducts));

    component.productSearch = 'tidak ada';
    component.searchProducts();
    await flush();

    assert.equal(component.productState, 'no-match');
    assert.equal(component.productNoMatchMessage, 'Tidak ada produk yang cocok dengan "tidak ada".');
    assert.equal(component.productSearch, 'tidak ada', 'the search stays in its input');
    assert.equal(component.productPagination.visible, false);

    component.clearProductSearch();
    await flush();

    assert.equal(component.productSearch, '');
    assert.equal(lastControls(calls).search, '');
    assert.equal(component.productState, 'ready');
    assert.equal(component.productRows.length, 10);
});

test('a new global filter reloads page 1 and keeps the search and the sort of the table', async () => {
    const { component, calls } = await mount((controls) => (controls.page === 2 ? fixtures.secondPageProducts : fixtures.firstPageProducts));

    component.productSearch = 'Paket';
    component.searchProducts();
    component.sortProducts('product');
    await flush();
    component.goToProductPage(2);
    await flush();
    component.toggleProductDetail(component.productRows[0].key);

    component.applyProductFilter('preset=today');
    await flush();

    assert.deepEqual(calls.at(-1), { query: 'preset=today', controls: { search: 'Paket', sort: 'product', page: 1 } });
    assert.deepEqual(plain(component.productOpenDetails), [], 'details of the previous result close');
});

test('an empty filter and unavailable data show the backend message in the table', async () => {
    const empty = await mount(respondWith(fixtures.emptyProducts));
    assert.equal(empty.component.productState, 'empty');
    assert.equal(empty.component.productEmptyMessage, 'Tidak ada data produk untuk filter yang dipilih.');

    const unavailable = await mount(respondWith(fixtures.unavailableProducts));
    assert.equal(unavailable.component.productState, 'empty');
    assert.equal(unavailable.component.productEmptyMessage, 'Data periode aktif belum tersedia.');
});

test('a contribution without a divisor in the main filter reads Belum bisa dihitung, Omzet still follows the payment date', async () => {
    const zero = await mount(respondWith(fixtures.zeroDivisorProducts));
    const pending = rowNamed(zero.component, 'Produk A');
    assert.deepEqual([cell(pending, 'transaction_contribution'), cell(pending, 'revenue_contribution')], ['Belum bisa dihitung', 'Belum bisa dihitung']);

    const paid = await mount(respondWith(fixtures.paidOnlyProducts));
    const paidOnly = rowNamed(paid.component, 'Produk A');
    assert.deepEqual(paidOnly.cells.map(({ value }) => value), ['0', '0', '0', '0', 'Rp 90.000', 'Belum bisa dihitung', '100%']);
});

test('a failed request shows the error and Coba Lagi retries with the same filter, search, sort and page', async () => {
    const { component, calls } = await mount((controls, count) => {
        if (count === 3) return Promise.reject({ status: 500, data: { message: 'SQLSTATE[HY000]' } });

        return controls.page === 2 ? fixtures.secondPageProducts : fixtures.firstPageProducts;
    });

    component.goToProductPage(2);
    await flush();
    component.sortProducts('product');
    await flush();

    assert.equal(component.productState, 'error');
    assert.equal(component.productError, 'Performa produk belum bisa ditampilkan.', 'no technical detail');
    assert.deepEqual(plain(component.productRows), [], 'the previous rows are not shown as this result');

    component.retryProducts();
    await flush();

    assert.deepEqual(calls.at(-1), calls.at(-2), 'the same query and controls');
    assert.equal(component.productState, 'ready');
});

test('an older response never replaces the latest one', async () => {
    let releaseFirst;
    const first = new Promise((resolve) => { releaseFirst = () => resolve(fixtures.firstPageProducts); });
    const { component } = await mount((controls, count) => (count === 1 ? first : fixtures.noMatchProducts));

    component.productSearch = 'tidak ada';
    component.searchProducts();
    await flush();
    releaseFirst();
    await flush();

    assert.equal(component.productState, 'no-match');
});

test('FE AC-03: the table reads the Dashboard path GET /api/performance/products, never the legacy Products endpoints', async () => {
    requests.length = 0;
    respond = () => ({ body: { data: plain(fixtures.groupPurchaseProducts) } });

    const component = performanceProductPerformance();
    component.applyProductFilter(QUERY);
    await flush();

    component.productSearch = 'Produk A';
    component.searchProducts();
    await flush();

    assert.equal(component.productState, 'ready');
    assert.equal(requests.length, 2);
    assert.ok(requests.every(({ pathname }) => pathname === '/api/performance/products'));
    assert.ok(requests.every(({ pathname }) => !pathname.startsWith('/api/products')));

    const [initial, searched] = requests.map(({ searchParams }) => Object.fromEntries(searchParams));
    assert.deepEqual(initial, { 'platforms[]': 'app-a', preset: 'last_7_days', sort: 'revenue', page: '1' }, 'an empty search is not sent');
    assert.deepEqual(searched, { ...initial, search: 'Produk A' });
});

test('A vanished page reloads the last available page with the same filter, search and sort', async () => {
    const second = plain(fixtures.secondPageProducts);
    const first = plain(fixtures.firstPageProducts);
    let shrunk = false;
    const { component, calls } = await mount(({ page }) => {
        if (page === 3 && shrunk) {
            return { ...second, rows: [], pagination: { ...second.pagination, current_page: 3, last_page: 2 } };
        }
        if (page === 3) {
            return { ...second, pagination: { ...second.pagination, current_page: 3, last_page: 3 } };
        }
        if (page === 2) return second;

        return { ...first, pagination: { ...first.pagination, last_page: 3 } };
    });

    component.productSearch = 'Paket';
    component.searchProducts();
    component.sortProducts('product');
    await flush();
    component.goToProductPage(3);
    await flush();
    assert.equal(component.productPagination.current, 3);

    shrunk = true;
    component.retryProducts();
    await flush();

    assert.deepEqual(calls.slice(-2), [
        { query: QUERY, controls: { search: 'Paket', sort: 'product', page: 3 } },
        { query: QUERY, controls: { search: 'Paket', sort: 'product', page: 2 } },
    ]);
    assert.equal(component.productPagination.page, 'Halaman 2 dari 2');
    assert.equal(component.productState, 'ready');
    assert.equal(component.productLoading, false);
});
