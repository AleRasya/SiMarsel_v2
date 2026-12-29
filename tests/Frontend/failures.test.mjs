import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

async function load(file, mocks = {}, globals = {}) {
    const context = vm.createContext(globals);
    const module = new vm.SourceTextModule(await readFile(new URL(`../../resources/js/${file}`, import.meta.url), 'utf8'), { context });
    await module.link((specifier) => new vm.SyntheticModule(Object.keys(mocks[specifier]), function () {
        for (const [key, value] of Object.entries(mocks[specifier])) this.setExport(key, value);
    }, { context }));
    await module.evaluate();
    return module.namespace;
}

const { LOAD_FAILED, loadErrorMessage } = await load('http.js', {}, { document: { querySelector: () => null } });
const { createFailures } = await load('failures.js', { './http': { LOAD_FAILED } });

// An element stands in for a section: its group comes from the nearest [data-failure-group] ancestor.
const el = (group) => ({ closest: () => (group ? { dataset: { failureGroup: group } } : null) });

test('several sections failing show one page banner and hide the per-section errors', () => {
    const failures = createFailures();
    failures.sync('page', 'summary', LOAD_FAILED, () => {});
    failures.sync('page', 'trend', LOAD_FAILED, () => {});

    assert.equal(failures.merged(el()), true);
    assert.equal(failures.visible(LOAD_FAILED, el()), false);
});

test('one failing section keeps its own error with Coba Lagi and no banner', () => {
    const failures = createFailures();
    failures.sync('page', 'trend', LOAD_FAILED, () => {});

    assert.equal(failures.merged(el()), false);
    assert.equal(failures.visible(LOAD_FAILED, el()), true);
});

test('Coba Lagi on the banner reloads only the failed sections, once per shared request', () => {
    const failures = createFailures();
    const calls = [];
    failures.sync('page', 'summary', LOAD_FAILED, () => calls.push('summary'));
    failures.sync('page', 'summary', LOAD_FAILED, () => calls.push('summary-again'));
    failures.sync('page', 'trend', LOAD_FAILED, () => calls.push('trend'));
    failures.sync('page', 'payment', '', () => calls.push('payment'));

    failures.retryAll(el());

    assert.deepEqual(calls, ['summary-again', 'trend']);
});

test('a section that loads again leaves the group, so the banner goes away', () => {
    const failures = createFailures();
    failures.sync('page', 'summary', LOAD_FAILED, () => {});
    failures.sync('page', 'trend', LOAD_FAILED, () => {});
    failures.sync('page', 'trend', '', null);

    assert.equal(failures.merged(el()), false);
    assert.equal(failures.visible(LOAD_FAILED, el()), true);
});

test('messages with another purpose keep their own text while the banner is up', () => {
    const failures = createFailures();
    failures.sync('page', 'a', LOAD_FAILED, () => {});
    failures.sync('page', 'b', LOAD_FAILED, () => {});

    assert.equal(failures.visible('Anda tidak memiliki akses untuk tindakan ini.', el()), true);
    assert.equal(failures.visible('Data tidak ditemukan atau sudah dihapus.', el()), true);
    assert.equal(failures.sync('page', 'c', 'Anda tidak memiliki akses untuk tindakan ini.', () => {}) ?? failures.count('page'), 2);
});

test('failures are counted per tab group', () => {
    const failures = createFailures();
    failures.sync('analysis', 'summary', LOAD_FAILED, () => {});
    failures.sync('codes', 'list', LOAD_FAILED, () => {});

    assert.equal(failures.merged(el('analysis')), false);
    assert.equal(failures.merged(el('codes')), false);

    failures.sync('analysis', 'trend', true, () => {});
    assert.equal(failures.merged(el('analysis')), true);
    assert.equal(failures.merged(el('codes')), false);
});

test('a server error uses the one load message; access and missing data keep theirs', () => {
    assert.equal(loadErrorMessage({ status: 500, data: { message: 'SQLSTATE[42S22]' } }), LOAD_FAILED);
    assert.equal(loadErrorMessage(new TypeError('Failed to fetch')), LOAD_FAILED);
    assert.equal(loadErrorMessage({ status: 403 }), 'Anda tidak memiliki akses untuk tindakan ini.');
    assert.equal(loadErrorMessage({ status: 404 }), 'Data tidak ditemukan atau sudah dihapus.');
});

test('app.js mendaftarkan store dan directive failures sebelum Alpine.start()', () => {
    const app = readFileSync(new URL('../../resources/js/app.js', import.meta.url), 'utf8');

    assert.match(app, /import registerFailures from '\.\/failures'/);
    assert.ok(app.indexOf('registerFailures(Alpine)') > -1, 'registerFailures(Alpine) dipanggil');
    assert.ok(app.indexOf('registerFailures(Alpine)') < app.indexOf('Alpine.start()'), 'dipanggil sebelum Alpine.start()');
});
