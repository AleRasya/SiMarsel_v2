/**
 * `data` of GET /api/performance/transaction-statuses (FIX-09, docs/api/transaction-composition.md), as built by
 * TransactionCompositionService::statusDistribution(). Test data only.
 *
 * - `active` / `comparison`  { date_from, date_to, availability, as_of, source, totals }; `comparison` is null
 *                            when the period has none
 * - `statuses[]`             success, pending, expired, canceled, failed
 * - `unsuccessful`           Tidak Berhasil (Expired + Canceled + Failed, claims included)
 * - `unknown_status`         checkouts without a status
 *   each item: { key, label, active, comparison, share_change_percentage_point } with
 *              { count, purchase_count, claim_count, share_percentage, nominal } per side (null when unknown)
 */

const DAY = '2026-11-10';
const COMPARISON_DAY = '2026-11-09';
const AS_OF = '2026-11-11T00:00:00+07:00';

const STATUSES = [
    ['success', 'Success'],
    ['pending', 'Pending'],
    ['expired', 'Expired'],
    ['canceled', 'Canceled'],
    ['failed', 'Failed'],
];
const UNSUCCESSFUL = ['expired', 'canceled', 'failed'];
const EMPTY = { count: null, purchase_count: null, claim_count: null, share_percentage: null, nominal: null };

const round = (value) => Math.round(value * 100) / 100;
const share = (part, whole) => (whole > 0 ? round((part / whole) * 100) : null);

/**
 * One side from `{ <key>: { purchases, claims, nominal } }` and the checkouts without a status, or the unavailable
 * side when `counts` is null.
 */
function sideOf(counts, { unknown = 0, availability = 'complete', source = 'latest', dateFrom = DAY, dateTo = DAY } = {}) {
    const meta = { date_from: dateFrom, date_to: dateTo, availability, as_of: availability === 'unavailable' ? null : AS_OF, source };

    if (counts === null || availability === 'unavailable') {
        return { meta: { ...meta, totals: { total_checkouts: null, purchase_attempts: null, claim_checkouts: null } }, values: null };
    }

    const raw = Object.fromEntries(STATUSES.map(([key]) => {
        const { purchases = 0, claims = 0, nominal = 0, net_nominal = nominal } = counts[key] ?? {};

        return [key, { purchases, claims, nominal, net_nominal }];
    }));
    raw.unknown = { purchases: unknown, claims: 0, nominal: 0, net_nominal: 0 };
    raw.unsuccessful = UNSUCCESSFUL.reduce((carry, key) => ({
        purchases: carry.purchases + raw[key].purchases,
        claims: carry.claims + raw[key].claims,
        nominal: carry.nominal + raw[key].nominal,
        net_nominal: carry.net_nominal + raw[key].net_nominal,
    }), { purchases: 0, claims: 0, nominal: 0, net_nominal: 0 });

    const groups = [...STATUSES.map(([key]) => key), 'unknown'];
    const total = groups.reduce((sum, key) => sum + raw[key].purchases + raw[key].claims, 0);
    const claims = groups.reduce((sum, key) => sum + raw[key].claims, 0);

    return {
        meta: { ...meta, totals: { total_checkouts: total, purchase_attempts: total - claims, claim_checkouts: claims } },
        values: Object.fromEntries(Object.entries(raw).map(([key, row]) => [key, {
            count: row.purchases + row.claims,
            purchase_count: row.purchases,
            claim_count: row.claims,
            share_percentage: share(row.purchases + row.claims, total),
            nominal: row.nominal,
            net_nominal: row.net_nominal,
        }])),
    };
}

function statusResponse({ active, comparison }) {
    const item = (key, label) => {
        const activeValues = active.values?.[key] ?? EMPTY;
        const comparisonValues = comparison === null ? null : (comparison.values?.[key] ?? EMPTY);
        const change = activeValues.share_percentage === null || comparisonValues?.share_percentage == null
            ? null
            : round(activeValues.share_percentage - comparisonValues.share_percentage);

        return { key, label, active: activeValues, comparison: comparisonValues, share_change_percentage_point: change };
    };
    const isEmpty = active.meta.totals.total_checkouts === 0;

    return {
        period: null,
        date_basis: 'created',
        date_basis_label: 'Berdasarkan tanggal transaksi dibuat',
        nominal_label: 'Nilai Pesanan (Nominal Bersih)',
        is_empty: isEmpty,
        message: isEmpty ? 'Tidak ada data transaksi untuk filter yang dipilih.' : null,
        active: active.meta,
        comparison: comparison?.meta ?? null,
        statuses: STATUSES.map(([key, label]) => item(key, label)),
        unsuccessful: item('unsuccessful', 'Tidak Berhasil'),
        unknown_status: item('unknown', 'Status belum tersedia'),
    };
}

const comparisonSide = (counts) => sideOf(counts, { dateFrom: COMPARISON_DAY, dateTo: COMPARISON_DAY });

/**
 * 100 checkouts: 70 Success (2 claims), 10 Pending, 10 Expired (1 claim), 6 Canceled, 4 Failed → Tidak Berhasil 20.
 * The comparison has 80 checkouts with Tidak Berhasil 20 (25%): 20% vs 25% reads "Turun 5 poin persentase".
 */
const HUNDRED = {
    success: { purchases: 68, claims: 2, nominal: 12240000, net_nominal: 12120000 },
    pending: { purchases: 10, nominal: 1800000, net_nominal: 1780000 },
    expired: { purchases: 9, claims: 1, nominal: 1620000, net_nominal: 1600000 },
    canceled: { purchases: 6, nominal: 1080000, net_nominal: 1060000 },
    failed: { purchases: 4, nominal: 720000, net_nominal: 700000 },
};

export const hundredStatus = statusResponse({
    active: sideOf(HUNDRED),
    comparison: comparisonSide({
        success: { purchases: 52 },
        pending: { purchases: 8 },
        expired: { purchases: 10 },
        canceled: { purchases: 6 },
        failed: { purchases: 4 },
    }),
});

/** Equivalent-hour comparison (preset today): the backend sends that side as unavailable from the snapshot. */
export const missingComparisonStatus = statusResponse({
    active: sideOf(HUNDRED),
    comparison: sideOf(null, { availability: 'unavailable', source: 'snapshot', dateFrom: COMPARISON_DAY, dateTo: COMPARISON_DAY }),
});

/**
 * A Success purchase, a Pending purchase and a Success claim of the same type: Success 2 (1 pembelian, 1 klaim),
 * Pending 1. `unknown` adds checkouts without a status.
 */
export function claimSplitStatus({ unknown = 0 } = {}) {
    return statusResponse({
        active: sideOf({
            success: { purchases: 1, claims: 1, nominal: 180000 },
            pending: { purchases: 1, nominal: 180000 },
        }, { unknown }),
        comparison: comparisonSide({ success: { purchases: 1 }, pending: { purchases: 1 } }),
    });
}

/** The claim has the Expired report status: it counts once, under Expired, and not under Success. */
export const claimOnOtherStatus = statusResponse({
    active: sideOf({
        success: { purchases: 1, nominal: 180000 },
        pending: { purchases: 1, nominal: 180000 },
        expired: { claims: 1 },
    }),
    comparison: comparisonSide({ success: { purchases: 1 }, pending: { purchases: 1 } }),
});

/** Complete period without checkouts: every status reads 0 and every share has no divisor. */
export const emptyCompleteStatus = statusResponse({ active: sideOf({}), comparison: comparisonSide({}) });

/** Coverage is not available for the period: values read "Belum tersedia". */
export const unavailableStatus = statusResponse({ active: sideOf(null, { availability: 'unavailable', source: null }), comparison: null });
