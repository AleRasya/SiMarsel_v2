/**
 * Shared Dashboard fixtures for building components before the endpoints exist.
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
export {
    divisorProducts,
    divisorSearchedProducts,
    divisorSecondPageProducts,
    emptyProducts,
    failedGroupPurchaseProducts,
    firstPageProducts,
    groupPurchaseProducts,
    noMatchProducts,
    paidOnlyProducts,
    productSortedProducts,
    sameNameProducts,
    secondPageProducts,
    unavailableProducts,
    unsuccessfulDetailProducts,
    zeroDivisorProducts,
} from './product-performance';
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
export {
    claimRatioContribution,
    crossDayContribution,
    downloaderRatioContribution,
    hundredCreatedContribution,
    provisionalContribution,
    rankedContribution,
    singlePlatformContribution,
    splitContribution,
    statusDetailContribution,
    todayContribution,
} from './contribution';

export {
    claimSplitPaymentMethod,
    comparedPaymentMethod,
    emptyPaymentMethod,
    missingComparisonPaymentMethod,
    normalizedPaymentMethod,
    paidOutsideCreatedPaymentMethod,
    provisionalPaymentMethod,
    unsuccessfulDetailPaymentMethod,
} from './payment-method';
