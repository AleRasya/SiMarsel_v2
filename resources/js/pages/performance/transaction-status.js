import { errorMessage } from '../../http';
import { fetchTransactionStatuses } from './api';
import { createRequestTracker } from './filter';
import { COMPARISON_TOGGLE_NOTICE } from './formatters';
import { comparisonCutoffNote } from './period';
import {
    isStatusComparisonAvailable,
    nominalLabel,
    transactionStatusBars,
    unknownStatusNote,
    unsuccessfulSubtotal,
} from './transaction-status-chart';

/** `data` of GET /api/performance/transaction-statuses for the filter query. */
async function fetchTransactionStatusData(query) {
    const { data } = await fetchTransactionStatuses(query);

    return data;
}

/**
 * Status Transaksi (FIX-09-FE-01): five horizontal bars, their detail, the Tidak Berhasil subtotal and Tampilkan
 * Pembanding. Reloads whenever the global filter dispatches `performance-filter`; the comparison toggle and the open
 * detail are local state, so they never change the Perdana vs Perpanjangan chart nor reload the data.
 *
 * `resolve(query)` returns the `data` of the Status Transaksi response.
 */
export default function performanceTransactionStatus({ resolve = fetchTransactionStatusData } = {}) {
    const track = createRequestTracker();

    return {
        statusQuery: null,
        transactionStatus: null,
        statusLoading: true,
        statusError: '',
        statusComparisonShown: false,
        statusDetailKey: null,

        get statusState() {
            if (this.statusError) return 'error';

            return this.statusLoading && this.transactionStatus === null ? 'loading' : 'ready';
        },

        get statusNominalLabel() {
            return nominalLabel(this.transactionStatus);
        },

        /** "Dibandingkan sampai 15.00 WIB" for the changes of an equivalent-hour comparison, else "". */
        get statusComparisonNote() {
            return comparisonCutoffNote(this.transactionStatus?.filter?.period);
        },

        get statusBars() {
            return transactionStatusBars(this.transactionStatus);
        },

        get statusSubtotal() {
            return unsuccessfulSubtotal(this.transactionStatus);
        },

        get statusUnknownNote() {
            return unknownStatusNote(this.transactionStatus);
        },

        /** The comparison series shows only while the toggle is on and the global comparison range has data. */
        get statusComparisonVisible() {
            return this.statusComparisonShown && isStatusComparisonAvailable(this.transactionStatus);
        },

        get statusComparisonMessage() {
            return this.statusComparisonShown && !this.statusComparisonVisible ? COMPARISON_TOGGLE_NOTICE : '';
        },

        toggleStatusComparison() {
            this.statusComparisonShown = !this.statusComparisonShown;
        },

        isStatusDetailOpen(key) {
            return this.statusDetailKey === key;
        },

        /** Focus and tap both open the detail of a bar. */
        openStatusDetail(key) {
            this.statusDetailKey = key;
        },

        closeStatusDetail() {
            this.statusDetailKey = null;
        },

        applyStatusFilter(query) {
            this.statusQuery = query;
            this.closeStatusDetail();
            this.loadStatus();
        },

        async loadStatus() {
            if (this.statusQuery === null) return;

            const isCurrent = track();
            this.statusLoading = true;
            this.statusError = '';

            try {
                const data = await resolve(this.statusQuery);
                if (!isCurrent()) return;

                this.transactionStatus = data;
            } catch (error) {
                if (!isCurrent()) return;

                // Drop the previous filter's bars so they are not read as this filter's result.
                this.transactionStatus = null;
                this.statusError = errorMessage(error, 'Status transaksi belum bisa ditampilkan.');
            } finally {
                if (isCurrent()) this.statusLoading = false;
            }
        },
    };
}
