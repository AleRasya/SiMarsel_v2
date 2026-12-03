// Shared filter contract of the CreativeDesk Dashboard (SAV-17), following SAV-16
// (docs/api/creative-desk-dashboard.md, "Parameter Filter Bersama"). Pure: no DOM, no fetch.
//
// A filter is { month, dateFrom, dateTo, apps, types, statuses, divisionIds, editorIds } with contract values:
// apps 'app:<id>', types 'Video' | 'Carousel' | 'Singlepost', statuses 'creative:<id>', ids as integers.
// Filter state and how the UI fills it belong to SAV-19.

const ARRAYS = [
    ['apps', 'apps[]'],
    ['types', 'types[]'],
    ['statuses', 'statuses[]'],
    ['divisionIds', 'division_ids[]'],
    ['editorIds', 'editor_ids[]'],
];

const present = (value) => value !== null && value !== undefined && value !== '';

export const INVALID_FILTER_CODE = 'INVALID_FILTER';

function invalidFilter(message) {
    return Object.assign(new TypeError(message), { code: INVALID_FILTER_CODE });
}

// The query string every Dashboard endpoint takes. Empty values are left out (no value = "Semua");
// duplicates are dropped because the backend answers 422 on them.
export function toQueryString(filter = {}) {
    const { month, dateFrom, dateTo } = filter;

    if (present(month) && (present(dateFrom) || present(dateTo))) {
        throw invalidFilter('A Dashboard filter takes either month or dateFrom/dateTo, not both.');
    }

    if (present(dateFrom) !== present(dateTo)) {
        throw invalidFilter('A Dashboard date range needs both dateFrom and dateTo.');
    }

    const params = new URLSearchParams();

    if (present(month)) {
        params.set('month', month);
    }

    if (present(dateFrom)) {
        params.set('date_from', dateFrom);
        params.set('date_to', dateTo);
    }

    for (const [key, name] of ARRAYS) {
        for (const value of new Set((filter[key] ?? []).filter(present))) {
            params.append(name, value);
        }
    }

    return params.toString();
}

// /filters `data` mapped to { value, label } options for the controls; ids are kept as the contract sends them.
export function mapFilterOptions(data) {
    return {
        apps: (data?.apps ?? []).map((app) => ({ value: app.id, label: app.label })),
        types: (data?.types ?? []).map((type) => ({ value: type, label: type })),
        statuses: (data?.statuses ?? []).map((status) => ({ value: status.id, label: status.label })),
        statusLabel: data?.status_label ?? 'Status Produksi',
        divisions: (data?.divisions ?? []).map((division) => ({ value: division.id, label: division.name })),
        editors: (data?.editors ?? []).map((editor) => ({
            value: editor.id,
            label: editor.fullname,
            isActive: editor.is_active,
            divisionId: editor.division_id,
            division: editor.division?.name ?? null,
        })),
        defaults: data?.defaults ?? null,
    };
}
