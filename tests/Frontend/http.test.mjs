import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

const source = await readFile(new URL('../../resources/js/http.js', import.meta.url), 'utf8');

function loadHttp() {
    const context = vm.createContext({
        Object,
        document: { querySelector: () => null },
    });
    const module = new vm.SourceTextModule(source, { context });

    return module.link(() => {
        throw new Error('Unexpected import');
    }).then(() => module.evaluate()).then(() => module.namespace);
}

test('errorMessage returns server message for 429 and falls back when empty', async () => {
    const { errorMessage } = await loadHttp();

    assert.equal(
        errorMessage({ status: 429, data: { message: 'Terlalu banyak permintaan. Coba lagi dalam 45 detik.' } }),
        'Terlalu banyak permintaan. Coba lagi dalam 45 detik.',
    );

    assert.equal(
        errorMessage({ status: 429, data: {} }),
        'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
    );

    assert.equal(
        errorMessage({ status: 429, data: { message: '' } }),
        'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
    );
});
