import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatDisplay, formatMonth, monthGrid, monthLabel, parseIso, parseMonth, toIso, yearPageStart, yearsOfPage } from '../../resources/js/components/date-picker.js';

test('parseIso menolak tanggal yang tidak ada dan format salah', () => {
    assert.deepEqual(parseIso('2026-12-28'), { year: 2026, month: 11, day: 28 });
    assert.equal(parseIso('2026-02-30'), null);
    assert.equal(parseIso('28/12/2026'), null);
    assert.equal(parseIso(''), null);
    assert.equal(parseIso(null), null);
});

test('formatDisplay dan toIso memakai bulan Indonesia dan nol di depan', () => {
    assert.equal(formatDisplay('2026-12-08'), '8 Des 2026');
    assert.equal(formatDisplay('bukan tanggal'), '');
    assert.equal(toIso(2026, 0, 5), '2026-01-05');
    assert.equal(monthLabel(2026, 11), 'Desember 2026');
});

test('monthGrid memulai minggu dari Senin', () => {
    // 1 Des 2026 jatuh pada hari Selasa; 1 Feb 2027 pada hari Senin; 2028 kabisat.
    assert.deepEqual(monthGrid(2026, 11), { lead: 1, days: 31 });
    assert.deepEqual(monthGrid(2027, 1), { lead: 0, days: 28 });
    assert.equal(monthGrid(2028, 1).days, 29);
});

test('parseMonth dan formatMonth hanya menerima YYYY-MM yang valid', () => {
    assert.deepEqual(parseMonth('2026-12'), { year: 2026, month: 11 });
    assert.equal(parseMonth('2026-13'), null);
    assert.equal(parseMonth('2026-00'), null);
    assert.equal(parseMonth('26-12'), null);
    assert.equal(formatMonth('2026-05'), 'Mei 2026');
    assert.equal(formatMonth(''), '');
});

test('halaman tahun berisi 12 tahun dan dijepit ke rentang 4 digit', () => {
    assert.equal(yearPageStart(2026), 2016);
    assert.deepEqual(yearsOfPage(2016), [2016, 2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024, 2025, 2026, 2027]);
    assert.equal(yearPageStart(5), 1000);
    assert.equal(yearPageStart(9999), 9988);
});
