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

test('reset counts only Tipe, Apps and Periode', () => {
    assert.equal(state.activeCount({ ...defaults, type: 'Video' }, defaults), 1);
    assert.equal(state.activeCount({ type: 'Video', app: 'app:1', from: '2026-11-01', to: '2026-11-30' }, defaults), 3);
});

test('a refresh restores the filter from the URL; bad values fall back to the default', () => {
    assert.deepEqual(
        plain(state.fromUrlQuery('?date_from=2026-11-01&date_to=2026-11-30&apps[]=app:1&types[]=Video', defaults)),
        { type: 'Video', app: 'app:1', from: '2026-11-01', to: '2026-11-30' },
    );
    assert.deepEqual(plain(state.fromUrlQuery('?date_from=2026-11-30&date_to=2026-11-01&types[]=video&apps[]=1', defaults)), defaults);
    assert.equal(state.fromUrlQuery('?apps[]=app:9', defaults, ['app:1']).app, null);
});

test('the period control shows the preset a range matches', () => {
    assert.equal(state.presetOf('2026-12-01', '2026-12-31', today), 'this_month');
    assert.equal(state.presetOf('2026-11-01', '2026-11-30', today), 'last_month');
    assert.equal(state.presetOf('2026-11-05', '2026-11-09', today), 'custom');
});
