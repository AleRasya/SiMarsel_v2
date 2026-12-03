/**
 * Shared pieces of the two composition charts (FIX-09): Status Transaksi and Perdana vs Perpanjangan.
 * Shares and share changes come from the backend dataset (docs/api/transaction-composition.md); only the bar width
 * is derived here.
 */

import { formatPercent } from './formatters';

const points = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

const hasNumber = (metric) => metric.available && metric.value !== null;

/** A side (`active` or `comparison`) can be read unless the backend marks it unavailable. */
export const isSideAvailable = (side) => Boolean(side) && side.availability !== 'unavailable';

/** `{ value, available }` of one field, as the formatters read it. */
export const fieldOf = (values, field, available) => ({ value: values?.[field] ?? null, available });

/** A percentage without a divisor stays empty; a missing coverage still reads "Belum tersedia". */
export function formatShare(metric) {
    return metric.available && metric.value === null ? '' : formatPercent(metric);
}

/** Width of a bar from its share (0–100); a share that is missing or cannot be computed draws no bar. */
export function barWidth(share) {
    if (!hasNumber(share)) return '0%';

    return `${Math.min(Math.max(Number(share.value), 0), 100)}%`;
}

/** `share_change_percentage_point` as text: -5 → "Turun 5 poin persentase"; null when a side is unknown → empty. */
export function shareChange(value) {
    if (value === null || value === undefined) return '';

    const change = Number(value);
    const magnitude = Math.abs(change);

    if (change === 0) return 'Tidak berubah';

    const amount = magnitude < 0.1 ? 'kurang dari 0,1' : points.format(magnitude);

    return `${change > 0 ? 'Naik' : 'Turun'} ${amount} poin persentase`;
}

/** Comparison side of one bar: its share, bar width and the change of the active share against it. */
export function comparisonShare(share, change) {
    return {
        share: formatShare(share),
        width: barWidth(share),
        change: shareChange(change),
    };
}
