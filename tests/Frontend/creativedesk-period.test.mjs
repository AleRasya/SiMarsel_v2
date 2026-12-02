import assert from 'node:assert/strict';
import { test } from 'node:test';
import { calendarDays, formatRange, monthLabel, pickDate, presetRange, shiftMonth } from '../../resources/js/pages/creativedesk/period.js';

test('presets resolve from the WIB date the server passes', () => {
    assert.deepEqual(presetRange('today', '2026-11-30'), { from: '2026-11-30', to: '2026-11-30' });
    assert.deepEqual(presetRange('last_7_days', '2026-11-03'), { from: '2026-10-28', to: '2026-11-03' });
    assert.deepEqual(presetRange('this_month', '2026-02-10'), { from: '2026-02-01', to: '2026-02-28' });
    assert.deepEqual(presetRange('last_month', '2026-01-15'), { from: '2025-12-01', to: '2025-12-31' });
});

test('range labels shorten within a month and a year', () => {
    assert.equal(formatRange('2026-11-01', '2026-11-30'), '1-30 Nov 2026');
    assert.equal(formatRange('2026-11-30', '2026-11-30'), '30 Nov 2026');
    assert.equal(formatRange('2026-10-28', '2026-11-03'), '28 Okt - 3 Nov 2026');
    assert.equal(formatRange('2025-12-28', '2026-01-03'), '28 Des 2025 - 3 Jan 2026');
});

test('calendar grid starts on Monday and covers the month', () => {
    const days = calendarDays('2026-11');

    assert.equal(days.indexOf('2026-11-01'), 6); // 1 Nov 2026 is a Sunday
    assert.equal(days.at(-1), '2026-11-30');
    assert.equal(days.filter(Boolean).length, 30);
    assert.equal(monthLabel('2026-11'), 'November 2026');
    assert.equal(shiftMonth('2026-01', -1), '2025-12');
    assert.equal(shiftMonth('2026-12', 1), '2027-01');
});

test('two clicks make a range in either direction', () => {
    const started = pickDate({ from: '2026-11-01', to: '2026-11-30', picking: false }, '2026-11-20');
    assert.deepEqual(started, { from: '2026-11-20', to: '2026-11-20', picking: true });
    assert.deepEqual(pickDate(started, '2026-11-25'), { from: '2026-11-20', to: '2026-11-25', picking: false });
    assert.deepEqual(pickDate(started, '2026-11-05'), { from: '2026-11-05', to: '2026-11-20', picking: false });
});
