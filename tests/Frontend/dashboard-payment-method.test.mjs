import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule, plain } from './support/performance-module.mjs';

const browser = {
    document: { querySelector: () => null },
    window: { location: { search: '', pathname: '/dashboard' }, history: { replaceState() {} } },
};

const fixtures = await loadPerformanceModule('fixtures/index.js');
const { default: performancePaymentMethod } = await loadPerformanceModule('payment-method.js', browser);
const { resolvePaymentMethod } = await loadPerformanceModule('payment-method-source.js', browser);

const flush = () => new Promise((resolve) => setImmediate(resolve));
const respondWith = (response) => () => Promise.resolve(plain(response));

const COLUMNS = ['Metode Pembayaran', 'Total Transaksi', 'Transaksi Berhasil', 'Pending', 'Tidak Berhasil', 'Konversi Transaksi', 'Omzet'];

async function mount({ query = 'preset=today', resolve } = {}) {
    const calls = [];
    const component = performancePaymentMethod({
        resolve: resolve && ((value) => {
            calls.push(value);

            return resolve(value);
        }),
    });

    component.applyPaymentFilter(query);
    await flush();

    return { component, calls };
}

const rowNamed = (component, name) => plain(component.paymentRows.find((row) => row.name === name));
const cell = (row, key) => row.cells.find((item) => item.key === key);
const values = (row) => row.cells.map(({ value }) => value);
const detail = (row, key) => Object.fromEntries(row.details.find((group) => group.key === key).items.map(({ label, value }) => [label, value]));

test('parent AC-01 / FE AC-01: seven columns in order, each metric with its comparison and change under the value', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.comparedPaymentMethod) });

    assert.deepEqual(plain(component.paymentColumns.map(({ label }) => label)), COLUMNS);
    assert.deepEqual(plain(component.paymentColumns.map(({ basis }) => basis)), ['', 'Tanggal dibuat', 'Tanggal dibuat', 'Tanggal dibuat', 'Tanggal dibuat', 'Tanggal dibuat', 'Tanggal bayar']);

    const qris = rowNamed(component, 'QRIS');
    assert.equal(qris.cells.length, 6, 'one cell per metric column; the method is the row header');
    assert.deepEqual(values(qris), ['105', '60', '20', '20', '60%', 'Rp 10.800.000']);
    assert.deepEqual(qris.cells.map(({ comparison }) => comparison), ['84', '40', '25', '15', '50%', 'Rp 7.200.000']);
    assert.ok(qris.cells.every(({ hasComparison, change }) => hasComparison && change.text), 'every metric has its comparison and change');
    assert.deepEqual(cell(qris, 'revenue').change, { text: '+50%', symbol: '▲', label: 'Naik' });
});

test('Pending and Tidak Berhasil show the direction of the count, also when the comparison is 0', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.comparedPaymentMethod) });
    const transfer = rowNamed(component, 'Transfer Bank');

    assert.equal(cell(transfer, 'pending_purchases').comparison, '0');
    assert.deepEqual(cell(transfer, 'pending_purchases').change, { text: 'Naik', symbol: '▲', label: '' });
    assert.deepEqual(cell(transfer, 'unsuccessful_purchases').change, { text: '-50%', symbol: '▼', label: 'Turun' });
});

test('parent AC-02: QRIS spelling variants share one row and an empty method reads Belum Ada Metode Pembayaran', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.normalizedPaymentMethod) });

    assert.deepEqual(plain(component.paymentRows.map(({ name }) => name)), ['QRIS', 'Belum Ada Metode Pembayaran']);
    assert.equal(component.paymentRows.filter(({ name }) => /qris/i.test(name)).length, 1);
    assert.equal(cell(rowNamed(component, 'QRIS'), 'total_transactions').value, '2', '"QRIS" and " qris " in one row');
    assert.equal(cell(rowNamed(component, 'Belum Ada Metode Pembayaran'), 'total_transactions').value, '1');
    assert.deepEqual(plain(component.paymentRows.map(({ key }) => key)), ['qris', 'unassigned'], 'unique keys for the detail controls');
});

test('parent AC-03 / FE AC-02: the detail opens and closes and its Expired, Canceled and Failed add up to Tidak Berhasil', async () => {
    const { component, calls } = await mount({ resolve: respondWith(fixtures.unsuccessfulDetailPaymentMethod) });
    const qris = rowNamed(component, 'QRIS');

    assert.equal(component.isPaymentDetailOpen('qris'), false);
    component.togglePaymentDetail('qris');
    assert.equal(component.isPaymentDetailOpen('qris'), true);

    const statuses = detail(qris, 'unsuccessful');
    assert.deepEqual(statuses, { Expired: '2', Canceled: '1', Failed: '3' });
    const sum = Object.values(statuses).reduce((total, value) => total + Number(value), 0);
    assert.equal(String(sum), cell(qris, 'unsuccessful_purchases').value);

    component.togglePaymentDetail('qris');
    assert.equal(component.isPaymentDetailOpen('qris'), false, 'the same control closes it again');
    assert.equal(calls.length, 1, 'opening a detail does not reload the data');
});

test('parent AC-04: Konversi 60/100 against 40/80 reads up 10 percentage points', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.comparedPaymentMethod) });
    const conversion = cell(rowNamed(component, 'QRIS'), 'conversion');

    assert.equal(conversion.value, '60%');
    assert.equal(conversion.comparison, '50%');
    assert.deepEqual(conversion.change, { text: '+10 poin persentase', symbol: '▲', label: 'Naik' });
});

test('parent AC-05: Omzet follows the payment date while Total Transaksi follows the created date', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.paidOutsideCreatedPaymentMethod) });
    const qris = rowNamed(component, 'QRIS');

    assert.equal(cell(qris, 'total_transactions').value, '1', 'the payment created before the range is not counted');
    assert.equal(cell(qris, 'success_purchases').value, '1');
    assert.equal(cell(qris, 'revenue').value, 'Rp 300.000', 'its payment in the range adds to Omzet');
});

test('parent AC-06 / FE AC-03: Total 3, Berhasil 1, Pending 1, Klaim 1, Konversi 50% and Omzet 180.000; claim-only has no Konversi', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.claimSplitPaymentMethod) });
    const qris = rowNamed(component, 'QRIS');

    assert.equal(component.paymentColumns.length, 7, 'the detail adds no main column');
    assert.deepEqual(values(qris), ['3', '1', '1', '0', '50%', 'Rp 180.000']);
    assert.deepEqual(detail(qris, 'total'), { Klaim: '1', 'Pembelian Success': '1', 'Seluruh Percobaan Pembelian': '2' });
    assert.ok(qris.cells.every(({ comparison }) => comparison !== ''), 'comparison under every value');

    const coupon = rowNamed(component, 'Coupon Activation');
    assert.deepEqual(values(coupon), ['1', '0', '0', '0', 'Belum bisa dihitung', 'Rp 0']);
    assert.deepEqual(cell(coupon, 'conversion').change, { text: '', symbol: '', label: '' });
    assert.deepEqual(detail(coupon, 'total'), { Klaim: '1', 'Pembelian Success': '0', 'Seluruh Percobaan Pembelian': '0' });
});

test('Konversi with purchases without status is marked Sementara with their count', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.provisionalPaymentMethod) });
    const qris = rowNamed(component, 'QRIS');

    assert.equal(cell(qris, 'conversion').value, '60%');
    assert.equal(cell(qris, 'conversion').note, 'Sementara · 1 status belum tersedia');
    assert.deepEqual(detail(qris, 'total'), { Klaim: '0', 'Pembelian Success': '6', 'Seluruh Percobaan Pembelian': '10' }, 'status-less purchases stay in the divisor');
});

test('only the comparison is missing: active values stay and the comparison place explains it', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.missingComparisonPaymentMethod) });
    const qris = rowNamed(component, 'QRIS');

    assert.equal(component.paymentState, 'ready');
    assert.deepEqual(values(qris), ['105', '60', '20', '20', '60%', 'Rp 10.800.000']);
    assert.ok(qris.cells.every(({ comparison, hasComparison, change }) => comparison === 'Data periode pembanding belum tersedia.' && !hasComparison && change.text === ''));
});

test('an empty filter result shows the empty table state with the backend message', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.emptyPaymentMethod) });

    assert.equal(component.paymentState, 'empty');
    assert.equal(component.paymentEmptyMessage, 'Tidak ada data metode pembayaran untuk filter yang dipilih.');

    const unavailable = await mount({ resolve: respondWith({ ...fixtures.emptyPaymentMethod, is_empty: false, message: 'Data periode aktif belum tersedia.' }) });
    assert.equal(unavailable.component.paymentState, 'empty');
    assert.equal(unavailable.component.paymentEmptyMessage, 'Data periode aktif belum tersedia.');
});

test('a failed load shows the error message without rows', async () => {
    const { component } = await mount({ resolve: () => Promise.reject({ status: 500, data: {} }) });

    assert.equal(component.paymentState, 'error');
    assert.equal(component.paymentError, 'Metode pembayaran belum bisa ditampilkan.');
    assert.equal(component.paymentRows.length, 0);
});

test('a new filter closes open details and a late response of the previous filter is ignored', async () => {
    let release;
    const responses = [new Promise((resolve) => { release = resolve; }), Promise.resolve(plain(fixtures.emptyPaymentMethod))];
    const component = performancePaymentMethod({ resolve: () => responses.shift() });

    component.applyPaymentFilter('preset=today');
    component.togglePaymentDetail('qris');
    component.applyPaymentFilter('preset=yesterday');
    await flush();
    release(plain(fixtures.comparedPaymentMethod));
    await flush();

    assert.equal(component.isPaymentDetailOpen('qris'), false);
    assert.equal(component.paymentState, 'empty');
});

test('the source reads method_comparison of GET /api/performance/payment-methods with the filter query', async () => {
    const calls = [];
    const fetchPaymentMethods = (query) => {
        calls.push(query);

        return Promise.resolve({ data: { is_empty: false, payment_methods: [], method_comparison: plain(fixtures.claimSplitPaymentMethod) } });
    };

    const table = await resolvePaymentMethod('platforms%5B%5D=jadiasn&preset=last_7_days', fetchPaymentMethods);

    assert.deepEqual(calls, ['platforms%5B%5D=jadiasn&preset=last_7_days']);
    assert.deepEqual(plain(table), plain(fixtures.claimSplitPaymentMethod));
    assert.equal(await resolvePaymentMethod('preset=today', () => Promise.resolve({ data: { method_comparison: null } })), null);
});

test('A trimmed comparison displays the matched pair alongside its change and preserves both period totals', async () => {
    const response = plain(fixtures.comparedPaymentMethod);
    response.change_basis = { is_trimmed: true };
    const qris = response.rows.find(({ name }) => name === 'QRIS');
    qris.active.total_transactions = 120;
    qris.comparison.total_transactions = 100;
    qris.changes.total_transactions = {
        value: 0,
        unit: 'percent',
        trend: 'same',
        active_basis_value: 100,
        comparison_basis_value: 100,
    };

    const { component } = await mount({ resolve: respondWith(response) });
    const row = rowNamed(component, 'QRIS');
    const total = cell(row, 'total_transactions');

    assert.equal(total.value, '120');
    assert.equal(total.comparison, '100');
    assert.equal(total.changeBasis, '100 vs 100');
    assert.match(total.change.text, /0%/);
    assert.equal(cell(row, 'revenue').change.text, '', 'a trimmed delta without its basis pair stays hidden');
});
