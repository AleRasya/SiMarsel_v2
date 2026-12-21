/**
 * Status Transaksi chart (FIX-09-FE-01): turns GET /api/performance/transaction-statuses into five horizontal bars,
 * the Tidak Berhasil subtotal and the note of checkouts without a status. Every number comes from the backend
 * dataset (created-date group, claims included under their Markaz report status); nothing is recalculated here.
 */

import { barWidth, comparisonShare, fieldOf, formatShare, isSideAvailable } from './composition';
import { STATUS_UNAVAILABLE, formatCount, formatRupiah } from './formatters';

export const UNSUCCESSFUL_LABEL = 'Tidak Berhasil';
export const NOMINAL_LABEL = 'Nilai Pesanan (Nominal Bersih)';

const hasNumber = (metric) => metric.available && metric.value !== null;

/** One item of the response (a status or the subtotal): `{ key, label, active, comparison, share_change_percentage_point }`. */
function groupOf(response, item) {
    const field = (name) => fieldOf(item?.active, name, isSideAvailable(response?.active));
    const share = field('share_percentage');
    const purchases = field('purchase_count');
    const claims = field('claim_count');
    const comparison = fieldOf(item?.comparison, 'share_percentage', isSideAvailable(response?.comparison));
    // The bar value is Nominal Bersih (net_nominal, nominal for older rows), labelled so.
    const netNominal = field('net_nominal');
    const nominal = field('nominal');

    return {
        key: item?.key ?? '',
        label: item?.label ?? '',
        value: formatCount(field('count')),
        share: formatShare(share),
        width: barWidth(share),
        purchases: formatCount(purchases),
        claims: formatCount(claims),
        // "1 pembelian · 1 klaim" shown next to the bar, without opening its detail.
        breakdown: hasNumber(purchases) && hasNumber(claims) ? `${formatCount(purchases)} pembelian · ${formatCount(claims)} klaim` : '',
        nominal: formatRupiah({ value: netNominal.value ?? nominal.value, available: netNominal.available }),
        comparison: comparisonShare(comparison, item?.share_change_percentage_point),
    };
}

/** The five bars in the backend order (Success, Pending, Expired, Canceled, Failed); a status of 0 stays a bar. */
export function transactionStatusBars(response) {
    return (response?.statuses ?? []).map((item) => groupOf(response, item));
}

/** Tidak Berhasil under the chart: Expired, Canceled and Failed checkouts, claims included. */
export function unsuccessfulSubtotal(response) {
    const { label, value, share, comparison } = groupOf(response, response?.unsuccessful);

    return { label: label || UNSUCCESSFUL_LABEL, value, share, comparison };
}

/** "Status belum tersedia: 1 checkout" under the chart, only when there is at least one. */
export function unknownStatusNote(response) {
    const unknown = fieldOf(response?.unknown_status?.active, 'count', isSideAvailable(response?.active));
    if (!hasNumber(unknown) || Number(unknown.value) <= 0) return '';

    return `${response.unknown_status.label || STATUS_UNAVAILABLE}: ${formatCount(unknown)} checkout`;
}

export const nominalLabel = (response) => response?.nominal_label || NOMINAL_LABEL;

/** The comparison side is sent whenever the period has one; it can be drawn unless the backend marks it unavailable. */
export const isStatusComparisonAvailable = (response) => isSideAvailable(response?.comparison);
