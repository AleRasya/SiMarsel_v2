import assert from 'node:assert/strict';
import { test } from 'node:test';
import { accessibleName, isShown, placeList } from '../../resources/js/components/select.js';

const viewport = { width: 390, height: 800 };

test('daftar muncul di bawah tombol dan selebar tombol', () => {
    const place = placeList({ left: 20, top: 100, bottom: 140, width: 200 }, { width: 120, height: 200 }, viewport);

    assert.deepEqual(place, { left: 20, top: 146, width: 200, maxHeight: 256 });
});

test('daftar pindah ke atas bila ruang bawah sempit', () => {
    const place = placeList({ left: 20, top: 700, bottom: 740, width: 200 }, { width: 200, height: 200 }, viewport);

    assert.equal(place.top, 700 - 6 - 200);
});

test('daftar tidak keluar tepi kanan layar', () => {
    const place = placeList({ left: 300, top: 100, bottom: 140, width: 80 }, { width: 250, height: 100 }, viewport);

    assert.equal(place.left, 390 - 250 - 6);
});

const label = (text) => ({ cloneNode: () => ({ querySelectorAll: () => [], textContent: text }) });
const select = (attributes = {}, labels = []) => ({ labels, title: '', getAttribute: (name) => attributes[name] ?? null });

test('nama diambil dari label pembungkus walau teksnya di dalam span', () => {
    assert.equal(accessibleName(select({}, [label('\n        Filter Divisi\n        ')]), {}), 'Filter Divisi');
});

test('aria-labelledby didahulukan, lalu aria-label', () => {
    const root = { getElementById: (id) => (id === 'judul' ? label('Status Tugas') : null) };

    assert.equal(accessibleName(select({ 'aria-labelledby': 'judul', 'aria-label': 'Lain' }), root), 'Status Tugas');
    assert.equal(accessibleName(select({ 'aria-label': 'Platform' }, [label('Lain')]), root), 'Platform');
    assert.equal(accessibleName(select(), root), 'Pilihan');
});

test('opsi tersembunyi tidak ikut daftar', () => {
    assert.equal(isShown({ hidden: false, style: { display: '' } }), true);
    assert.equal(isShown({ hidden: false, style: { display: 'none' } }), false);
    assert.equal(isShown({ hidden: true, style: { display: '' } }), false);
});
