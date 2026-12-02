import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadPerformanceModule } from './support/performance-module.mjs';

const { default: dashboardReportExport, EXPORT_STATUS } = await loadPerformanceModule('report-export.js', {
    document: { querySelector: () => null },
});

function setup(fetchFile = async () => ({ blob: 'file', fileName: 'laporan.xlsx' })) {
    const queries = [];
    const saved = [];
    const component = dashboardReportExport({
        fetchFile: (query) => {
            queries.push(query);
            return fetchFile(query);
        },
        save: (blob, name) => saved.push(name),
    });
    Object.assign(component, { filterQuery: 'preset=last_7_days', filterInvalid: false });

    return { component, queries, saved };
}

test('the report follows the filter, the trend grouping and the day shown', async () => {
    const { component, queries, saved } = setup();
    component.rememberGranularity({ granularity: 'weekly' });
    component.rememberDay({ day_of_week: 5 });

    await component.exportReport();

    assert.equal(queries[0], 'preset=last_7_days&granularity=weekly&day_of_week=5');
    assert.deepEqual(saved, ['laporan.xlsx']);
    assert.equal(component.exportMessage, EXPORT_STATUS.done);
});

test('a new global filter drops the earlier grouping and day', async () => {
    const { component, queries } = setup();
    component.rememberDay({ day_of_week: 5 });
    component.rememberGranularity({ granularity: 'weekly' });
    component.resetReportChoices();

    await component.exportReport();

    assert.equal(queries[0], 'preset=last_7_days');
});

test('a failure is shown on the action and retrying keeps the same parameters', async () => {
    let attempts = 0;
    const { component, queries, saved } = setup(async () => {
        attempts += 1;
        if (attempts === 1) throw { status: 500, data: { message: 'SQLSTATE' } };
        return { blob: 'file', fileName: null };
    });
    component.rememberDay({ day_of_week: 5 });

    await component.exportReport();
    assert.equal(component.exportFailed, true);
    assert.equal(component.exportMessage, EXPORT_STATUS.failed);

    await component.exportReport();
    assert.equal(queries[1], queries[0]);
    assert.deepEqual(saved, ['laporan_dashboard.xlsx']);
    assert.equal(component.exportFailed, false);
});

test('nothing is requested while the filter is invalid', async () => {
    const { component, queries } = setup();
    component.filterInvalid = true;

    await component.exportReport();

    assert.deepEqual(queries, []);
});
