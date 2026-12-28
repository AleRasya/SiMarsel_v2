import { errorMessage } from '../../http';
import { fetchProductTypes } from './api';
import { createRequestTracker } from './filter';
import { COMPARISON_TOGGLE_NOTICE } from './formatters';
import { comparisonCutoffNote } from './period';
import {
    PRODUCT_TYPE_METRICS,
    SUCCESS_PAYMENTS_METRIC,
    isProductTypeComparisonAvailable,
    isProductTypeMetric,
    productTypeBars,
    productTypeConversions,
} from './product-type-chart';

/** `data` of GET /api/performance/product-types for the filter query and the bar metric. */
async function fetchProductTypeData(query, options) {
    const { data } = await fetchProductTypes(query, options);

    return data;
}

/**
 * Perdana vs Perpanjangan (FIX-09-FE-02): bars of Transaksi Berhasil or Omzet, their detail, Konversi per type and
 * Tampilkan Pembanding. Reloads whenever the global filter dispatches `performance-filter` and when the metric
 * changes (the backend builds the values and shares of the requested metric); the comparison toggle and the open
 * detail are local state, so they never change the Status Transaksi chart.
 *
 * `resolve(query, { metric })` returns the `data` of the Perdana vs Perpanjangan response.
 */
export default function performanceProductType({ resolve = fetchProductTypeData } = {}) {
    const track = createRequestTracker();

    return {
        productTypeMetrics: PRODUCT_TYPE_METRICS,

        productTypeQuery: null,
        productType: null,
        productTypeLoading: true,
        productTypeError: '',
        productTypeMetric: SUCCESS_PAYMENTS_METRIC,
        productTypeComparisonShown: false,
        productTypeDetailKey: null,

        get productTypeState() {
            if (this.productTypeError) return 'error';

            return this.productTypeLoading && this.productType === null ? 'loading' : 'ready';
        },

        get productTypeBars() {
            return productTypeBars(this.productType);
        },

        /** Independent of the bar metric. */
        get productTypeConversions() {
            return productTypeConversions(this.productType);
        },

        get productTypeComparisonVisible() {
            return this.productTypeComparisonShown && isProductTypeComparisonAvailable(this.productType);
        },

        get productTypeComparisonMessage() {
            return this.productTypeComparisonShown && !this.productTypeComparisonVisible ? COMPARISON_TOGGLE_NOTICE : '';
        },

        /** "Dibandingkan sampai 15.00 WIB" for the changes of an equivalent-hour comparison, else "". */
        get productTypeComparisonNote() {
            return comparisonCutoffNote(this.productType?.filter?.period);
        },

        isProductTypeMetric(value) {
            return this.productTypeMetric === value;
        },

        setProductTypeMetric(value) {
            if (!isProductTypeMetric(value) || value === this.productTypeMetric) return;

            this.productTypeMetric = value;
            this.loadProductType();
        },

        toggleProductTypeComparison() {
            this.productTypeComparisonShown = !this.productTypeComparisonShown;
        },

        isProductTypeDetailOpen(id) {
            return this.productTypeDetailKey === id;
        },

        /** Focus and tap both open the detail of a bar. */
        openProductTypeDetail(id) {
            this.productTypeDetailKey = id;
        },

        closeProductTypeDetail() {
            this.productTypeDetailKey = null;
        },

        applyProductTypeFilter(query) {
            this.productTypeQuery = query;
            this.closeProductTypeDetail();
            this.loadProductType();
        },

        async loadProductType() {
            if (this.productTypeQuery === null) return;

            const isCurrent = track();
            this.productTypeLoading = true;
            this.productTypeError = '';

            try {
                const data = await resolve(this.productTypeQuery, { metric: this.productTypeMetric });
                if (!isCurrent()) return;

                this.productType = data;
            } catch (error) {
                if (!isCurrent()) return;

                // Drop the previous filter's bars so they are not read as this filter's result.
                this.productType = null;
                this.productTypeError = errorMessage(error, 'Perdana vs Perpanjangan belum bisa ditampilkan.');
            } finally {
                if (isCurrent()) this.productTypeLoading = false;
            }
        },
    };
}
