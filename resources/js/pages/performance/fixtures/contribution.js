/**
 * Kontribusi Platform responses (FIX-07) in the shape of PlatformContributionService::transactionMetrics()
 * (FIX-07-BE-01 STEAM-299, FIX-07-BE-02 STEAM-300). That method has no HTTP endpoint yet, so these stand in for
 * the `data` of its response; `filter` and `period` are left out because the table does not read them.
 *
 * Per platform, in backend order (Kontribusi Transaksi highest first, then name):
 * - created date: total_transactions (claims included, a group package once), created_success_transactions,
 *   conversion_percentage, conversion_is_provisional, status_breakdown, unknown_status_count
 * - payment date: success_payments (non-claim Success from the buyer row), revenue (net_nominal),
 *   revenue_comparison, contribution_percentage (÷ success payments of every platform in the filter)
 * - Downloader: downloaders, downloaders_availability, success_per_downloader_percentage
 * Null means unknown coverage, never 0; a zero divisor gives a null ratio.
 */

/** Ratio::percentage(): rounded to 2 decimals, null when the divisor is 0 or unknown. */
const percentage = (numerator, denominator) => (
    numerator === null || denominator === null || denominator === 0 ? null : Math.round((numerator / denominator) * 10000) / 100
);

const sumOrNull = (values) => (values.length === 0 || values.includes(null) ? null : values.reduce((total, value) => total + value, 0));

function platformRow({ slug, name, statuses, payments, revenue, downloaders, comparisonRevenue = null }) {
    const { success = 0, pending = 0, unsuccessful = 0, claims = 0, unknown = 0 } = statuses;
    const attempts = success + pending + unsuccessful + unknown;

    return {
        slug,
        name,
        total_transactions: attempts + claims,
        created_success_transactions: success,
        conversion_percentage: percentage(success, attempts),
        conversion_is_provisional: unknown > 0,
        status_breakdown: [
            { key: 'success', label: 'Success', count: success },
            { key: 'pending', label: 'Pending', count: pending },
            { key: 'unsuccessful', label: 'Tidak Berhasil', count: unsuccessful },
            { key: 'claim_coupon', label: 'Klaim Kupon', count: claims },
            { key: 'unknown', label: 'Status belum tersedia', count: unknown },
        ],
        unknown_status_count: unknown,
        success_payments: payments,
        revenue,
        revenue_comparison: comparisonRevenue,
        contribution_percentage: null,
        downloaders,
        downloaders_availability: downloaders === null ? 'unavailable' : 'complete',
        success_per_downloader_percentage: percentage(payments, downloaders),
    };
}

/** Adds the contribution and the backend order and rank, as transactionMetrics() does. */
function contributionResponse(rows) {
    const totalPayments = sumOrNull(rows.map((row) => row.success_payments));
    const ranked = rows
        .map((row) => ({ ...row, contribution_percentage: percentage(row.success_payments, totalPayments) }))
        .sort((a, b) => ((b.contribution_percentage ?? -1) - (a.contribution_percentage ?? -1)) || a.name.localeCompare(b.name))
        .map((row, index) => ({ rank: index + 1, ...row }));
    const totalTransactions = sumOrNull(ranked.map((row) => row.total_transactions));

    return {
        is_empty: totalTransactions === 0,
        message: totalTransactions === 0 ? 'Tidak ada data transaksi untuk filter yang dipilih.' : null,
        totals: {
            total_transactions: totalTransactions,
            created_success_transactions: sumOrNull(ranked.map((row) => row.created_success_transactions)),
            success_payments: totalPayments,
            revenue: sumOrNull(ranked.map((row) => row.revenue)),
            revenue_comparison: sumOrNull(ranked.map((row) => row.revenue_comparison)),
            downloaders: sumOrNull(ranked.map((row) => row.downloaders)),
            platforms: ranked.length,
        },
        platforms: ranked,
    };
}

/**
 * Hari Ini, 11 Nov 2026 (the rows of transactions.js split per platform):
 * - Platform A: 11 created (4 Success, 2 Pending, 3 Tidak Berhasil, 1 status belum tersedia, 1 klaim), 5 payments
 * - Platform B: 5 created (5 Success; the group package counts once), 4 payments
 */
export const todayContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 4, pending: 2, unsuccessful: 3, unknown: 1, claims: 1 }, payments: 5, revenue: 715000, downloaders: 41, comparisonRevenue: 650000 }),
    platformRow({ slug: 'platform-b', name: 'Platform B', statuses: { success: 5 }, payments: 4, revenue: 747500, downloaders: 32, comparisonRevenue: 600000 }),
]);

/** Any other preset. */
export const crossDayContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 6, pending: 2, unsuccessful: 1, claims: 1 }, payments: 7, revenue: 1260000, downloaders: 120, comparisonRevenue: 1100000 }),
    platformRow({ slug: 'platform-b', name: 'Platform B', statuses: { success: 3, pending: 1, unsuccessful: 1 }, payments: 3, revenue: 540000, downloaders: 60, comparisonRevenue: 600000 }),
]);

/** Two platforms with different contributions; only Platform A has an Omzet comparison. */
export const rankedContribution = contributionResponse([
    platformRow({ slug: 'platform-b', name: 'Platform B', statuses: { success: 1 }, payments: 1, revenue: 100000, downloaders: 20 }),
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 3 }, payments: 3, revenue: 540000, downloaders: 30, comparisonRevenue: 300000 }),
]);

/**
 * Platform A: one group payment net 300.000 (one buyer row) and one claim.
 * Platform B: one payment net 100.000 and one Pending.
 */
export const splitContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 1, claims: 1 }, payments: 1, revenue: 300000, downloaders: 20 }),
    platformRow({ slug: 'platform-b', name: 'Platform B', statuses: { success: 1, pending: 1 }, payments: 1, revenue: 100000, downloaders: 10 }),
]);

/** One platform: Total 3 = 1 Success, 1 Pending, 1 claim; Konversi 1 of 2 purchases. */
export const statusDetailContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 1, pending: 1, claims: 1 }, payments: 1, revenue: 180000, downloaders: 12 }),
]);

/** 100 created: 60 Success, 20 Pending, 12 Tidak Berhasil, 3 status belum tersedia and 5 claims. */
export const hundredCreatedContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 60, pending: 20, unsuccessful: 12, unknown: 3, claims: 5 }, payments: 60, revenue: 10800000, downloaders: 300 }),
]);

/** Only Platform A is selected in the filter: its Kontribusi Transaksi is 100%. */
export const singlePlatformContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 6, pending: 2, unsuccessful: 1, claims: 1 }, payments: 7, revenue: 1260000, downloaders: 120, comparisonRevenue: 1100000 }),
]);

/** 6 Success, 3 Pending and 1 purchase without status: Konversi 60% Sementara. */
export const provisionalContribution = contributionResponse([
    platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 6, pending: 3, unknown: 1 }, payments: 6, revenue: 1080000, downloaders: 40 }),
]);

/** 65 Success payments against `downloaders` Downloader on the same platform and period (null = empty source). */
export function downloaderRatioContribution(downloaders) {
    return contributionResponse([
        platformRow({ slug: 'platform-a', name: 'Platform A', statuses: { success: 65 }, payments: 65, revenue: 11700000, downloaders }),
    ]);
}

/** One payment and one claim with 10 Downloader; `status: 'failed'` turns the payment into Failed. */
export function claimRatioContribution({ status = 'success', downloaders = 10 } = {}) {
    const failed = status === 'failed';

    return contributionResponse([
        platformRow({
            slug: 'platform-a',
            name: 'Platform A',
            statuses: failed ? { unsuccessful: 1, claims: 1 } : { success: 1, claims: 1 },
            payments: failed ? 0 : 1,
            revenue: failed ? 0 : 180000,
            downloaders,
        }),
    ]);
}
