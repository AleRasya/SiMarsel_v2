import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

async function talentTab(http) {
    const events = [];
    const context = vm.createContext({ encodeURIComponent });
    const mocks = {
        '../../components/toast': { showToast() {} },
        '../../http': {
            http,
            loadErrorMessage: () => 'Data belum bisa ditampilkan.',
            errorMessage: (error, fallback) => error.data?.message ?? fallback,
            validationErrors: ({ data }) => ({ label: data.errors.label[0] }),
        },
    };
    const url = new URL('../../resources/js/pages/create-konten/data-talent.js', import.meta.url);
    const module = new vm.SourceTextModule(await readFile(url, 'utf8'), { context });
    await module.link((specifier) => new vm.SyntheticModule(Object.keys(mocks[specifier]), function () {
        for (const [key, value] of Object.entries(mocks[specifier])) this.setExport(key, value);
    }, { context }));
    await module.evaluate();

    const tab = module.namespace.default();
    tab.$dispatch = (name) => events.push(name);
    await tab.fetchItems();
    return { tab, events };
}

const list = (canManage) => ({ data: [{ id: 'talentName:1', label: 'Rina' }], meta: { can_manage: canManage } });

test('an account without manage rights only reads the list', async () => {
    const { tab } = await talentTab(async () => list(false));
    assert.equal(tab.canManage, false);
    assert.equal(tab.items.length, 1);
});

test('a saved or deleted talent asks the page to reload the Nama Talent options', async () => {
    const { tab, events } = await talentTab(async (url, options) => (options?.method === 'POST'
        ? { data: { id: 'talentName:2', label: options.body.label } }
        : options ? {} : list(true)));

    tab.openCreate();
    tab.label = ' Budi ';
    await tab.submit();
    assert.equal(tab.items[1].label, 'Budi');
    assert.equal(events.length, 1);

    tab.openDelete(tab.items[1]);
    await tab.confirmDelete();
    assert.equal(tab.items.length, 1);
    assert.equal(events.length, 2);
});

test('a rejected talent keeps the form open and reloads nothing', async () => {
    const { tab, events } = await talentTab(async (url, options) => {
        if (options) throw { status: 422, data: { errors: { label: ['Nama talent sudah ada.'] } } };
        return list(true);
    });

    tab.openCreate();
    tab.label = 'Rina';
    await tab.submit();
    assert.equal(tab.modal, 'form');
    assert.equal(tab.errors.label, 'Nama talent sudah ada.');
    assert.equal(events.length, 0);
});
