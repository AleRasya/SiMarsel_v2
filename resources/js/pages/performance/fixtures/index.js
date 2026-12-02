/**
 * Shared Dashboard fixtures (FIX-02-FE-01, FIX-05-FE-01, FIX-06-FE-01, FIX-08-FE-01, FIX-09-FE-01, FIX-09-FE-02, FIX-12-FE-01, FIX-13-FE-01) for building components before the endpoints exist.
 * Swap them for the API response once the backend is integrated.
 */

export { completeCoverage, emptyDayCoverage, incompleteCoverage, platforms } from './coverage';
export { transactions } from './transactions';
export { emptyCompleteSummary, incompleteSummary, missingComparisonSummary, todaySummary } from './summary';
export { hourlyTooLongError, todayDailyTrend, todayHourlyTrend } from './trend';
export {
    last7DaysDownloaders,
    todayDailyDownloaders,
    todayHourlyDownloaders,
    todayMissingCutoffComparisonDownloaders,
    yesterdayDailyBeforeRevisionDownloaders,
    yesterdayDailyDownloaders,
    yesterdayHourlyDownloaders,
} from './downloader';
export {
    claimSalesSummary,
    crossDaySalesSummary,
    emptyCompleteSalesSummary,
    incompleteSalesSummary,
    missingComparisonSalesSummary,
    missingRevenueComparisonSalesSummary,
    onlyClaimSalesSummary,
    provisionalSalesSummary,
    resolvedSalesSummary,
    revenueSalesSummary,
    todaySalesSummary,
    zeroComparisonSalesSummary,
} from './sales-summary';
export { noMatchingDayPeakHours, todayPeakHours, weekPeakHours } from './peak-hours';
export { transactionDetails, transactionListResponse, transactionOptions, transactionRows } from './transaction-list';
export {
    claimOnOtherStatus,
    claimSplitStatus,
    emptyCompleteStatus,
    hundredStatus,
    missingComparisonStatus,
    unavailableStatus,
} from './transaction-status';
export {
    missingComparisonProductType,
    mixedProductType,
    singlePurchaseProductType,
    twoTypeProductType,
} from './product-type';
