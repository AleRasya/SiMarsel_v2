import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

// Loads one page module with fake imports and records what it broadcasts and which refresh it registers.
async function load(path, mocks) {
    const sync = { notified: [], watch: null };
    const all = {
        alpinejs: { default: { data: (_name, value) => { sync.factory = value; } } },
        '../../components/toast': { showToast() {} },
        '../../master-data-sync': {
            notifyMasterDataChanged: (...resources) => sync.notified.push(resources),
            syncMasterData: (_component, resources, refresh) => { sync.watch = { resources, refresh }; return () => {}; },
        },
        ...mocks,
    };
    const context = vm.createContext({ window: { dispatchEvent() {} }, CustomEvent: class { constructor(type) { this.type = type; } } });
    const module = new vm.SourceTextModule(await readFile(new URL(`../../resources/js/pages/${path}`, import.meta.url), 'utf8'), { context });
    await module.link((specifier) => new vm.SyntheticModule(Object.keys(all[specifier]), function () {
        for (const [key, value] of Object.entries(all[specifier])) this.setExport(key, value);
    }, { context }));
    await module.evaluate();
    sync.namespace = module.namespace;
    return sync;
}

// Values built inside the vm context are not reference-equal to host arrays.
const plain = (value) => JSON.parse(JSON.stringify(value));

const httpMocks = (http) => ({ '../../http': { http, errorMessage: (error, fallback) => error.data?.message ?? fallback, validationErrors: ({ data }) => data.errors } });

async function accountsPage(http) {
    const sync = await load('settings/accounts.js', httpMocks(http));
    const page = Object.assign(sync.factory([{ id: 2, code_role: 'EMP' }], [{ id: 1, code_division: 'MKT', name: 'Marketing' }], true), {
        $store: { session: { user: { id: 1 } } }, $nextTick: (callback) => callback(), $root: {}, $refs: {},
    });
    page.init();
    return { page, sync };
}

async function divisionsPage(http) {
    const sync = await load('settings/divisions.js', httpMocks(http));
    const page = Object.assign(sync.factory(true, false), { $nextTick: (callback) => callback(), $root: {}, $refs: {} });
    page.init();
    return { page, sync };
}

test('a new division reaches the Account form options and a deleted one is cleared from filter and form', async () => {
    const divisions = [{ id: 1, code_division: 'MKT', name: 'Marketing', accounts_count: 1 }, { id: 5, code_division: 'SLS', name: 'Sales', accounts_count: 0 }];
    const { page, sync } = await accountsPage(async (url) => ({ data: url === '/api/divisions' ? divisions : [{ id: 2, fullname: 'Staff', username: 'staff', is_active: true, role: { code_role: 'EMP' }, division: { code_division: 'SLS', name: 'Sales' } }] }));
    page.loaded = true;
    assert.deepEqual(plain(sync.watch.resources), ['divisions']);

    await sync.watch.refresh();
    assert.deepEqual(plain(page.divisions.map((division) => division.name)), ['Marketing', 'Sales'], 'Sales is selectable without a manual refresh');

    page.filterDivision = 'SLS';
    page.search = 'sta';
    page.draft.division_id = 5;
    divisions.pop();
    await sync.watch.refresh();
    assert.equal(page.filterDivision, '', 'a filter on a deleted division is cleared');
    assert.equal(page.draft.division_id, '', 'a choice in the open form is cleared');
    assert.equal(page.search, 'sta', 'unrelated filters stay');
});

test('a refreshed Account list keeps a still valid division filter and open form choice', async () => {
    const { page, sync } = await accountsPage(async (url) => ({ data: url === '/api/divisions' ? [{ id: 1, code_division: 'MKT', name: 'Marketing' }] : [] }));
    page.loaded = true;
    page.filterDivision = 'MKT';
    page.form.division_id = '1';
    await sync.watch.refresh();
    assert.equal(page.filterDivision, 'MKT');
    assert.equal(page.form.division_id, '1');
});

test('a failed refresh reports the panel load error instead of keeping a silent success', async () => {
    const { page, sync } = await accountsPage(async () => { throw { status: 500, data: {} }; });
    page.loaded = true;
    await sync.watch.refresh();
    assert.equal(page.loadError, 'Gagal memuat daftar divisi.');
});

test('account create, edit, and delete tell the Division panel to refresh its member counts', async () => {
    const { page, sync } = await accountsPage(async (url, options = {}) => {
        if (options.method === 'DELETE') return {};
        return { data: { id: 9, fullname: 'Baru', username: 'baru', role: { code_role: 'EMP' }, division: null } };
    });
    page.users = [{ id: 2, fullname: 'Staff', username: 'staff', role: { code_role: 'EMP' }, division: null }];
    page.draft = { fullname: 'Baru', username: 'baru', password: 'x', role_id: 2, division_id: '' };
    await page.submitCreate();
    page.openEdit(page.users[0]);
    await page.submitEdit();
    page.openDelete(page.users[0]);
    await page.confirmDelete();
    assert.deepEqual(plain(sync.notified), [['accounts'], ['accounts'], ['accounts']]);
});

test('the Division panel follows account moves, including the member count in an open delete dialog', async () => {
    let count = 3;
    const { page, sync } = await divisionsPage(async () => ({ data: [{ id: 1, code_division: 'MKT', name: 'Marketing', accounts_count: count }] }));
    page.loaded = true;
    page.divisions = [{ id: 1, code_division: 'MKT', name: 'Marketing', accounts_count: 3 }];
    page.openDelete(page.divisions[0]);
    page.search = 'mkt';
    count = 1;

    assert.deepEqual(plain(sync.watch.resources), ['accounts']);
    await sync.watch.refresh();

    assert.equal(page.divisions[0].accounts_count, 1);
    assert.equal(page.deletingDivision.accounts_count, 1, 'the delete dialog shows the latest member count');
    assert.equal(page.modal, 'delete');
    assert.equal(page.search, 'mkt');
    assert.equal(page.loading, false, 'a background refresh does not blank the table');
});

test('the Division panel does nothing before it was ever opened, and announces its own saves', async () => {
    let calls = 0;
    const { page, sync } = await divisionsPage(async (url, options = {}) => {
        calls++;
        return { data: { id: 7, code_division: 'SLS', name: 'Sales', accounts_count: 0 } };
    });
    await sync.watch.refresh();
    assert.equal(calls, 0, 'activate() loads it when the tab opens');

    page.draft = { code_division: 'SLS', name: 'Sales' };
    await page.submitCreate();
    assert.deepEqual(plain(sync.notified), [['divisions']]);
});

test('promo codes reload labels and options when a funnel or source changes, keeping filters and valid choices', async () => {
    let funnels = [{ id: 1, name: 'Webinar baru' }];
    const sync = await load('promo/promo-code.js', {
        '../../http': { errorMessage: (error, fallback) => fallback, validationErrors: () => ({}) },
        './api': {
            fetchPromoCodes: async () => ({ data: [{ id: 1, code: 'HEMAT', funnel: funnels[0], source: null, platform: { id: 1, name: 'A' } }], meta: null }),
            fetchMasters: async (type) => ({ data: type === 'funnel' ? funnels : [] }),
            fetchPlatforms: async () => ({ data: [] }),
            createPromoCode: async () => ({}), deletePromoCode: async () => ({}), updatePromoCode: async () => ({}),
        },
        './filter': { defaultFilter: () => ({ search: '', platform_id: '', page: 1 }), takePrefillFromUrl: () => null, toQueryString: () => '' },
    });
    const management = Object.assign(sync.namespace.default(), { $watch() {}, $root: {} });
    management.init();
    assert.deepEqual(plain(sync.watch.resources), ['funnels', 'sources']);
    management.filter.search = 'hemat';
    management.form.funnel_id = '2';

    await sync.watch.refresh();

    assert.equal(management.items[0].funnel.name, 'Webinar baru', 'the list shows the renamed funnel');
    assert.equal(management.options.funnels[0].name, 'Webinar baru');
    assert.equal(management.form.funnel_id, '', 'a removed funnel is cleared from the open form');
    assert.equal(management.filter.search, 'hemat');
});

for (const [type, resource] of [['funnel', 'funnels'], ['source', 'sources']]) {
    test(`saving a ${type} tells the other promo panels to refresh`, async () => {
        const sync = await load('promo/table.js', {
            '../../http': { errorMessage: (error, fallback) => fallback, validationErrors: () => ({}) },
            './api': {
                fetchMasters: async () => ({ data: [{ id: 1, name: 'Lama' }] }), fetchPlatforms: async () => ({ data: [] }),
                createMaster: async (_type, name) => ({ data: { id: 3, name } }),
                updateMaster: async (_type, id, name) => ({ data: { id, name } }),
                deleteMaster: async () => ({}),
            },
        });
        const table = Object.assign(sync.namespace.promoMasterTable(type, 'Funnel'), { $root: {} });
        table.init();
        assert.deepEqual(plain(sync.watch.resources), ['promo-codes']);
        await table.fetchItems();

        table.openCreate(); table.name = 'Baru'; await table.submit();
        table.openEdit(table.items[0]); table.name = 'Diubah'; await table.submit();
        table.openDelete(table.items[0]); await table.confirmDelete();

        assert.deepEqual(plain(sync.notified), [[resource], [resource], [resource]]);
    });
}
