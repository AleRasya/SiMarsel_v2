/**
 * `method_comparison` of GET /api/performance/payment-methods (FIX-10-BE-01, docs/api/payment-methods.md) for the
 * Metode Pembayaran tests. The backend computes every value (PaymentMethodComparisonService, read rules of
 * FIX-02-BE-02); these are test data in the same shape:
 * - `is_empty`, `message`        empty filter result, or the active period data is not available yet
 * - `comparison`                 { availability, as_of, source, is_available, message } — `message` explains a missing
 *                                comparison
 * - `rows[]`                     { key, name, is_unassigned, active, comparison (or null), changes.<column> }
 *   - `active` / `comparison`    total_transactions, success_purchases, pending_purchases, unsuccessful_purchases,
 *                                conversion (null without purchase attempts), revenue, purchase_attempts,
 *                                claim_checkouts, unknown_status_count, conversion_is_provisional, conversion_label,
 *                                unsuccessful_breakdown { expired, canceled, failed }, success_payments
 *   - `changes.<column>`         { value, unit: 'percent' | 'percentage_point', trend: 'up' | 'down' | 'same' | null }
 */

const AS_OF = '2026-11-11T00:00:00+07:00';
const COMPARISON_AS_OF = '2026-11-04T00:00:00+07:00';
const UNASSIGNED = 'Belum Ada Metode Pembayaran';

const COLUMNS = [
    { key: 'payment_method', label: 'Metode Pembayaran', unit: null, date_basis: null, change_unit: null },
    { key: 'total_transactions', label: 'Total Transaksi', unit: 'count', date_basis: 'created', change_unit: 'percent' },
    { key: 'success_purchases', label: 'Transaksi Berhasil', unit: 'count', date_basis: 'created', change_unit: 'percent' },
    { key: 'pending_purchases', label: 'Pending', unit: 'count', date_basis: 'created', change_unit: 'percent' },
    { key: 'unsuccessful_purchases', label: 'Tidak Berhasil', unit: 'count', date_basis: 'created', change_unit: 'percent' },
    { key: 'conversion', label: 'Konversi Transaksi', unit: 'percentage', date_basis: 'created', change_unit: 'percentage_point' },
    { key: 'revenue', label: 'Omzet', unit: 'currency', date_basis: 'paid', change_unit: 'percent' },
];

const round = (value) => Math.round(value * 100) / 100;
const share = (part, whole) => (whole > 0 ? round((part / whole) * 100) : null);

/** One side of one method, as PaymentMethodComparisonService::shape() returns it. */
function side({ success = 0, pending = 0, expired = 0, canceled = 0, failed = 0, unknown = 0, claims = 0, revenue = 0, payments = success }) {
    const unsuccessful = expired + canceled + failed;
    const attempts = success + pending + unsuccessful + unknown;

    return {
        total_transactions: attempts + claims,
        success_purchases: success,
        pending_purchases: pending,
        unsuccessful_purchases: unsuccessful,
        conversion: share(success, attempts),
        revenue,
        purchase_attempts: attempts,
        claim_checkouts: claims,
        unknown_status_count: unknown,
        conversion_is_provisional: unknown > 0,
        conversion_label: unknown > 0 ? 'Sementara' : null,
        unsuccessful_breakdown: { expired, canceled, failed },
        success_payments: payments,
    };
}

/** Same rule as the backend: percent relative (null when the comparison is 0), Konversi in percentage points. */
function change(unit, active, comparison) {
    const known = active !== null && active !== undefined && comparison !== null && comparison !== undefined;
    let value = null;

    if (known && unit === 'percentage_point') value = round(active - comparison);
    else if (known && comparison !== 0) value = round(((active - comparison) / comparison) * 100);

    const trend = !known ? null : active > comparison ? 'up' : active < comparison ? 'down' : 'same';

    return { value, unit, trend };
}

function row({ key, name, active, comparison = null }) {
    const activeSide = side(active);
    const comparisonSide = comparison === null ? null : side(comparison);

    return {
        key,
        name: key === null ? UNASSIGNED : name,
        is_unassigned: key === null,
        active: activeSide,
        comparison: comparisonSide,
        changes: Object.fromEntries(COLUMNS.slice(1).map(({ key: column, change_unit: unit }) => [
            column,
            change(unit, activeSide[column], comparisonSide?.[column]),
        ])),
    };
}

function methodComparison(rows, { comparisonMessage = null, isEmpty = false, message = null } = {}) {
    return {
        period: { preset: 'last_7_days', active: { date_from: '2026-11-04', date_to: '2026-11-10' }, comparison: { date_from: '2026-10-28', date_to: '2026-11-03' } },
        is_empty: isEmpty,
        message,
        active: { availability: 'complete', as_of: AS_OF },
        comparison: {
            availability: comparisonMessage === null ? 'complete' : 'unavailable',
            as_of: comparisonMessage === null ? COMPARISON_AS_OF : null,
            source: 'latest',
            is_available: comparisonMessage === null,
            message: comparisonMessage,
        },
        change_basis: { is_trimmed: false },
        columns: COLUMNS,
        rows,
    };
}

/**
 * Three methods with a complete comparison. QRIS: Total 105 (100 purchases, 5 claims), Tidak Berhasil 20 (Expired 10,
 * Canceled 6, Failed 4) and Konversi 60% (60 of 100) against 50% (40 of 80). Transfer Bank has Pending 3 against 0:
 * the change has no percentage but keeps its direction.
 */
export const comparedPaymentMethod = methodComparison([
    row({
        key: 'qris',
        name: 'QRIS',
        active: { success: 60, pending: 20, expired: 10, canceled: 6, failed: 4, claims: 5, revenue: 10800000 },
        comparison: { success: 40, pending: 25, failed: 15, claims: 4, revenue: 7200000 },
    }),
    row({
        key: 'transfer bank',
        name: 'Transfer Bank',
        active: { success: 12, pending: 3, expired: 1, revenue: 2160000 },
        comparison: { success: 12, expired: 2, revenue: 2160000 },
    }),
    row({ key: 'coupon activation', name: 'Coupon Activation', active: { claims: 3 }, comparison: { claims: 2 } }),
]);

/** The same rows without a readable comparison: active values stay, every comparison is null with the backend note. */
export const missingComparisonPaymentMethod = methodComparison(
    comparedPaymentMethod.rows.map((item) => ({
        ...item,
        comparison: null,
        changes: Object.fromEntries(Object.entries(item.changes).map(([key, { unit }]) => [key, { value: null, unit, trend: null }])),
    })),
    { comparisonMessage: 'Data periode pembanding belum tersedia.' },
);

/** "QRIS" and " qris " form one QRIS row (2 transactions); an empty method is Belum Ada Metode Pembayaran, last. */
export const normalizedPaymentMethod = methodComparison([
    row({ key: 'qris', name: 'QRIS', active: { success: 2, revenue: 360000 }, comparison: { success: 1, revenue: 180000 } }),
    row({ key: null, active: { pending: 1 }, comparison: {} }),
]);

/** One QRIS row with all three Tidak Berhasil statuses: Expired 2 + Canceled 1 + Failed 3 = 6. */
export const unsuccessfulDetailPaymentMethod = methodComparison([
    row({
        key: 'qris',
        name: 'QRIS',
        active: { success: 4, expired: 2, canceled: 1, failed: 3, revenue: 720000 },
        comparison: { success: 3, failed: 4, revenue: 540000 },
    }),
]);

/**
 * QRIS: one Success created and paid in the range, plus a payment created before the range and paid in it (net
 * 120.000). Omzet counts both payments; Total Transaksi only the one created in the range.
 */
export const paidOutsideCreatedPaymentMethod = methodComparison([
    row({ key: 'qris', name: 'QRIS', active: { success: 1, payments: 2, revenue: 300000 }, comparison: { success: 1, revenue: 180000 } }),
]);

/**
 * QRIS: a Success purchase net 180.000, a Pending purchase and a Success claim → Total 3, Berhasil 1, Pending 1,
 * Klaim 1, Konversi 50% (1 of 2), Omzet 180.000. Coupon Activation has a claim only: Konversi has no divisor.
 */
export const claimSplitPaymentMethod = methodComparison([
    row({ key: 'qris', name: 'QRIS', active: { success: 1, pending: 1, claims: 1, revenue: 180000 }, comparison: { success: 1, pending: 1, revenue: 180000 } }),
    row({ key: 'coupon activation', name: 'Coupon Activation', active: { claims: 1 }, comparison: { claims: 1 } }),
]);

/** 6 Success, 3 Pending and 1 purchase without status: Konversi 60% Sementara with 1 status belum tersedia. */
export const provisionalPaymentMethod = methodComparison([
    row({ key: 'qris', name: 'QRIS', active: { success: 6, pending: 3, unknown: 1, revenue: 1080000 }, comparison: { success: 5, pending: 5, revenue: 900000 } }),
]);

/** The filter has no transaction: the table shows its empty state with the backend message. */
export const emptyPaymentMethod = methodComparison([], {
    isEmpty: true,
    message: 'Tidak ada data metode pembayaran untuk filter yang dipilih.',
});
