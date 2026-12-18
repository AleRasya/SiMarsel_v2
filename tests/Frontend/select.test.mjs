import assert from 'node:assert/strict';
import { test } from 'node:test';
import { placeList } from '../../resources/js/components/select.js';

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
