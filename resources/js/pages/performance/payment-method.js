import { errorMessage } from '../../http';
import { createRequestTracker } from './filter';
import { comparisonCutoffNote } from './period';
import { resolvePaymentMethod } from './payment-method-source';
import { EMPTY_MESSAGE, PAYMENT_METHOD_COLUMNS, paymentMethodRows } from './payment-method-table';

/**
 * Metode Pembayaran (FIX-10-FE-01): seven columns, the comparison under each metric value and the status detail of
 * each method. Reloads whenever the global filter dispatches `performance-filter`; the open details are local state,
 * so opening or closing them never reloads the data.
 *
 * `resolve(query)` returns `method_comparison` of GET /api/performance/payment-methods (./payment-method-source).
 */
export default function performancePaymentMethod({ resolve = resolvePaymentMethod } = {}) {
    const track = createRequestTracker();

    return {
        paymentColumns: PAYMENT_METHOD_COLUMNS,

        paymentQuery: null,
        payment: null,
        paymentLoading: true,
        paymentError: '',
        paymentOpenDetails: [],

        get paymentRows() {
            return paymentMethodRows(
                this.payment?.rows,
                this.payment?.comparison?.message,
                this.payment?.change_basis?.is_trimmed === true,
            );
        },

        /** The backend message: no transaction for the filter, or the active period data is not available yet. */
        get paymentEmptyMessage() {
            return this.payment?.message || EMPTY_MESSAGE;
        },

        get paymentState() {
            if (this.paymentError) return 'error';
            if (this.paymentLoading && this.payment === null) return 'loading';

            return this.paymentRows.length === 0 ? 'empty' : 'ready';
        },

        /** "Dibandingkan sampai 15.00 WIB" for the changes of an equivalent-hour comparison, else "". */
        get paymentComparisonNote() {
            return comparisonCutoffNote(this.payment?.filter?.period);
        },

        isPaymentDetailOpen(key) {
            return this.paymentOpenDetails.includes(key);
        },

        togglePaymentDetail(key) {
            this.paymentOpenDetails = this.isPaymentDetailOpen(key)
                ? this.paymentOpenDetails.filter((open) => open !== key)
                : [...this.paymentOpenDetails, key];
        },

        applyPaymentFilter(query) {
            this.paymentQuery = query;
            this.paymentOpenDetails = [];
            this.loadPayment();
        },

        async loadPayment() {
            if (this.paymentQuery === null) return;

            const isCurrent = track();
            this.paymentLoading = true;
            this.paymentError = '';

            try {
                const data = await resolve(this.paymentQuery);
                if (!isCurrent()) return;

                this.payment = data;
            } catch (error) {
                if (!isCurrent()) return;

                // Drop the previous filter's rows so they are not read as this filter's result.
                this.payment = null;
                this.paymentError = errorMessage(error, 'Metode pembayaran belum bisa ditampilkan.');
            } finally {
                if (isCurrent()) this.paymentLoading = false;
            }
        },
    };
}
