import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

const state = await loadCreativeDeskModule('filter-state.js');
const today = '2026-12-01';
const defaults = plain(state.defaultState(today));
const decode = (query) => decodeURIComponent(query);

test('the default view is all types, all Apps and the current month', () => {
    assert.deepEqual(defaults, { type: 'all', app: null, from: '2026-12-01', to: '2026-12-31' });
    assert.equal(state.toUrlQuery(defaults, defaults), '');
    assert.equal(state.activeCount(defaults, defaults), 0);
});

test('the URL and the API share the SAV-16 parameters; "Semua" and the default period stay out', () => {
    const chosen = { type: 'Video', app: 'app:1', from: '2026-11-01', to: '2026-11-30' };

    assert.equal(decode(state.toUrlQuery(chosen, defaults)), 'date_from=2026-11-01&date_to=2026-11-30&apps[]=app:1&types[]=Video');
    assert.equal(decode(state.toUrlQuery({ ...defaults, type: 'Carousel' }, defaults)), 'types[]=Carousel');
    assert.deepEqual(plain(state.toContractFilter(chosen)), { dateFrom: '2026-11-01', dateTo: '2026-11-30', apps: ['app:1'], types: ['Video'] });
    assert.deepEqual(plain(state.toContractFilter(defaults)), { dateFrom: '2026-12-01', dateTo: '2026-12-31', apps: [], types: [] });
});

test('reset counts only Tipe, Apps and Periode (plus unresolved URL errors)', () => {
    assert.equal(state.activeCount({ ...defaults, type: 'Video' }, defaults), 1);
    assert.equal(state.activeCount({ type: 'Video', app: 'app:1', from: '2026-11-01', to: '2026-11-30' }, defaults), 3);
    assert.equal(state.activeCount(defaults, defaults, { period: 'Tanggal mulai tidak valid.' }), 1);
    assert.equal(state.activeCount({ ...defaults, app: 'app:999' }, defaults, { app: 'App tidak tersedia. Pilih ulang.' }), 1);
});

test('valid URL parameters restore the filter cleanly', () => {
    const parsed = plain(state.parseUrlQuery('?date_from=2026-11-01&date_to=2026-11-30&apps[]=app:1&types[]=Video', defaults, ['app:1']));

    assert.deepEqual(parsed.state, { type: 'Video', app: 'app:1', from: '2026-11-01', to: '2026-11-30' });
    assert.deepEqual(parsed.errors, { period: null, app: null });
});

test('invalid calendar dates in URL report an error instead of silently switching to current month', () => {
    assert.equal(state.isValidDate('2026-02-28'), true);
    assert.equal(state.isValidDate('2026-02-30'), false);
    assert.equal(state.isValidDate('2024-02-29'), true);
    assert.equal(state.isValidDate('2025-02-29'), false);

    const badStart = plain(state.parseUrlQuery('?date_from=2026-02-30&date_to=2026-03-05', defaults));
    assert.equal(badStart.errors.period, 'Tanggal mulai tidak valid.');

    const badEnd = plain(state.parseUrlQuery('?date_from=2026-02-01&date_to=2026-02-30', defaults));
    assert.equal(badEnd.errors.period, 'Tanggal akhir tidak valid.');

    const halfRange = plain(state.parseUrlQuery('?date_from=2026-02-01', defaults));
    assert.equal(halfRange.errors.period, 'Tanggal akhir tidak valid.');

    const reversed = plain(state.parseUrlQuery('?date_from=2026-11-30&date_to=2026-11-01', defaults));
    assert.equal(reversed.errors.period, 'Rentang tanggal tidak valid.');
});

test('unavailable or malformed Apps in URL report an error and keep the app value instead of resetting to Semua Apps', () => {
    const unavailable = plain(state.parseUrlQuery('?apps[]=app:999', defaults, ['app:1', 'app:2']));
    assert.equal(unavailable.state.app, 'app:999');
    assert.equal(unavailable.errors.app, 'App tidak tersedia. Pilih ulang.');

    const malformed = plain(state.parseUrlQuery('?apps[]=invalid', defaults));
    assert.equal(malformed.state.app, 'invalid');
    assert.equal(malformed.errors.app, 'App tidak tersedia. Pilih ulang.');

    assert.equal(state.validateAppSelection('app:1', ['app:1', 'app:2']), null);
    assert.equal(state.validateAppSelection('app:999', ['app:1', 'app:2']), 'App tidak tersedia. Pilih ulang.');
    assert.equal(state.validateAppSelection(null, ['app:1']), null);
});

test('the period control shows the preset a range matches', () => {
    assert.equal(state.presetOf('2026-12-01', '2026-12-31', today), 'this_month');
    assert.equal(state.presetOf('2026-11-01', '2026-11-30', today), 'last_month');
    assert.equal(state.presetOf('2026-11-05', '2026-11-09', today), 'custom');
});
