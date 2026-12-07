/**
 * Metode Pembayaran table (FIX-10-FE-01): turns `method_comparison` (docs/api/payment-methods.md) into seven columns,
 * the comparison and its change under each of the six metric values, and the status details of each method.
 * Every number, the change included, comes from the backend dataset; nothing is recalculated in the browser.
 *
 * - Total Transaksi, Transaksi Berhasil, Pending, Tidak Berhasil, Konversi Transaksi and the details (Rincian Total,
 *   Rincian Tidak Berhasil) follow the created date
 * - Omzet follows the payment date
 */

import {
    COMPARISON_UNAVAILABLE,
    conversionNote,
    formatCount,
    formatPercent,
    formatPercentagePoints,
    formatRelativeChange,
    formatRupiah,
} from './formatters';

const EMPTY_METHOD_LABEL = 'Belum Ada Metode Pembayaran';
export const EMPTY_MESSAGE = 'Tidak ada data metode pembayaran untuk filter yang dipilih.';

const BASIS_LABELS = Object.freeze({ created: 'Tanggal dibuat', paid: 'Tanggal bayar' });

const METRICS = Object.freeze([
    { key: 'total_transactions', label: 'Total Transaksi', basis: 'created', format: formatCount },
    { key: 'success_purchases', label: 'Transaksi Berhasil', basis: 'created', format: formatCount },
    { key: 'pending_purchases', label: 'Pending', basis: 'created', format: formatCount },
    { key: 'unsuccessful_purchases', label: 'Tidak Berhasil', basis: 'created', format: formatCount },
    { key: 'conversion', label: 'Konversi Transaksi', basis: 'created', format: formatPercent },
    { key: 'revenue', label: 'Omzet', basis: 'paid', format: formatRupiah },
]);

const UNSUCCESSFUL_STATUSES = Object.freeze([
    { key: 'expired', label: 'Expired' },
    { key: 'canceled', label: 'Canceled' },
    { key: 'failed', label: 'Failed' },
]);

/** Direction of `changes.<column>.trend`; each has its text, so no meaning depends on color. */
const DIRECTIONS = Object.freeze({
    up: { symbol: '▲', label: 'Naik' },
    down: { symbol: '▼', label: 'Turun' },
    same: { symbol: '=', label: 'Tidak berubah' },
});

const NO_CHANGE = Object.freeze({ text: '', symbol: '', label: '' });

/** Seven columns in their fixed order: Metode Pembayaran, then the six metrics with their date basis. */
export const PAYMENT_METHOD_COLUMNS = Object.freeze([
    { key: 'payment_method', label: 'Metode Pembayaran', basis: '' },
    ...METRICS.map(({ key, label, basis }) => ({ key, label, basis: BASIS_LABELS[basis] })),
]);

/** A value of one side (`active` or `comparison`) as the `{ value, available }` metric the formatters take. */
const metricOf = (side, key) => ({ value: side?.[key] ?? null, available: Boolean(side) && side[key] !== undefined });

/**
 * Change text from the backend: relative percent, or percentage points for Konversi. A change without a percentage
 * (comparison 0) still shows the direction of the value.
 */
function changeOf(change) {
    const direction = DIRECTIONS[change?.trend];
    if (!direction) return NO_CHANGE;

    if (change.value === null || change.value === undefined) return { text: direction.label, symbol: direction.symbol, label: '' };

    const metric = { value: change.value, available: true };
    const text = change.unit === 'percentage_point' ? formatPercentagePoints(metric) : formatRelativeChange(metric);

    return { text, ...direction };
}

/** "Sementara · 1 status belum tersedia" under Konversi when the active side has purchases without a status. */
function provisionalNote(active) {
    return conversionNote({ is_provisional: active?.conversion_is_provisional === true, unknown_status_count: active?.unknown_status_count });
}

/** Active value, then the comparison (or the backend note in its place) and the change right under it. */
function cellOf(metric, row, comparisonMessage, isTrimmed) {
    const hasComparison = Boolean(row.comparison);
    const change = row.changes?.[metric.key];
    const activeBasis = change?.active_basis_value;
    const comparisonBasis = change?.comparison_basis_value;
    const hasMatchedValues = isTrimmed && activeBasis != null && comparisonBasis != null;

    return {
        key: metric.key,
        value: metric.format(metricOf(row.active, metric.key)),
        comparison: hasComparison ? metric.format(metricOf(row.comparison, metric.key)) : comparisonMessage,
        hasComparison,
        changeBasis: hasMatchedValues
            ? `${metric.format({ value: activeBasis, available: true })} vs ${metric.format({ value: comparisonBasis, available: true })}`
            : '',
        change: isTrimmed && !hasMatchedValues ? NO_CHANGE : changeOf(change),
        note: metric.key === 'conversion' ? provisionalNote(row.active) : '',
    };
}

const item = (key, label, side) => ({ key, label, value: formatCount(metricOf(side, key)) });

/** Rincian Total: the claim count and the Konversi numerator and divisor (claims excluded from both). */
function totalDetail(active) {
    return {
        key: 'total',
        title: 'Rincian Total',
        items: [
            item('claim_checkouts', 'Klaim', active),
            item('success_purchases', 'Pembelian Success', active),
            item('purchase_attempts', 'Seluruh Percobaan Pembelian', active),
        ],
    };
}

/** Rincian Tidak Berhasil: `unsuccessful_breakdown`, which always adds up to Tidak Berhasil. */
function unsuccessfulDetail(active) {
    return {
        key: 'unsuccessful',
        title: 'Rincian Tidak Berhasil',
        items: UNSUCCESSFUL_STATUSES.map(({ key, label }) => item(key, label, active?.unsuccessful_breakdown)),
    };
}

function methodLabel(row) {
    const name = typeof row?.name === 'string' ? row.name.trim() : '';

    return name || EMPTY_METHOD_LABEL;
}

/**
 * Rows in backend order. `comparisonMessage` is `method_comparison.comparison.message`, shown in place of every
 * comparison when only the comparison is missing.
 */
export function paymentMethodRows(rows, comparisonMessage, isTrimmed) {
    const missing = comparisonMessage || COMPARISON_UNAVAILABLE;

    return (rows ?? []).map((row) => ({
        key: row.key ?? 'unassigned',
        name: methodLabel(row),
        cells: METRICS.map((metric) => cellOf(metric, row, missing, isTrimmed)),
        details: [totalDetail(row.active), unsuccessfulDetail(row.active)],
    }));
}
