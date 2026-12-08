// Worksheet Deep-Link Filter Contract (SAV-33 / parent SAV-9).
// Defines parameter names, valid values, source identifiers, and Dashboard-indicator-to-Worksheet
// parameter mapping. Pure contract module: no DOM, no URL reading, no routing (owned by SAV-32 & SAV-46).

export const WORKSHEET_PATH = '/creative-desk/create-konten';

export const CONTENT_TYPES = Object.freeze(['Video', 'Carousel', 'Singlepost']);
export const DEADLINE_CATEGORIES = Object.freeze(['upcoming', 'due_today', 'overdue']);
export const QUEUE_GROUPS = Object.freeze(['script', 'editing', 'qc', 'revision', 'upload']);
export const EDITOR_METRIC_DATE_BASIS = Object.freeze({
    assigned: 'events.at',
    completed: 'contents.creative_done_at',
});
export const NON_DRILLDOWN_INDICATORS = Object.freeze(['calendar_target', 'individual_kpi']);

const APP_ID_PATTERN = /^app:\d+$/;
const STATUS_ID_PATTERN = /^creative:\d+$/;
const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const ISO_MONTH_PATTERN = /^\d{4}-(0[1-9]|1[0-2])$/;

const isPositiveInt = (value) => Number.isInteger(value) && value > 0;

function uniqueValid(values, predicate) {
    if (!Array.isArray(values)) return [];

    return [...new Set(values.filter(predicate))];
}

function normalizeGlobalScope(globalFilter = {}) {
    const apps = uniqueValid(globalFilter.apps, (value) => typeof value === 'string' && APP_ID_PATTERN.test(value));
    const types = uniqueValid(globalFilter.types, (value) => CONTENT_TYPES.includes(value));
    const statuses = uniqueValid(globalFilter.statuses, (value) => typeof value === 'string' && STATUS_ID_PATTERN.test(value));
    const divisionIds = uniqueValid(globalFilter.divisionIds ?? globalFilter.division_ids, isPositiveInt);

    return { apps, types, statuses, divisionIds };
}

// Serialize a validated deep-link parameter object into `/creative-desk/create-konten?...`.
// Empty/null/irrelevant fields are omitted; arrays are deduplicated.
export function toWorksheetQuery(params = {}) {
    const query = new URLSearchParams();

    if (params.deadline && DEADLINE_CATEGORIES.includes(params.deadline)) {
        query.set('deadline', params.deadline);
    }

    if (params.queue_group && QUEUE_GROUPS.includes(params.queue_group)) {
        query.set('queue_group', params.queue_group);
    }

    for (const editorId of uniqueValid(params.editor_ids, isPositiveInt)) {
        query.append('editor_ids[]', String(editorId));
    }

    if (params.editor_metric && Object.hasOwn(EDITOR_METRIC_DATE_BASIS, params.editor_metric)) {
        query.set('editor_metric', params.editor_metric);
        query.set('date_basis', params.date_basis || EDITOR_METRIC_DATE_BASIS[params.editor_metric]);
    }

    if (typeof params.month === 'string' && ISO_MONTH_PATTERN.test(params.month) && !params.date_from && !params.date_to) {
        query.set('month', params.month);
    } else {
        if (typeof params.date_from === 'string' && ISO_DATE_PATTERN.test(params.date_from)) {
            query.set('date_from', params.date_from);
        }
        if (typeof params.date_to === 'string' && ISO_DATE_PATTERN.test(params.date_to)) {
            query.set('date_to', params.date_to);
        }
    }

    for (const app of uniqueValid(params.apps, (value) => typeof value === 'string' && APP_ID_PATTERN.test(value))) {
        query.append('apps[]', app);
    }

    for (const type of uniqueValid(params.types, (value) => CONTENT_TYPES.includes(value))) {
        query.append('types[]', type);
    }

    for (const status of uniqueValid(params.statuses, (value) => typeof value === 'string' && STATUS_ID_PATTERN.test(value))) {
        query.append('statuses[]', status);
    }

    for (const divisionId of uniqueValid(params.division_ids, isPositiveInt)) {
        query.append('division_ids[]', String(divisionId));
    }

    return query.toString();
}

export function toWorksheetUrl(params = {}) {
    const query = toWorksheetQuery(params);

    return `${WORKSHEET_PATH}${query ? `?${query}` : ''}`;
}

function finalize(params) {
    const query = toWorksheetQuery(params);

    return {
        path: WORKSHEET_PATH,
        params,
        query,
        url: `${WORKSHEET_PATH}${query ? `?${query}` : ''}`,
    };
}

// SAV-6 (SAV-23 / SAV-56): Deadline Monitoring category -> Worksheet deep-link.
// Supports bounded ranges (upcoming, due_today) and open-ended overdue (deadline_from: null, deadline_to: yesterday).
// Returns null when category is invalid or both deadline bounds are null (no overlap with active period).
export function buildDeadlineDeepLink(category, globalFilter = {}) {
    if (!category || !DEADLINE_CATEGORIES.includes(category.key)) {
        return null;
    }

    const dateFrom = typeof category.deadline_from === 'string' && ISO_DATE_PATTERN.test(category.deadline_from)
        ? category.deadline_from
        : null;
    const dateTo = typeof category.deadline_to === 'string' && ISO_DATE_PATTERN.test(category.deadline_to)
        ? category.deadline_to
        : null;

    if (!dateFrom && !dateTo) {
        return null;
    }

    const { apps, types } = normalizeGlobalScope(globalFilter);
    const params = { deadline: category.key };

    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;
    if (apps.length > 0) params.apps = apps;
    if (types.length > 0) params.types = types;

    return finalize(params);
}

// SAV-7 (SAV-26): Production Queue group -> Worksheet deep-link.
// Uses backend group.key as-is without inventing status mappings in the frontend.
export function buildQueueDeepLink(group, globalFilter = {}) {
    const key = typeof group === 'string' ? group : group?.key;
    if (!QUEUE_GROUPS.includes(key)) {
        return null;
    }

    const { apps, types } = normalizeGlobalScope(globalFilter);
    const params = { queue_group: key };

    const month = globalFilter.month;
    const dateFrom = globalFilter.dateFrom ?? globalFilter.date_from;
    const dateTo = globalFilter.dateTo ?? globalFilter.date_to;

    if (typeof month === 'string' && ISO_MONTH_PATTERN.test(month) && !dateFrom && !dateTo) {
        params.month = month;
    } else {
        if (typeof dateFrom === 'string' && ISO_DATE_PATTERN.test(dateFrom)) params.date_from = dateFrom;
        if (typeof dateTo === 'string' && ISO_DATE_PATTERN.test(dateTo)) params.date_to = dateTo;
    }

    if (apps.length > 0) params.apps = apps;
    if (types.length > 0) params.types = types;

    return finalize(params);
}

// SAV-8 (SAV-29): Editing Contribution metric (assigned vs completed) -> Worksheet deep-link.
// Accepts the `item.drilldown.assigned` or `item.drilldown.completed` object from SAV-29.
// Never infers division_ids[] from editor metadata unless explicitly active in globalFilter.
export function buildEditorContributionDeepLink(metricPayload, globalFilter = {}) {
    if (!metricPayload || typeof metricPayload !== 'object') {
        return null;
    }

    const metric = metricPayload.editor_metric;
    if (!Object.hasOwn(EDITOR_METRIC_DATE_BASIS, metric)) {
        return null;
    }

    const editorIds = uniqueValid(metricPayload.editor_ids, isPositiveInt);
    if (editorIds.length === 0) {
        return null;
    }

    const { apps, types, divisionIds } = normalizeGlobalScope(globalFilter);
    const params = {
        editor_ids: editorIds,
        editor_metric: metric,
        date_basis: EDITOR_METRIC_DATE_BASIS[metric],
    };

    const dateFrom = metricPayload.date_from ?? globalFilter.dateFrom ?? globalFilter.date_from;
    const dateTo = metricPayload.date_to ?? globalFilter.dateTo ?? globalFilter.date_to;
    if (typeof dateFrom === 'string' && ISO_DATE_PATTERN.test(dateFrom)) params.date_from = dateFrom;
    if (typeof dateTo === 'string' && ISO_DATE_PATTERN.test(dateTo)) params.date_to = dateTo;
    if (apps.length > 0) params.apps = apps;
    if (types.length > 0) params.types = types;
    if (divisionIds.length > 0) params.division_ids = divisionIds;

    return finalize(params);
}

// Unified indicator dispatcher. Target indicators from SAV-5 (calendar_target, individual_kpi)
// have no direct content-record drilldown and explicitly return null.
export function buildWorksheetDeepLink(indicator, payload, globalFilter = {}) {
    if (NON_DRILLDOWN_INDICATORS.includes(indicator)) {
        return null;
    }

    switch (indicator) {
        case 'deadline':
            return buildDeadlineDeepLink(payload, globalFilter);
        case 'production_queue':
            return buildQueueDeepLink(payload, globalFilter);
        case 'editor_contribution':
            return buildEditorContributionDeepLink(payload, globalFilter);
        default:
            return null;
    }
}
