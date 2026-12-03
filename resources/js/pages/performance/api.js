import { http, httpBlob } from '../../http';

const BASE = '/api/performance';

/**
 * Every endpoint takes the filter query string built by toQueryString() in ./filter.
 */
function get(path, query, extra = {}) {
    const params = new URLSearchParams(query);
    Object.entries(extra).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') params.set(key, value);
    });

    const search = params.toString();

    return http(`${BASE}/${path}${search ? `?${search}` : ''}`);
}

export function fetchSummary(query) {
    return get('summary', query);
}

export function fetchTrend(query, { metric, period }) {
    return get('trend', query, { metric, period });
}

/**
 * Omzet and Transaksi trend (FIX-06). A null granularity lets the backend pick the default of the period.
 */
export function fetchSalesTrend(query, { granularity = null } = {}) {
    return get('trend/sales', query, { granularity });
}

/**
 * Downloader trend (FIX-08). A null granularity lets the backend pick the default of the period.
 */
export function fetchDownloaderTrend(query, { granularity = null } = {}) {
    return get('trend/downloaders', query, { granularity });
}

export function fetchPlatformTransactionMetrics(query) {
    return get('platform-contribution/transaction-metrics', query);
}

export function fetchPaymentMethods(query) {
    return get('payment-methods', query);
}

/**
 * Performa Produk (FIX-11, docs/api/product-performance.md). The table controls (`search`, `sort`, `page`) only
 * select and order rows; an empty one falls back to the backend default.
 */
export function fetchProductPerformance(query, { search = null, sort = null, page = null } = {}) {
    return get('products', query, { search, sort, page });
}

/**
 * Status Transaksi (FIX-09, docs/api/transaction-composition.md).
 */
export function fetchTransactionStatuses(query) {
    return get('transaction-statuses', query);
}

/**
 * Perdana vs Perpanjangan (FIX-09). The metric is `success_payments` (default) or `revenue`.
 */
export function fetchProductTypes(query, { metric = null } = {}) {
    return get('product-types', query, { metric });
}

/**
 * Jam Ramai Pembelian (FIX-12) reads `hourly`. A null day is Semua Hari.
 */
export function fetchPurchaseTimes(query, { dayOfWeek = null } = {}) {
    return get('purchase-times', query, { day_of_week: dayOfWeek });
}

/**
 * Ekspor Laporan Dashboard (FIX-14, docs/api/performance-export.md). Resolves { blob, fileName }.
 */
export function downloadDashboardReport(query) {
    return httpBlob(`${BASE}/export/dashboard?${query}`);
}
