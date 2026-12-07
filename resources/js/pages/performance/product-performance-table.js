/**
 * Performa Produk table (FIX-11-FE-01): turns GET /api/performance/products (FIX-11-BE-01,
 * docs/api/product-performance.md) into eight columns, the platform under each product, the product details, the
 * sort choices and the page indicator. Every number, the contributions included, comes from the backend dataset;
 * nothing is recalculated, searched, sorted or paged in the browser.
 */

import { formatCount, formatPercent, formatRupiah } from './formatters';

export const EMPTY_MESSAGE = 'Tidak ada data produk untuk filter yang dipilih.';

/** Backend default sort: Omzet. */
export const DEFAULT_SORT = 'revenue';

const METRICS = Object.freeze([
    { key: 'total_transactions', label: 'Total Transaksi', format: formatCount },
    { key: 'success_purchases', label: 'Transaksi Berhasil', format: formatCount },
    { key: 'pending_purchases', label: 'Pending', format: formatCount },
    { key: 'unsuccessful_purchases', label: 'Tidak Berhasil', format: formatCount },
    { key: 'revenue', label: 'Omzet', format: formatRupiah },
    { key: 'transaction_contribution', label: 'Kontribusi Transaksi (%)', format: formatPercent },
    { key: 'revenue_contribution', label: 'Kontribusi Omzet (%)', format: formatPercent },
]);

const UNSUCCESSFUL_STATUSES = Object.freeze([
    { key: 'expired', label: 'Expired' },
    { key: 'canceled', label: 'Canceled' },
    { key: 'failed', label: 'Failed' },
]);

/** Eight columns in their fixed order: Produk (with its platform), then the seven metrics. */
export const PRODUCT_PERFORMANCE_COLUMNS = Object.freeze([
    { key: 'product', label: 'Produk' },
    ...METRICS.map(({ key, label }) => ({ key, label })),
]);

/** Sort choices above the table, one per column, sent as `sort`; the backend applies its default direction. */
export const PRODUCT_SORTS = Object.freeze(PRODUCT_PERFORMANCE_COLUMNS.map(({ key, label }) => ({ value: key, label })));

/** A row value as the `{ value, available }` metric the formatters take. */
const metricOf = (side, key) => ({ value: side?.[key] ?? null, available: Boolean(side) && side[key] !== undefined });

const item = (key, label, side) => ({ key, label, value: formatCount(metricOf(side, key)) });

/** Rincian Total: the claim count of `total_breakdown`. */
function totalDetail(row) {
    return {
        key: 'total',
        title: 'Rincian Total',
        items: [item('claim_checkouts', 'Klaim', row.total_breakdown)],
    };
}

/** Rincian Tidak Berhasil: `unsuccessful_breakdown`, which always adds up to Tidak Berhasil. */
function unsuccessfulDetail(row) {
    return {
        key: 'unsuccessful',
        title: 'Rincian Tidak Berhasil',
        items: UNSUCCESSFUL_STATUSES.map(({ key, label }) => item(key, label, row.unsuccessful_breakdown)),
    };
}

/**
 * Rows of one page in backend order. The backend `key` (`<platform slug>:<product>`) keeps a product of the same
 * name on another platform apart; `detailId` is a safe element id for the detail control of each row.
 */
export function productPerformanceRows(rows) {
    return (rows ?? []).map((row, index) => ({
        key: row.key,
        detailId: `product-performance-detail-${index}`,
        name: row.product,
        platform: row.platform?.name ?? '',
        cells: METRICS.map((metric) => ({ key: metric.key, value: metric.format(metricOf(row, metric.key)) })),
        details: [totalDetail(row), unsuccessfulDetail(row)],
    }));
}

/** "Halaman 2 dari 2" and the previous/next state from `pagination`. */
export function paginationOf(pagination) {
    const current = pagination?.current_page ?? 1;
    const last = pagination?.last_page ?? 1;

    return {
        visible: (pagination?.total ?? 0) > 0,
        current,
        last,
        page: `Halaman ${formatCount(current)} dari ${formatCount(last)}`,
        hasPrevious: current > 1,
        hasNext: current < last,
    };
}

/** Message in the table when the search matches no product of the main filter. */
export const noMatchMessage = (search) => `Tidak ada produk yang cocok dengan "${search}".`;
