// Reads the Dashboard deep-link query of the Worksheet (SAV-46) following the SAV-33 contract
// (docs/creative-desk-worksheet-deeplink.md). Pure: no DOM, no routing, no fetch. The serialization back to a URL
// reuses toWorksheetQuery of the SAV-33 module and the request to the backend stays in api.js (SAV-38).
import { CONTENT_TYPES, CONTRIBUTION_METRICS, DEADLINE_CATEGORIES, QUEUE_GROUPS } from '../creativedesk/worksheet-deeplink.js';

const APP_ID = /^app:\d+$/;
const STATUS_ID = /^creative:\d+$/;
const POSITIVE_INT = /^[1-9]\d{0,17}$/;
const MONTH = /^\d{4}-(0[1-9]|1[0-2])$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;

// Query keys of the contract (array keys are written `name[]` in the URL).
const KEYS = ['month', 'date_from', 'date_to', 'apps[]', 'platform_ids[]', 'types[]', 'statuses[]', 'division_ids[]', 'pic_ids[]', 'deadline', 'queue_group', 'pic_metric'];

// `due_today` is the API/URL name; the Worksheet Deadline filter calls it `today`.
const DEADLINE_FILTER = { upcoming: 'upcoming', due_today: 'today', overdue: 'overdue' };

const isRealDate = (value) => {
    if (!DATE.test(value)) {
        return false;
    }
    const date = new Date(`${value}T00:00:00Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
};

// One value stays a string and several become an array, the shape the Worksheet filters and the API query accept.
const pack = (list) => (list.length === 0 ? undefined : list.length === 1 ? list[0] : list);

function takeList(params, name, isValid, known, ignored) {
    const all = [...new Set(params.getAll(`${name}[]`).filter((value) => value !== ''))];
    const kept = all.filter((value) => isValid(value) && (!known || known.has(value)));
    if (kept.length < all.length) {
        ignored.push(`${name}[]`);
    }
    return kept;
}

function takePeriod(params, deadline, ignored) {
    const hasMonth = params.has('month');
    const hasRange = params.has('date_from') || params.has('date_to');
    if (!hasMonth && !hasRange) {
        return null;
    }
    const month = params.get('month');
    if (hasMonth && MONTH.test(month ?? '')) {
        if (hasRange) {
            ignored.push('date_from', 'date_to');
        }
        return { month };
    }
    if (hasMonth) {
        ignored.push('month');
    }
    const from = params.get('date_from') || null;
    const to = params.get('date_to') || null;
    const fromOk = from === null || isRealDate(from);
    const toOk = to === null || isRealDate(to);
    // The API needs both ends, except Overdue which is open-ended backwards and may send date_to alone.
    const complete = (from !== null && to !== null) || (deadline === 'overdue' && from === null && to !== null);
    if (fromOk && toOk && complete && (from === null || to === null || from <= to)) {
        return { dateFrom: from, dateTo: to };
    }
    if (hasRange) {
        ignored.push('date_from', 'date_to');
    }
    return null;
}

/**
 * Parse and validate the deep-link query. Invalid or unsupported values are dropped and named in `ignored`, so
 * opening the page never fails because of the URL. `master` ({ apps, statuses, divisions, pics } Sets of ids as
 * strings) additionally drops ids the master data does not know; pass null to skip that check.
 * `recognized` is true when the URL carries any contract parameter, even an invalid one.
 */
export function parseWorksheetDeepLink(search, master = null) {
    const params = new URLSearchParams(search ?? '');
    const ignored = [];
    const filters = {};

    const apps = takeList(params, 'apps', (value) => APP_ID.test(value), master?.apps, ignored);
    const platformIds = takeList(
        params,
        'platform_ids',
        (value) => POSITIVE_INT.test(value),
        master?.platforms,
        ignored,
    ).map(Number);
    const types = takeList(params, 'types', (value) => CONTENT_TYPES.includes(value), null, ignored);
    const statuses = takeList(params, 'statuses', (value) => STATUS_ID.test(value), master?.statuses, ignored);
    // A Contribution row link carries ids from the Dashboard, including inactive PICs the filter master does not list;
    // the backend validates them, so dropping them here would silently show every PIC.
    const fromRow = CONTRIBUTION_METRICS.includes(params.get('pic_metric')) && !params.has('deadline') && !params.has('queue_group');
    const divisions = takeList(params, 'division_ids', (value) => POSITIVE_INT.test(value), fromRow ? undefined : master?.divisions, ignored);
    const pics = takeList(params, 'pic_ids', (value) => POSITIVE_INT.test(value), fromRow ? undefined : master?.pics, ignored);
    if (platformIds.length) filters.app = pack(platformIds);
    else if (apps.length) filters.app = pack(apps);
    if (types.length) filters.type = pack(types);
    if (statuses.length) filters.productionStatus = pack(statuses);
    if (divisions.length) filters.divisionId = pack(divisions);
    if (pics.length) filters.editorId = pack(pics);

    let deadline = null;
    if (params.has('deadline')) {
        deadline = params.get('deadline');
        if (DEADLINE_CATEGORIES.includes(deadline)) {
            filters.deadline = DEADLINE_FILTER[deadline];
        } else {
            ignored.push('deadline');
            deadline = null;
        }
    }

    let queueGroup = null;
    if (params.has('queue_group')) {
        if (!QUEUE_GROUPS.includes(params.get('queue_group'))) {
            ignored.push('queue_group');
        } else if (deadline) {
            // The API accepts one of deadline or queue_group, never both.
            ignored.push('queue_group');
        } else {
            queueGroup = params.get('queue_group');
        }
    }

    let picMetric = null;
    if (params.has('pic_metric')) {
        if (!CONTRIBUTION_METRICS.includes(params.get('pic_metric'))) {
            ignored.push('pic_metric');
        } else if (deadline || queueGroup) {
            // The API accepts one of pic_metric, deadline or queue_group (422 otherwise).
            ignored.push('pic_metric');
        } else {
            picMetric = params.get('pic_metric');
        }
    }

    const period = takePeriod(params, deadline, ignored);

    return {
        recognized: KEYS.some((key) => params.has(key)),
        filters,
        period,
        queueGroup,
        picMetric,
        ignored: [...new Set(ignored)],
    };
}

export const QUEUE_GROUP_LABELS = Object.freeze({ script: 'Script', editing: 'Editing', qc: 'QC', revision: 'Revisi', upload: 'Upload' });
export const PIC_METRIC_LABELS = Object.freeze({ assigned: 'Jumlah penugasan', completed: 'Produksi selesai' });
