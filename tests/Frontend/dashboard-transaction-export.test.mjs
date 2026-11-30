import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule } from './support/performance-module.mjs';

const { default: transactionExport, LIST_EXPORT_STATUS } = await loadPerformanceModule('transaction-export.js', {
    document: { querySelector: () => null },
});

function setup(fetchFile = async () => ({ blob: 'file', fileName: 'daftar.xlsx' })) {
    const queries = [];
    const saved = [];
    const component = transactionExport({
        fetchFile: (query) => {
            queries.push(query);
            return fetchFile(query);
        },
        save: (blob, name) => saved.push(name),
    });
    Object.assign(component, { mainQuery: 'preset=today', exportQuery: 'preset=today&search=budi&statuses%5B%5D=pending' });

    return { component, queries, saved };
}

test('the file follows the list filter in the chosen format', async () => {
    const { component, queries, saved } = setup();
    component.format = 'csv';

    await component.exportList();

    assert.equal(queries[0], 'preset=today&search=budi&statuses%5B%5D=pending&format=csv');
    assert.deepEqual(saved, ['daftar.xlsx']);
    assert.equal(component.exportMessage, LIST_EXPORT_STATUS.done);
});

test('a failure is shown on the action and retrying keeps the same parameters', async () => {
    let attempts = 0;
    const { component, queries, saved } = setup(async () => {
        attempts += 1;
        if (attempts === 1) throw { status: 500, data: { message: 'SQLSTATE' } };
        return { blob: 'file', fileName: null };
    });

    await component.exportList();
    assert.equal(component.exportFailed, true);
    assert.equal(component.exportMessage, LIST_EXPORT_STATUS.failed);

    await component.exportList();
    assert.equal(queries[1], queries[0]);
    assert.deepEqual(saved, ['daftar_transaksi.xlsx']);
});

test('nothing is requested before the main filter arrives', async () => {
    const { component, queries } = setup();
    component.mainQuery = null;

    await component.exportList();

    assert.deepEqual(queries, []);
});
