/**
 * Perdana vs Perpanjangan chart (FIX-09-FE-02): turns GET /api/performance/product-types into horizontal bars of
 * the requested metric and the Konversi per type under the chart. Every number comes from the backend dataset;
 * nothing is recalculated here.
 *
 * - Transaksi Berhasil and Omzet are on the payment date; Omzet is the sum of net_nominal
 * - Konversi is on the created date: Success purchases ÷ every purchase attempt, independent of the metric
 * Claims and group member rows are left out of all three by the backend.
 */

import { barWidth, comparisonShare, fieldOf, formatShare, isSideAvailable } from './composition';
import { conversionNote, formatCount, formatRupiah } from './formatters';

export const SUCCESS_PAYMENTS_METRIC = 'success_payments';
export const REVENUE_METRIC = 'revenue';

const METRICS = Object.freeze({
    [SUCCESS_PAYMENTS_METRIC]: { label: 'Transaksi Berhasil', format: formatCount },
    [REVENUE_METRIC]: { label: 'Omzet', format: formatRupiah },
});

export const PRODUCT_TYPE_METRICS = Object.freeze(Object.entries(METRICS).map(([value, { label }]) => ({ value, label })));

/** Label of an empty product type group when the backend sends no name. */
export const EMPTY_TYPE_LABEL = 'Tidak diketahui';

export const isProductTypeMetric = (value) => Object.hasOwn(METRICS, value);

const hasNumber = (metric) => metric.available && metric.value !== null;

const typesOf = (response) => response?.product_types ?? [];

/** Other types share the key `other`, so the position keeps every row apart. */
const idOf = (type, index) => `${type.key}-${index}`;

const nameOf = (type) => type.name || EMPTY_TYPE_LABEL;

/** Bars of the metric the response was built for, in its own unit (count or Rupiah), in the backend order. */
export function productTypeBars(response) {
    const metric = METRICS[isProductTypeMetric(response?.metric) ? response.metric : SUCCESS_PAYMENTS_METRIC];
    const available = isSideAvailable(response?.active);
    const comparisonAvailable = isSideAvailable(response?.comparison);

    return typesOf(response).map((type, index) => {
        const share = fieldOf(type.active, 'share_percentage', available);

        return {
            id: idOf(type, index),
            name: nameOf(type),
            metric: metric.label,
            value: metric.format(fieldOf(type.active, 'value', available)),
            share: formatShare(share),
            width: barWidth(share),
            comparison: comparisonShare(fieldOf(type.comparison, 'share_percentage', comparisonAvailable), type.share_change_percentage_point),
        };
    });
}

/** Konversi per type under the chart. It does not take the bar metric, so switching the metric never changes it. */
export function productTypeConversions(response) {
    const available = isSideAvailable(response?.active);

    return typesOf(response).map((type, index) => {
        const conversion = type.active?.conversion;
        const success = fieldOf(conversion, 'success_purchases', available);
        const attempts = fieldOf(conversion, 'purchase_attempts', available);

        return {
            id: idOf(type, index),
            name: nameOf(type),
            value: formatShare(fieldOf(conversion, 'value', available)),
            // "1 dari 2 percobaan pembelian": numerator and divisor of Konversi, claims excluded.
            detail: hasNumber(success) && hasNumber(attempts) ? `${formatCount(success)} dari ${formatCount(attempts)} percobaan pembelian` : '',
            note: available ? conversionNote(conversion) : '',
        };
    });
}

export const isProductTypeComparisonAvailable = (response) => isSideAvailable(response?.comparison);
