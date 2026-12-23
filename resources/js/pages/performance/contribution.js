import { errorMessage } from '../../http';
import { resolveContribution } from './contribution-source';
import {
    CONTRIBUTION_MODES,
    RATIO_NOTE,
    TRANSACTION_MODE,
    contributionColumns,
    contributionRows,
    isContributionMode,
} from './contribution-table';
import { createRequestTracker } from './filter';

/**
 * Kontribusi Platform (FIX-07-FE-01): Transaksi/Downloader modes, the Omzet comparison and Tampilkan Rincian Status.
 * Reloads whenever the global filter dispatches `performance-filter`. The mode and the status details are local
 * state: switching them never changes the filter nor reloads the data.
 *
 * `resolve(query)` returns the contribution response.
 */
export default function performanceContribution({ resolve = resolveContribution } = {}) {
    const track = createRequestTracker();

    return {
        contributionModes: CONTRIBUTION_MODES,

        contributionQuery: null,
        contribution: null,
        contributionLoading: true,
        contributionError: '',
        contributionMode: TRANSACTION_MODE,
        statusDetailsOpen: false,

        get contributionColumns() {
            return contributionColumns(this.contributionMode);
        },

        get contributionRows() {
            return contributionRows(this.contribution?.platforms ?? [], this.contributionMode);
        },

        get contributionState() {
            if (this.contributionError) return 'error';

            if (this.contributionLoading) return 'loading';

            return this.contribution?.platforms?.length ? 'ready' : 'empty';
        },

        /** Status details belong to the Transaksi mode only. */
        get canShowStatusDetails() {
            return this.contributionMode === TRANSACTION_MODE;
        },

        get statusDetailsShown() {
            return this.canShowStatusDetails && this.statusDetailsOpen;
        },

        get ratioNote() {
            return this.contributionMode === TRANSACTION_MODE ? '' : RATIO_NOTE;
        },

        isContributionMode(value) {
            return this.contributionMode === value;
        },

        setContributionMode(value) {
            if (!isContributionMode(value) || this.isContributionMode(value)) return;

            this.contributionMode = value;
            if (!this.canShowStatusDetails) this.statusDetailsOpen = false;
        },

        toggleStatusDetails() {
            if (!this.canShowStatusDetails) return;

            this.statusDetailsOpen = !this.statusDetailsOpen;
        },

        applyContributionFilter(query) {
            this.contributionQuery = query;
            this.loadContribution();
        },

        async loadContribution() {
            if (this.contributionQuery === null) return;

            const isCurrent = track();
            this.contributionLoading = true;
            this.contributionError = '';

            try {
                const data = await resolve(this.contributionQuery);
                if (!isCurrent()) return;

                this.contribution = data;
            } catch (error) {
                if (!isCurrent()) return;

                // Drop the previous filter's rows so they are not read as this filter's result.
                this.contribution = null;
                this.contributionError = errorMessage(error, 'Kontribusi platform belum bisa ditampilkan.');
            } finally {
                if (isCurrent()) this.contributionLoading = false;
            }
        },
    };
}
