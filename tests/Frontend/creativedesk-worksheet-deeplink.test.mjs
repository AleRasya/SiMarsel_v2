import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

const mod = await loadCreativeDeskModule('worksheet-deeplink.js');
const {
    WORKSHEET_PATH,
    buildDeadlineDeepLink,
    buildPicContributionDeepLink,
    buildQueueDeepLink,
    buildWorksheetDeepLink,
    toWorksheetUrl,
} = mod;

const decode = (value) => decodeURIComponent(value);

test('deadline indicators map Upcoming, Due Today, open-ended Overdue (SAV-56), and return null when no overlap', () => {
    const globalFilter = { apps: ['app:1', 'app:1'], types: ['Video'], dateFrom: '2026-12-01', dateTo: '2026-12-31' };

    const upcoming = plain(buildDeadlineDeepLink(
        { key: 'upcoming', label: 'Upcoming', count: 5, deadline_from: '2026-12-02', deadline_to: '2026-12-04' },
        globalFilter,
    ));
    assert.equal(upcoming.path, WORKSHEET_PATH);
    assert.equal(
        decode(upcoming.url),
        '/creative-desk/create-konten?deadline=upcoming&date_from=2026-12-02&date_to=2026-12-04&apps[]=app:1&types[]=Video',
    );
    assert.deepEqual(Object.keys(upcoming.params), ['deadline', 'date_from', 'date_to', 'apps', 'types']);

    // Overdue (SAV-56): deadline_from is null, only deadline_to (yesterday WIB) is sent.
    const overdue = plain(buildDeadlineDeepLink(
        { key: 'overdue', label: 'Overdue', count: 3, deadline_from: null, deadline_to: '2026-11-30' },
        { apps: ['app:2'], types: [] },
    ));
    assert.equal(
        decode(overdue.url),
        '/creative-desk/create-konten?deadline=overdue&date_to=2026-11-30&apps[]=app:2',
    );
    assert.equal('date_from' in overdue.params, false);

    // No overlap with active period -> no drilldown available.
    assert.equal(
        buildDeadlineDeepLink({ key: 'due_today', label: 'Due Today', count: 0, deadline_from: null, deadline_to: null }, globalFilter),
        null,
    );
});

test('production queue indicators forward exact SAV-26 group keys and active period without fabricating status mappings', () => {
    const link = plain(buildQueueDeepLink(
        { key: 'revision', label: 'Revisi', count: 4 },
        { dateFrom: '2026-12-01', dateTo: '2026-12-31', apps: ['app:3'], types: ['Carousel'] },
    ));

    assert.equal(
        decode(link.url),
        '/creative-desk/create-konten?queue_group=revision&date_from=2026-12-01&date_to=2026-12-31&apps[]=app:3&types[]=Carousel',
    );
    assert.equal('statuses' in link.params, false);
    assert.equal('deadline' in link.params, false);

    const monthly = plain(buildQueueDeepLink('editing', { month: '2026-12' }));
    assert.equal(decode(monthly.url), '/creative-desk/create-konten?queue_group=editing&month=2026-12');

    assert.equal(buildQueueDeepLink({ key: 'unknown_group' }, {}), null);
});

test('PIC Produksi contribution keeps assigned and completed metrics separate per accounts.id', () => {
    const assigned = plain(buildPicContributionDeepLink(
        { metric: 'assigned', accountId: 7 },
        { dateFrom: '2026-12-01', dateTo: '2026-12-31', apps: ['app:1'], types: ['Video'] },
    ));
    assert.equal(
        decode(assigned.url),
        '/creative-desk/create-konten?pic_ids[]=7&editor_metric=assigned&date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video',
    );
    assert.equal('division_ids' in assigned.params, false);
    assert.equal(decode(assigned.url).includes('date_basis'), false);

    // The clicked PIC replaces the global PIC filter; an active division filter is kept.
    const completed = plain(buildPicContributionDeepLink(
        { metric: 'completed', accountId: 7 },
        { month: '2026-12', divisionIds: [2], picIds: [9] },
    ));
    assert.equal(
        decode(completed.url),
        '/creative-desk/create-konten?pic_ids[]=7&editor_metric=completed&month=2026-12&division_ids[]=2',
    );

    // Rejects display names, non-integer identifiers and unknown metrics.
    assert.equal(buildPicContributionDeepLink({ metric: 'assigned', accountId: 'Budi PIC' }, {}), null);
    assert.equal(buildPicContributionDeepLink({ metric: 'total', accountId: 7 }, {}), null);
});

test('deadline and queue drilldowns forward every active global dimension filter so Worksheet matches the Dashboard count', () => {
    const globalFilter = {
        month: '2026-12',
        apps: ['app:1'],
        types: ['Video'],
        statuses: ['creative:1'],
        divisionIds: [2],
        picIds: [7],
    };
    const dimensions = '&apps[]=app:1&types[]=Video&statuses[]=creative:1&division_ids[]=2';

    const deadline = plain(buildDeadlineDeepLink(
        { key: 'due_today', deadline_from: '2026-12-08', deadline_to: '2026-12-08' },
        globalFilter,
    ));
    assert.equal(
        decode(deadline.url),
        `/creative-desk/create-konten?deadline=due_today&pic_ids[]=7&date_from=2026-12-08&date_to=2026-12-08${dimensions}`,
    );

    const queue = plain(buildQueueDeepLink({ key: 'qc' }, globalFilter));
    assert.equal(
        decode(queue.url),
        `/creative-desk/create-konten?queue_group=qc&pic_ids[]=7&month=2026-12${dimensions}`,
    );
});

test('SAV-5 target indicators (calendar_plans and kpis) never produce Worksheet drilldown URLs', () => {
    assert.equal(buildWorksheetDeepLink('calendar_target', { target: 20, realization: 16 }, {}), null);
    assert.equal(buildWorksheetDeepLink('individual_kpi', { account_id: 7, target: 10 }, {}), null);
    assert.equal(buildWorksheetDeepLink('unknown', {}, {}), null);
    assert.equal(buildWorksheetDeepLink('editor_contribution', { metric: 'assigned', accountId: 7 }, {}), null);
});

test('display labels and invalid identifiers are dropped instead of replacing source IDs', () => {
    const url = decode(toWorksheetUrl({
        apps: ['JadiASN', 'app:1', 'app:1'],
        types: ['Video', 'Reel'],
        statuses: ['Belum diedit', 'creative:2'],
        pic_ids: ['Budi', 0, -1, 5],
        division_ids: ['Creative', 3],
        date_from: '2026-12-01',
        date_to: '2026-12-31',
    }));

    assert.equal(
        url,
        '/creative-desk/create-konten?pic_ids[]=5&date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video&statuses[]=creative:2&division_ids[]=3',
    );
});
