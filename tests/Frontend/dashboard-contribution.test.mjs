import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule, plain } from './support/performance-module.mjs';

const browser = {
    document: { querySelector: () => null },
    window: { location: { search: '', pathname: '/dashboard' }, history: { replaceState() {} } },
};

const fixtures = await loadPerformanceModule('fixtures/index.js');
const { default: performanceContribution } = await loadPerformanceModule('contribution.js', browser);

const flush = () => new Promise((resolve) => setImmediate(resolve));
const respondWith = (response) => () => Promise.resolve(plain(response));

const SHARED = ['success_payments', 'revenue', 'contribution'];

async function mount({ query = '', resolve } = {}) {
    const calls = [];
    const component = performanceContribution({
        resolve: resolve && ((value) => {
            calls.push(value);

            return resolve(value);
        }),
    });

    component.applyContributionFilter(query);
    await flush();

    return { component, calls };
}

const headers = (component) => plain(component.contributionColumns.map(({ label }) => label));
const cell = (row, key) => plain(row.cells.find((item) => item.key === key));
const cellsOf = (row, keys) => plain(row.cells.filter(({ key }) => keys.includes(key)));
const statusesOf = (row) => Object.fromEntries(row.statuses.map(({ label, value }) => [label, value]));

test('parent AC-01: each mode has six columns in its order, and switching only swaps the second and fourth', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.todayContribution) });

    assert.deepEqual(headers(component), ['Platform', 'Total Transaksi', 'Transaksi Berhasil', 'Konversi Transaksi', 'Omzet', 'Kontribusi Transaksi']);
    const transactionRow = plain(component.contributionRows[0]);

    component.setContributionMode('downloader');

    assert.deepEqual(headers(component), ['Platform', 'Downloader', 'Transaksi Berhasil', 'Rasio Berhasil / Downloader', 'Omzet', 'Kontribusi Transaksi']);
    const downloaderRow = plain(component.contributionRows[0]);

    assert.equal(downloaderRow.name, transactionRow.name);
    assert.deepEqual([downloaderRow.cells[1], downloaderRow.cells[3], downloaderRow.cells[4]], [transactionRow.cells[1], transactionRow.cells[3], transactionRow.cells[4]]);
    assert.deepEqual(plain(transactionRow.cells.map(({ value }) => value)), ['11', '5', '40%', 'Rp 715.000', '55,56%']);
    assert.deepEqual(plain(downloaderRow.cells.map(({ value }) => value)), ['41', '5', '12,2%', 'Rp 715.000', '55,56%']);
});

test('FE AC-01: with one platform selected, switching mode keeps the main filter and the three shared columns', async () => {
    const query = 'platforms%5B%5D=platform-a&preset=last_7_days';
    const { component, calls } = await mount({ query, resolve: respondWith(fixtures.singlePlatformContribution) });
    const before = component.contributionRows.map((row) => cellsOf(row, SHARED));

    assert.deepEqual(plain(component.contributionRows.map(({ name }) => name)), ['Platform A']);
    assert.deepEqual(plain(before[0].map(({ value }) => value)), ['7', 'Rp 1.260.000', '100%']);

    component.setContributionMode('downloader');
    const after = component.contributionRows.map((row) => cellsOf(row, SHARED));
    component.setContributionMode('transactions');

    assert.equal(component.contributionQuery, query);
    assert.equal(calls.length, 1, 'switching mode does not request the data again');
    assert.deepEqual(after, before);
    assert.deepEqual(component.contributionRows.map((row) => cellsOf(row, SHARED)), before);
});

test('parent AC-02: rows start from the highest Kontribusi Transaksi, with the Omzet comparison under the active Omzet', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.rankedContribution) });
    const [first, second] = component.contributionRows;

    assert.deepEqual([first.name, second.name], ['Platform A', 'Platform B']);
    assert.deepEqual(plain(component.contributionRows.map(({ key }) => key)), plain(fixtures.rankedContribution.platforms.map(({ slug }) => slug)), 'the table keeps the backend ranking');
    assert.deepEqual(cell(first, 'contribution'), { key: 'contribution', value: '75%', note: '' });
    assert.deepEqual(cell(second, 'contribution'), { key: 'contribution', value: '25%', note: '' });
    assert.deepEqual(cell(first, 'revenue'), { key: 'revenue', value: 'Rp 540.000', note: 'Pembanding: Rp 300.000' });
    assert.deepEqual(cell(second, 'revenue'), { key: 'revenue', value: 'Rp 100.000', note: 'Pembanding belum tersedia' });
});

test('parent AC-03: Tampilkan Rincian Status on the 100-created fixture adds up to Total Transaksi', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.hundredCreatedContribution) });
    const [row] = component.contributionRows;

    assert.equal(component.statusDetailsShown, false);
    component.toggleStatusDetails();
    assert.equal(component.statusDetailsShown, true);

    assert.equal(cell(row, 'total_checkouts').value, '100');
    assert.deepEqual(statusesOf(row), { Success: '60', Pending: '20', 'Tidak Berhasil': '12', 'Klaim Kupon': '5', 'Status belum tersedia': '3' });
    assert.equal(row.statuses.reduce((total, { value }) => total + Number(value), 0), 100);

    const withoutUnknown = await mount({ resolve: respondWith(fixtures.statusDetailContribution) });
    assert.ok(!withoutUnknown.component.contributionRows[0].statuses.some(({ label }) => label === 'Status belum tersedia'), 'only when there is one');

    component.toggleStatusDetails();
    assert.equal(component.statusDetailsShown, false, 'the same control closes it again');
});

test('FE AC-02: status details are only in Transaksi; the Omzet comparison stays under the value in both modes', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.todayContribution) });
    component.toggleStatusDetails();

    component.setContributionMode('downloader');
    assert.equal(component.canShowStatusDetails, false);
    assert.equal(component.statusDetailsShown, false);
    component.toggleStatusDetails();
    assert.equal(component.statusDetailsOpen, false, 'the control is not available in Downloader');
    assert.deepEqual(cell(component.contributionRows[0], 'revenue'), { key: 'revenue', value: 'Rp 715.000', note: 'Pembanding: Rp 650.000' });

    component.setContributionMode('transactions');
    assert.equal(component.canShowStatusDetails, true);
    assert.deepEqual(cell(component.contributionRows[0], 'revenue'), { key: 'revenue', value: 'Rp 715.000', note: 'Pembanding: Rp 650.000' });
});

test('FE AC-03: Total 3 = 1 Success, 1 Pending, 1 claim, and Konversi 50% comes from the response', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.statusDetailContribution) });
    const [row] = component.contributionRows;

    assert.equal(cell(row, 'total_checkouts').value, '3');
    assert.equal(cell(row, 'conversion').value, '50%');
    assert.equal(cell(row, 'success_payments').value, '1', 'payment-date column, separate from the status details');
    assert.deepEqual(statusesOf(row), { Success: '1', Pending: '1', 'Tidak Berhasil': '0', 'Klaim Kupon': '1' });
    assert.equal(row.statuses.reduce((total, { value }) => total + Number(value), 0), 3);
});

test('parent AC-04: the ratio shows only for an available Downloader above 0', async () => {
    const downloader = async (downloaders) => {
        const { component } = await mount({ resolve: respondWith(fixtures.downloaderRatioContribution(downloaders)) });
        component.setContributionMode('downloader');

        return component;
    };

    const ratio = await downloader(200);
    assert.deepEqual([cell(ratio.contributionRows[0], 'downloader').value, cell(ratio.contributionRows[0], 'success_ratio').value], ['200', '32,5%']);

    const zero = await downloader(0);
    assert.deepEqual([cell(zero.contributionRows[0], 'downloader').value, cell(zero.contributionRows[0], 'success_ratio').value], ['0', 'Belum dapat dihitung']);

    const empty = await downloader(null);
    assert.deepEqual([cell(empty.contributionRows[0], 'downloader').value, cell(empty.contributionRows[0], 'success_ratio').value], ['Belum tersedia', 'Belum dapat dihitung']);

    empty.setContributionMode('transactions');
    assert.deepEqual(plain(empty.contributionRows[0].cells.map(({ value }) => value)), ['65', '65', '100%', 'Rp 11.700.000', '100%'], 'Transaksi stays usable');
});

test('parent AC-05: contribution uses non-claim Success payments from the buyer row; Total counts the claim separately', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.splitContribution) });
    const rows = Object.fromEntries(component.contributionRows.map((row) => [row.name, row]));
    const a = rows['Platform A'];
    const b = rows['Platform B'];

    assert.deepEqual([cell(a, 'contribution').value, cell(b, 'contribution').value], ['50%', '50%']);
    assert.deepEqual([cell(a, 'total_checkouts').value, cell(b, 'total_checkouts').value], ['2', '2']);
    assert.deepEqual([cell(a, 'conversion').value, cell(b, 'conversion').value], ['100%', '50%']);
    assert.deepEqual([cell(a, 'revenue').value, cell(b, 'revenue').value], ['Rp 300.000', 'Rp 100.000']);
    assert.deepEqual(statusesOf(a), { Success: '1', Pending: '0', 'Tidak Berhasil': '0', 'Klaim Kupon': '1' });
    assert.deepEqual(statusesOf(b), { Success: '1', Pending: '1', 'Tidak Berhasil': '0', 'Klaim Kupon': '0' });
});

test('parent AC-06: the ratio uses non-claim Success payments over Downloader of the same scope', async () => {
    const ratioOf = async (options) => {
        const { component } = await mount({ resolve: respondWith(fixtures.claimRatioContribution(options)) });
        component.setContributionMode('downloader');

        return cell(component.contributionRows[0], 'success_ratio').value;
    };

    assert.equal(await ratioOf({}), '10%', 'the claim is left out: 1 of 10');
    assert.equal(await ratioOf({ status: 'failed' }), '0%');
    assert.equal(await ratioOf({ downloaders: null }), 'Belum dapat dihitung');
    assert.equal(await ratioOf({ downloaders: 0 }), 'Belum dapat dihitung');
});

test('Konversi with a purchase without status is marked Sementara with its count', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.provisionalContribution) });

    assert.deepEqual(cell(component.contributionRows[0], 'conversion'), { key: 'conversion', value: '60%', note: 'Sementara · 1 status belum tersedia' });
    assert.equal(component.contributionRows[0].statuses.at(-1).label, 'Status belum tersedia');
});

test('columns name their date basis, and the ratio is explained as a volume comparison in Downloader only', async () => {
    const { component } = await mount({ resolve: respondWith(fixtures.todayContribution) });
    const basis = () => Object.fromEntries(component.contributionColumns.map(({ label, basis: value }) => [label, value]));

    assert.equal(basis()['Konversi Transaksi'], 'Tanggal dibuat');
    for (const label of ['Transaksi Berhasil', 'Omzet', 'Kontribusi Transaksi']) assert.equal(basis()[label], 'Tanggal bayar');
    assert.equal(component.ratioNote, '');

    component.setContributionMode('downloader');
    assert.match(component.ratioNote, /perbandingan volume/);
});

test('default data source sends the full filter, and retry can recover to an empty state', async () => {
    const urls = [];
    const { default: createContribution } = await loadPerformanceModule('contribution.js', {
        ...browser,
        fetch: async (url) => {
            urls.push(url);

            return urls.length === 1
                ? { ok: false, status: 503, json: async () => ({ message: 'Unavailable' }) }
                : { ok: true, json: async () => ({ data: { platforms: [] } }) };
        },
    });
    const component = createContribution();
    const query = 'preset=date_range&platforms%5B%5D=app-a&date_from=2026-11-01&date_to=2026-11-02&comparison=none';

    component.applyContributionFilter(query);
    await flush();
    assert.equal(component.contributionState, 'error');

    await component.loadContribution();
    assert.equal(component.contributionState, 'empty');
    assert.deepEqual(urls, Array(2).fill('/api/performance/platform-contribution/transaction-metrics?' + query));
});
