/**
 * Kontribusi Platform table (FIX-07-FE-01): turns the rows of transactionMetrics() (FIX-07-BE-01/02) into the
 * columns and rows of each mode. Every number and the row order come from the backend; nothing is recalculated
 * in the browser.
 *
 * - Transaksi Berhasil, Omzet and Kontribusi Transaksi follow the payment date and are the same cells in both modes
 * - Total Transaksi, Konversi Transaksi and the status details follow the created date
 * - Downloader and Rasio Berhasil / Downloader use the same platform and period
 */

import {
    COMPARISON_UNAVAILABLE,
    NOT_COMPUTABLE,
    UNAVAILABLE,
    conversionNote,
    formatCount,
    formatPercent,
    formatRupiah,
} from './formatters';

export const TRANSACTION_MODE = 'transactions';
export const DOWNLOADER_MODE = 'downloader';

export const CONTRIBUTION_MODES = Object.freeze([
    { value: TRANSACTION_MODE, label: 'Transaksi' },
    { value: DOWNLOADER_MODE, label: 'Downloader' },
]);

const PAID_BASIS = 'Tanggal bayar';
const CREATED_BASIS = 'Tanggal dibuat';

export const RATIO_NOTE = 'Rasio Berhasil / Downloader adalah perbandingan volume transaksi berhasil terhadap Downloader pada platform dan periode yang sama.';

const COLUMNS = Object.freeze({
    platform: { label: 'Platform', basis: '' },
    total_checkouts: { label: 'Total Transaksi', basis: '' },
    downloader: { label: 'Downloader', basis: '' },
    success_payments: { label: 'Transaksi Berhasil', basis: PAID_BASIS },
    conversion: { label: 'Konversi Transaksi', basis: CREATED_BASIS },
    success_ratio: { label: 'Rasio Berhasil / Downloader', basis: '' },
    revenue: { label: 'Omzet', basis: PAID_BASIS },
    contribution: { label: 'Kontribusi Transaksi', basis: PAID_BASIS },
});

/** Downloader mode swaps only the second and fourth column; the three shared sales columns keep their place. */
const MODE_COLUMNS = Object.freeze({
    [TRANSACTION_MODE]: ['platform', 'total_checkouts', 'success_payments', 'conversion', 'revenue', 'contribution'],
    [DOWNLOADER_MODE]: ['platform', 'downloader', 'success_payments', 'success_ratio', 'revenue', 'contribution'],
});

/** Backend key of the status breakdown entry that is listed only when there is at least one. */
const UNKNOWN_STATUS = 'unknown';

export const isContributionMode = (value) => Object.hasOwn(MODE_COLUMNS, value);

const known = (value) => value !== null && value !== undefined;

/** A ratio whose source is known but whose value is null has a zero divisor ("Belum dapat dihitung"). */
const ratio = (value, sourceKnown) => ({ value: value ?? null, available: sourceKnown });

/** The six columns of a mode, Platform first. */
export function contributionColumns(mode) {
    return (MODE_COLUMNS[mode] ?? MODE_COLUMNS[TRANSACTION_MODE]).map((key) => ({ key, ...COLUMNS[key] }));
}

function revenueComparison(platform) {
    return known(platform.revenue_comparison) ? `Pembanding: ${formatRupiah(platform.revenue_comparison)}` : COMPARISON_UNAVAILABLE;
}

/** The ratio is shown only when Downloader of the same scope is available and above 0. */
function ratioValue(platform) {
    if (!known(platform.downloaders) || Number(platform.downloaders) <= 0) return NOT_COMPUTABLE;

    return formatPercent(ratio(platform.success_per_downloader_percentage, known(platform.success_payments)));
}

function cellsOf(platform) {
    const createdKnown = known(platform.total_transactions);
    const paidKnown = known(platform.success_payments);

    return {
        total_checkouts: { value: formatCount(platform.total_transactions), note: '' },
        // Downloader keeps its source state: empty → "Belum tersedia", a real 0 → "0".
        downloader: { value: known(platform.downloaders) ? formatCount(platform.downloaders) : UNAVAILABLE, note: '' },
        success_payments: { value: formatCount(platform.success_payments), note: '' },
        conversion: {
            value: formatPercent(ratio(platform.conversion_percentage, createdKnown)),
            note: createdKnown
                ? conversionNote({ is_provisional: platform.conversion_is_provisional, unknown_status_count: platform.unknown_status_count })
                : '',
        },
        success_ratio: { value: ratioValue(platform), note: '' },
        revenue: { value: formatRupiah(platform.revenue), note: revenueComparison(platform) },
        contribution: { value: formatPercent(ratio(platform.contribution_percentage, paidKnown)), note: '' },
    };
}

/** Status details of the created-date group; "Status belum tersedia" appears only when there is at least one. */
function statusDetails(breakdown = []) {
    return breakdown
        .filter(({ key, count }) => key !== UNKNOWN_STATUS || Number(count) > 0)
        .map(({ key, label, count }) => ({ key, label, value: formatCount(count) }));
}

/** Rows of a mode in the backend order: the Platform name, one cell per remaining column, and the status details. */
export function contributionRows(platforms, mode) {
    const keys = contributionColumns(mode).slice(1).map(({ key }) => key);

    return platforms.map((platform) => {
        const cells = cellsOf(platform);

        return {
            key: platform.slug,
            name: platform.name,
            cells: keys.map((key) => ({ key, ...cells[key] })),
            statuses: statusDetails(platform.status_breakdown),
        };
    });
}
