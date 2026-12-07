/**
 * Performa Produk responses (`data`) in the backend contract: GET /api/performance/products (FIX-11-BE-01, STEAM-310,
 * docs/api/product-performance.md). Generated from the real endpoint with a fixed clock of 11 Nov 2026, 14.30 WIB
 * (last_7_days = 4 - 10 Nov), complete coverage for App A and App B, and the transactions named above each fixture.
 * Every value is computed by the backend from the shared transaction aggregation (FIX-02-BE-02); the table only
 * renders it. `search`, `sort`, `direction`, `page` and `per_page` select rows; `totals`, `contribution` and
 * the contribution of each row always keep the main filter.
 */

const COLUMNS = [{ key: 'product', label: 'Produk', unit: null, date_basis: null }, { key: 'total_transactions', label: 'Total Transaksi', unit: 'count', date_basis: 'created' }, { key: 'success_purchases', label: 'Transaksi Berhasil', unit: 'count', date_basis: 'created' }, { key: 'pending_purchases', label: 'Pending', unit: 'count', date_basis: 'created' }, { key: 'unsuccessful_purchases', label: 'Tidak Berhasil', unit: 'count', date_basis: 'created' }, { key: 'revenue', label: 'Omzet', unit: 'currency', date_basis: 'paid' }, { key: 'transaction_contribution', label: 'Kontribusi Transaksi (%)', unit: 'percentage', date_basis: 'created' }, { key: 'revenue_contribution', label: 'Kontribusi Omzet (%)', unit: 'percentage', date_basis: 'paid' }];

const LAST_7_DAYS_APP_A = { timezone: 'Asia/Jakarta', preset: 'last_7_days', comparison_mode: 'auto', platforms: ['app-a'], dataset: 'transactions', active: { date_from: '2026-11-04', date_to: '2026-11-10', start_at: '2026-11-04T00:00:00+07:00', end_at: '2026-11-11T00:00:00+07:00', days: 7, availability: 'complete', cutoff_at: '2026-11-11T00:00:00+07:00', state_basis: 'latest' }, comparison: { date_from: '2026-10-28', date_to: '2026-11-03', start_at: '2026-10-28T00:00:00+07:00', end_at: '2026-11-04T00:00:00+07:00', days: 7, availability: 'unavailable', cutoff_at: null, state_basis: 'latest' }, change_basis: null, durations_differ: false };

const LAST_7_DAYS_APP_A_APP_B = { timezone: 'Asia/Jakarta', preset: 'last_7_days', comparison_mode: 'auto', platforms: ['app-a', 'app-b'], dataset: 'transactions', active: { date_from: '2026-11-04', date_to: '2026-11-10', start_at: '2026-11-04T00:00:00+07:00', end_at: '2026-11-11T00:00:00+07:00', days: 7, availability: 'complete', cutoff_at: '2026-11-11T00:00:00+07:00', state_basis: 'latest' }, comparison: { date_from: '2026-10-28', date_to: '2026-11-03', start_at: '2026-10-28T00:00:00+07:00', end_at: '2026-11-04T00:00:00+07:00', days: 7, availability: 'unavailable', cutoff_at: null, state_basis: 'latest' }, change_basis: null, durations_differ: false };

const LAST_30_DAYS_APP_A = { timezone: 'Asia/Jakarta', preset: 'last_30_days', comparison_mode: 'auto', platforms: ['app-a'], dataset: 'transactions', active: { date_from: '2026-10-12', date_to: '2026-11-10', start_at: '2026-10-12T00:00:00+07:00', end_at: '2026-11-11T00:00:00+07:00', days: 30, availability: 'unavailable', cutoff_at: null, state_basis: null }, comparison: { date_from: '2026-09-12', date_to: '2026-10-11', start_at: '2026-09-12T00:00:00+07:00', end_at: '2026-10-12T00:00:00+07:00', days: 30, availability: 'unavailable', cutoff_at: null, state_basis: null }, change_basis: null, durations_differ: false };

/** Parent AC-06: Produk A has one Success group purchase (net 300.000, plus one group member row), one Pending and one claim; Produk B has one Success purchase (net 100.000). A: Total 3, Berhasil 1, Pending 1, Klaim 1, Omzet 300.000, Kontribusi Transaksi 50%, Kontribusi Omzet 75%; B: 50% and 25%. Request: `preset=last_7_days&platforms[0]=app-a`. */
export const groupPurchaseProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 4, success_purchases: 2, revenue: 400000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 3, success_purchases: 1, pending_purchases: 1, unsuccessful_purchases: 0, revenue: 300000, transaction_contribution: 50, revenue_contribution: 75, total_breakdown: { purchase_attempts: 2, claim_checkouts: 1 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:produk b', product: 'Produk B', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 100000, transaction_contribution: 50, revenue_contribution: 25, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 2, last_page: 1, from: 1, to: 2 },
};

/** Parent AC-06 continued: the group purchase of Produk A turns Failed, so both contributions are recalculated (A 0%, B 100%). Request: `preset=last_7_days&platforms[0]=app-a`. */
export const failedGroupPurchaseProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 4, success_purchases: 1, revenue: 100000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk b', product: 'Produk B', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 100000, transaction_contribution: 100, revenue_contribution: 100, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 3, success_purchases: 0, pending_purchases: 1, unsuccessful_purchases: 1, revenue: 0, transaction_contribution: 0, revenue_contribution: 0, total_breakdown: { purchase_attempts: 2, claim_checkouts: 1 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 1 }, unknown_status_count: 0, success_payments: 0 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 2, last_page: 1, from: 1, to: 2 },
};

/** Parent AC-03: Produk A with 10 Expired, 6 Canceled, 4 Failed (Tidak Berhasil 20) and one Success purchase. Request: `preset=last_7_days&platforms[0]=app-a`. */
export const unsuccessfulDetailProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 1, total_transactions: 21, success_purchases: 1, revenue: 150000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 21, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 20, revenue: 150000, transaction_contribution: 100, revenue_contribution: 100, total_breakdown: { purchase_attempts: 21, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 10, canceled: 6, failed: 4 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 },
};

/** Paket SKD on App A (Success + " paket  skd " Pending) and on App B (Success): same name, two rows. Request: `preset=last_7_days&platforms[0]=app-a&platforms[1]=app-b`. */
export const sameNameProducts = {
    period: LAST_7_DAYS_APP_A_APP_B,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 3, success_purchases: 2, revenue: 150000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:paket skd', product: 'Paket SKD', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 2, success_purchases: 1, pending_purchases: 1, unsuccessful_purchases: 0, revenue: 100000, transaction_contribution: 50, revenue_contribution: 66.67, total_breakdown: { purchase_attempts: 2, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket skd', product: 'Paket SKD', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 50000, transaction_contribution: 50, revenue_contribution: 33.33, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 2, last_page: 1, from: 1, to: 2 },
};

/** Parent AC-04: Produk A has 80 of 100 Success purchases and Rp8 juta of Rp20 juta Omzet (80% and 40%). Request: `preset=last_7_days&platforms[0]=app-a`. */
export const divisorProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 100, success_purchases: 100, revenue: 20000000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk b', product: 'Produk B', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 20, success_purchases: 20, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 12000000, transaction_contribution: 20, revenue_contribution: 60, total_breakdown: { purchase_attempts: 20, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 20 },
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 80, success_purchases: 80, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 8000000, transaction_contribution: 80, revenue_contribution: 40, total_breakdown: { purchase_attempts: 80, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 80 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 2, last_page: 1, from: 1, to: 2 },
};

/** Parent AC-04: the same filter searched for "produk a"; the contributions keep the main filter divisor. Request: `preset=last_7_days&platforms[0]=app-a&search=produk+a`. */
export const divisorSearchedProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 100, success_purchases: 100, revenue: 20000000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: 'produk a', sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 80, success_purchases: 80, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 8000000, transaction_contribution: 80, revenue_contribution: 40, total_breakdown: { purchase_attempts: 80, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 80 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 },
};

/** Parent AC-04: the same filter, one row per page, page 2 by Omzet; the contributions keep the main filter divisor. Request: `preset=last_7_days&platforms[0]=app-a&sort=revenue&direction=desc&per_page=1&page=2`. */
export const divisorSecondPageProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 2, total_transactions: 100, success_purchases: 100, revenue: 20000000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 80, success_purchases: 80, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 8000000, transaction_contribution: 80, revenue_contribution: 40, total_breakdown: { purchase_attempts: 80, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 80 },
    ],
    pagination: { current_page: 2, per_page: 1, total: 2, last_page: 2, from: 2, to: 2 },
};

/** Twelve products (Paket 01 - 12, Omzet 10.000 - 120.000) on App A and App B: page 1 of 2 by Omzet. Request: `preset=last_7_days&platforms[0]=app-a&platforms[1]=app-b`. */
export const firstPageProducts = {
    period: LAST_7_DAYS_APP_A_APP_B,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 12, total_transactions: 12, success_purchases: 12, revenue: 780000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-b:name:paket 12', product: 'Paket 12', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 120000, transaction_contribution: 8.33, revenue_contribution: 15.38, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 11', product: 'Paket 11', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 110000, transaction_contribution: 8.33, revenue_contribution: 14.1, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 10', product: 'Paket 10', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 100000, transaction_contribution: 8.33, revenue_contribution: 12.82, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 09', product: 'Paket 09', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 90000, transaction_contribution: 8.33, revenue_contribution: 11.54, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 08', product: 'Paket 08', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 80000, transaction_contribution: 8.33, revenue_contribution: 10.26, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 07', product: 'Paket 07', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 70000, transaction_contribution: 8.33, revenue_contribution: 8.97, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 06', product: 'Paket 06', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 60000, transaction_contribution: 8.33, revenue_contribution: 7.69, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 05', product: 'Paket 05', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 50000, transaction_contribution: 8.33, revenue_contribution: 6.41, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 04', product: 'Paket 04', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 40000, transaction_contribution: 8.33, revenue_contribution: 5.13, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 03', product: 'Paket 03', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 30000, transaction_contribution: 8.33, revenue_contribution: 3.85, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 12, last_page: 2, from: 1, to: 10 },
};

/** The twelve products: page 2 of 2 by Omzet. Request: `preset=last_7_days&platforms[0]=app-a&platforms[1]=app-b&page=2`. */
export const secondPageProducts = {
    period: LAST_7_DAYS_APP_A_APP_B,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 12, total_transactions: 12, success_purchases: 12, revenue: 780000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-b:name:paket 02', product: 'Paket 02', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 20000, transaction_contribution: 8.33, revenue_contribution: 2.56, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 01', product: 'Paket 01', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 10000, transaction_contribution: 8.33, revenue_contribution: 1.28, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 2, per_page: 10, total: 12, last_page: 2, from: 11, to: 12 },
};

/** The twelve products sorted by Produk A - Z. Request: `preset=last_7_days&platforms[0]=app-a&platforms[1]=app-b&sort=product&direction=asc`. */
export const productSortedProducts = {
    period: LAST_7_DAYS_APP_A_APP_B,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 12, total_transactions: 12, success_purchases: 12, revenue: 780000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: null, sort: 'product', direction: 'asc' },
    rows: [
        { key: 'app-a:name:paket 01', product: 'Paket 01', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 10000, transaction_contribution: 8.33, revenue_contribution: 1.28, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 02', product: 'Paket 02', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 20000, transaction_contribution: 8.33, revenue_contribution: 2.56, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 03', product: 'Paket 03', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 30000, transaction_contribution: 8.33, revenue_contribution: 3.85, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 04', product: 'Paket 04', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 40000, transaction_contribution: 8.33, revenue_contribution: 5.13, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 05', product: 'Paket 05', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 50000, transaction_contribution: 8.33, revenue_contribution: 6.41, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 06', product: 'Paket 06', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 60000, transaction_contribution: 8.33, revenue_contribution: 7.69, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 07', product: 'Paket 07', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 70000, transaction_contribution: 8.33, revenue_contribution: 8.97, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 08', product: 'Paket 08', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 80000, transaction_contribution: 8.33, revenue_contribution: 10.26, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-a:name:paket 09', product: 'Paket 09', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 90000, transaction_contribution: 8.33, revenue_contribution: 11.54, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
        { key: 'app-b:name:paket 10', product: 'Paket 10', is_unnamed: false, platform: { id: 2, slug: 'app-b', name: 'App B' }, total_transactions: 1, success_purchases: 1, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 100000, transaction_contribution: 8.33, revenue_contribution: 12.82, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 12, last_page: 2, from: 1, to: 10 },
};

/** The twelve products searched for "tidak ada": no row, the search stays in `query.search`. Request: `preset=last_7_days&platforms[0]=app-a&platforms[1]=app-b&search=tidak+ada`. */
export const noMatchProducts = {
    period: LAST_7_DAYS_APP_A_APP_B,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 12, total_transactions: 12, success_purchases: 12, revenue: 780000 },
    contribution: { transaction: 'available', revenue: 'available' },
    query: { search: 'tidak ada', sort: 'revenue', direction: 'desc' },
    rows: [],
    pagination: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: null, to: null },
};

/** Active period without a transaction: `is_empty` with the backend message. Request: `preset=last_7_days&platforms[0]=app-a`. */
export const emptyProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: true,
    message: 'Tidak ada data produk untuk filter yang dipilih.',
    columns: COLUMNS,
    totals: { products: 0, total_transactions: 0, success_purchases: 0, revenue: 0 },
    contribution: { transaction: 'zero_divisor', revenue: 'zero_divisor' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [],
    pagination: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: null, to: null },
};

/** Active period data not available yet (last_30_days without coverage): no row and the backend message. Request: `preset=last_30_days&platforms[0]=app-a`. */
export const unavailableProducts = {
    period: LAST_30_DAYS_APP_A,
    active: { availability: 'unavailable', as_of: null },
    is_empty: false,
    message: 'Data periode aktif belum tersedia.',
    columns: COLUMNS,
    totals: { products: null, total_transactions: null, success_purchases: null, revenue: null },
    contribution: { transaction: 'unavailable', revenue: 'unavailable' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [],
    pagination: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: null, to: null },
};

/** Only a Pending purchase: no Success purchase or Omzet in the main filter, so both contributions are null (`zero_divisor`). Request: `preset=last_7_days&platforms[0]=app-a`. */
export const zeroDivisorProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 1, total_transactions: 1, success_purchases: 0, revenue: 0 },
    contribution: { transaction: 'zero_divisor', revenue: 'zero_divisor' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 1, success_purchases: 0, pending_purchases: 1, unsuccessful_purchases: 0, revenue: 0, transaction_contribution: null, revenue_contribution: null, total_breakdown: { purchase_attempts: 1, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 0 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 },
};

/** Created before the active period and paid inside it: Total 0, Omzet 90.000, Kontribusi Transaksi null, Kontribusi Omzet 100%. Request: `preset=last_7_days&platforms[0]=app-a`. */
export const paidOnlyProducts = {
    period: LAST_7_DAYS_APP_A,
    active: { availability: 'complete', as_of: '2026-11-11T00:00:00+07:00' },
    is_empty: false,
    message: null,
    columns: COLUMNS,
    totals: { products: 1, total_transactions: 0, success_purchases: 0, revenue: 90000 },
    contribution: { transaction: 'zero_divisor', revenue: 'available' },
    query: { search: null, sort: 'revenue', direction: 'desc' },
    rows: [
        { key: 'app-a:name:produk a', product: 'Produk A', is_unnamed: false, platform: { id: 1, slug: 'app-a', name: 'App A' }, total_transactions: 0, success_purchases: 0, pending_purchases: 0, unsuccessful_purchases: 0, revenue: 90000, transaction_contribution: null, revenue_contribution: 100, total_breakdown: { purchase_attempts: 0, claim_checkouts: 0 }, unsuccessful_breakdown: { expired: 0, canceled: 0, failed: 0 }, unknown_status_count: 0, success_payments: 1 },
    ],
    pagination: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 },
};
