/**
 * `data` of GET /api/performance/product-types (FIX-09, docs/api/transaction-composition.md), as built by
 * TransactionCompositionService::productTypeDistribution(). Test data only. Each fixture takes the requested
 * `metric` (`success_payments` or `revenue`), since the backend builds `value` and the shares for that metric.
 *
 * - `active` / `comparison`  { date_from, date_to, availability, as_of, source, totals }; `comparison` is null
 *                            when the period has none
 * - `product_types[]`        Perdana and Perpanjangan always, other and empty types when present:
 *                            { key, name, active, comparison, share_change_percentage_point } with per side
 *                            { value, share_percentage, success_payments, revenue,
 *                              conversion: { value, success_purchases, purchase_attempts, unknown_status_count,
 *                                            is_provisional, provisional_label } }
 */

const DAY = '2026-11-10';
const COMPARISON_DAY = '2026-11-09';
const AS_OF = '2026-11-11T00:00:00+07:00';
const METRICS = { success_payments: 'Transaksi Berhasil', revenue: 'Omzet' };

const round = (value) => Math.round(value * 100) / 100;
const share = (part, whole) => (whole > 0 ? round((part / whole) * 100) : null);

/** `rows` = { <id>: { payments, revenue, attempts = 0, success = 0, unknown = 0 } }, or null when unavailable. */
function sideOf(rows, metric, { availability = 'complete', source = 'latest', dateFrom = DAY, dateTo = DAY } = {}) {
    const meta = { date_from: dateFrom, date_to: dateTo, availability, as_of: availability === 'unavailable' ? null : AS_OF, source };

    if (rows === null || availability === 'unavailable') return { meta: { ...meta, totals: null }, values: null };

    const list = Object.values(rows);
    const sum = (field) => list.reduce((total, row) => total + (row[field] ?? 0), 0);
    const metricOf = (row) => (metric === 'revenue' ? row.revenue : row.payments);
    const total = list.reduce((value, row) => value + metricOf(row), 0);

    return {
        meta: {
            ...meta,
            totals: {
                value: total,
                success_payments: sum('payments'),
                revenue: sum('revenue'),
                success_purchases: sum('success'),
                purchase_attempts: sum('attempts'),
                unknown_status_count: sum('unknown'),
            },
        },
        values: Object.fromEntries(Object.entries(rows).map(([id, row]) => {
            const { attempts = 0, success = 0, unknown = 0 } = row;

            return [id, {
                value: metricOf(row),
                share_percentage: share(metricOf(row), total),
                success_payments: row.payments,
                revenue: row.revenue,
                conversion: {
                    value: share(success, attempts),
                    success_purchases: success,
                    purchase_attempts: attempts,
                    unknown_status_count: unknown,
                    is_provisional: unknown > 0,
                    provisional_label: unknown > 0 ? 'Sementara' : null,
                },
            }];
        })),
    };
}

/** `types` = [[id, key, name]] in the backend order; `active` / `comparison` = rows per id (see sideOf). */
function productTypeResponse(types, metric, { active, comparison = undefined, activeOptions = {}, comparisonOptions = {} }) {
    const activeSide = sideOf(active, metric, activeOptions);
    const comparisonSide = comparison === undefined
        ? null
        : sideOf(comparison, metric, { dateFrom: COMPARISON_DAY, dateTo: COMPARISON_DAY, ...comparisonOptions });
    const isEmpty = activeSide.meta.totals?.success_payments === 0 && activeSide.meta.totals?.purchase_attempts === 0;

    return {
        period: null,
        metric,
        default_metric: 'success_payments',
        metrics: Object.entries(METRICS).map(([key, label]) => ({ key, label, date_basis: 'paid' })),
        date_basis: {
            metric: 'paid',
            metric_label: 'Berdasarkan tanggal pembayaran',
            conversion: 'created',
            conversion_label: 'Berdasarkan tanggal transaksi dibuat',
        },
        is_empty: isEmpty,
        message: isEmpty ? 'Tidak ada data transaksi untuk filter yang dipilih.' : null,
        active: activeSide.meta,
        comparison: comparisonSide?.meta ?? null,
        product_types: types.map(([id, key, name]) => {
            const activeValues = activeSide.values?.[id] ?? null;
            const comparisonValues = comparisonSide === null ? null : (comparisonSide.values?.[id] ?? null);
            const change = activeValues?.share_percentage == null || comparisonValues?.share_percentage == null
                ? null
                : round(activeValues.share_percentage - comparisonValues.share_percentage);

            return { key, name, active: activeValues, comparison: comparisonValues, share_change_percentage_point: change };
        }),
    };
}

const PERDANA = ['first_purchase', 'first_purchase', 'Perdana'];
const PERPANJANGAN = ['renewal', 'renewal', 'Perpanjangan'];

/**
 * 80 vs 20 payments and Rp8 juta vs Rp12 juta: shares 80%/20% by Transaksi Berhasil, 40%/60% by Omzet.
 * Konversi: Perdana 80 of 100 (80%), Perpanjangan 20 of 40 (50%). Comparison: payments 75/25, revenue 50/50.
 */
const TWO_TYPES = {
    first_purchase: { payments: 80, revenue: 8000000, attempts: 100, success: 80 },
    renewal: { payments: 20, revenue: 12000000, attempts: 40, success: 20 },
};
const TWO_TYPES_COMPARISON = {
    first_purchase: { payments: 75, revenue: 10000000 },
    renewal: { payments: 25, revenue: 10000000 },
};

export const twoTypeProductType = (metric = 'success_payments') => productTypeResponse([PERDANA, PERPANJANGAN], metric, {
    active: TWO_TYPES,
    comparison: TWO_TYPES_COMPARISON,
});

/** Equivalent-hour comparison (preset today): the backend sends that side as unavailable from the snapshot. */
export const missingComparisonProductType = (metric = 'success_payments') => productTypeResponse([PERDANA, PERPANJANGAN], metric, {
    active: TWO_TYPES,
    comparison: null,
    comparisonOptions: { availability: 'unavailable', source: 'snapshot' },
});

/**
 * Perdana, Perpanjangan, another type and the empty type (non-promo transactions included):
 * payments 60/20/15/5, revenue Rp6/9/3/2 juta; the empty type has one purchase without a status (Sementara).
 */
export const mixedProductType = (metric = 'success_payments') => productTypeResponse([
    PERDANA,
    PERPANJANGAN,
    ['other:bundling', 'other', 'Bundling'],
    ['unknown', 'unknown', 'Tidak diketahui'],
], metric, {
    active: {
        first_purchase: { payments: 60, revenue: 6000000, attempts: 80, success: 60 },
        renewal: { payments: 20, revenue: 9000000, attempts: 25, success: 20 },
        'other:bundling': { payments: 15, revenue: 3000000, attempts: 30, success: 15 },
        unknown: { payments: 5, revenue: 2000000, attempts: 10, success: 5, unknown: 1 },
    },
    comparison: {
        first_purchase: { payments: 50, revenue: 5000000 },
        renewal: { payments: 30, revenue: 9000000 },
        'other:bundling': { payments: 15, revenue: 4000000 },
        unknown: { payments: 5, revenue: 2000000 },
    },
});

/**
 * A Success purchase, a Pending purchase and a Success claim of Perdana: 1 payment of net 300.000 and Konversi
 * 1 of 2 (50%); the claim is left out. Perpanjangan has no attempt, so its Konversi has no divisor.
 */
export const singlePurchaseProductType = (metric = 'success_payments') => productTypeResponse([PERDANA, PERPANJANGAN], metric, {
    active: {
        first_purchase: { payments: 1, revenue: 300000, attempts: 2, success: 1 },
        renewal: { payments: 0, revenue: 0 },
    },
    comparison: { first_purchase: { payments: 1, revenue: 300000 }, renewal: { payments: 0, revenue: 0 } },
});
