import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

const source = await readFile(new URL('../../resources/js/http.js', import.meta.url), 'utf8');

function loadHttp(fetchImpl) {
    const context = vm.createContext({
        Object,
        fetch: fetchImpl,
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

test('http forwards Retry-After header on non-ok responses and stays safe when headers are omitted', async () => {
    const withHeader = await loadHttp(async () => ({
        ok: false,
        status: 429,
        headers: { get: (key) => (key === 'Retry-After' ? '120' : null) },
        json: async () => ({ message: 'Too Many Requests' }),
    }));

    await assert.rejects(
        () => withHeader.http('/api/notifications/unread-count'),
        (err) => err.status === 429 && err.retryAfter === '120',
    );

    const withoutHeaders = await loadHttp(async () => ({
        ok: false,
        status: 403,
        json: async () => ({ message: 'Forbidden' }),
    }));

    await assert.rejects(
        () => withoutHeaders.http('/api/notifications/unread-count'),
        (err) => err.status === 403 && !('retryAfter' in err),
    );
});
