// Deadline Monitoring panel (SAV-24) & API integration (SAV-25).
// Counts, labels and effective ranges come from SAV-23 (GET /api/creative-desk/dashboard/deadlines);
// nothing is counted or reclassified in the frontend.
import { describeError, fetchDashboard } from './api';
import { buildDeadlineDeepLink } from './worksheet-deeplink';

export const FILTER_EVENT = 'creativedesk-filter-change';
export const FILTER_ERROR_EVENT = 'creativedesk-filter-error';
export const RETRY_EVENT = 'creativedesk-retry';
const PANEL_KEY = 'deadline';

export const labelOf = (category) => category.label ?? category.key;

export const isEmpty = (data) => !data?.categories?.length;

export const allZero = (categories) => categories.length > 0 && categories.every((category) => category.count === 0);

// Worksheet drilldown URL (SAV-32) built from the SAV-33 contract; null when the category has no contents
// or no usable deadline range, so the card is not a link.
export function linkOf(category, filter = {}) {
    if (!(category.count > 0)) {
        return null;
    }

    return buildDeadlineDeepLink(category, filter)?.url ?? null;
}

// Map SAV-23 `data` without altering dates, labels or counts; reject malformed payloads explicitly.
export function mapDeadlines(data) {
    if (!data || typeof data !== 'object' || !Array.isArray(data.categories)) {
        throw new TypeError('Format data deadline tidak sesuai.');
    }

    const categories = data.categories.map((category) => {
        if (!category || typeof category !== 'object' || typeof category.key !== 'string' || typeof category.count !== 'number' || !Number.isFinite(category.count)) {
            throw new TypeError('Format data deadline tidak sesuai.');
        }

        return {
            key: category.key,
            label: category.label ?? category.key,
            count: category.count,
            deadline_from: category.deadline_from ?? null,
            deadline_to: category.deadline_to ?? null,
        };
    });

    return {
        today: data.today ?? null,
        timezone: data.timezone ?? 'Asia/Jakarta',
        upcomingDays: data.upcoming_days ?? null,
        filter: data.filter ?? null,
        categories,
    };
}

export function createDeadlinePanel({
    fetchDeadlines = (filter) => fetchDashboard('deadlines', filter),
    target = typeof window !== 'undefined' ? window : null,
} = {}) {
    let requestId = 0;
    let onFilter = null;
    let onRetry = null;

    return {
        state: 'pending',
        categories: [],
        today: null,
        timezone: 'Asia/Jakarta',
        upcomingDays: null,
        activeFilter: null,
        error: null,
        errorMessage: '',
        labelOf,
        allZero,
        linkTo(category) {
            return linkOf(category, this.activeFilter ?? {});
        },

        init() {
            if (!target) return;

            onFilter = (event) => {
                this.load(event.detail?.filter ?? {});
            };
            onRetry = (event) => {
                if (event.detail?.panel === PANEL_KEY) {
                    this.retry();
                }
            };

            target.addEventListener(FILTER_EVENT, onFilter);
            target.addEventListener(RETRY_EVENT, onRetry);
        },

        destroy() {
            if (!target) return;

            if (onFilter) target.removeEventListener(FILTER_EVENT, onFilter);
            if (onRetry) target.removeEventListener(RETRY_EVENT, onRetry);
            onFilter = onRetry = null;
        },

        // Apply a SAV-23 `data` payload to panel state, keeping zero counts distinct from empty.
        show(data) {
            this.error = null;
            this.errorMessage = '';

            if (isEmpty(data)) {
                this.categories = [];
                this.state = 'empty';

                return;
            }

            const mapped = mapDeadlines(data);
            this.categories = mapped.categories;
            this.today = mapped.today;
            this.timezone = mapped.timezone;
            this.upcomingDays = mapped.upcomingDays;
            this.state = 'ready';
        },

        // Fetch GET /api/creative-desk/dashboard/deadlines for the active global filter; ignores stale replies.
        async load(filter = {}) {
            const id = ++requestId;
            this.activeFilter = filter;
            this.state = 'loading';
            this.error = null;
            this.errorMessage = '';

            try {
                const data = await fetchDeadlines(filter);
                if (id !== requestId) return;

                if (!data || typeof data !== 'object' || !Array.isArray(data.categories)) {
                    throw new TypeError('Format data deadline tidak sesuai.');
                }

                this.show(data);
            } catch (err) {
                if (id !== requestId) return;

                this.categories = [];
                this.error = err instanceof TypeError && err.message === 'Format data deadline tidak sesuai.'
                    ? { kind: 'invalid', message: err.message, fields: {} }
                    : describeError(err);
                this.errorMessage = this.error.message;
                this.state = 'error';

                if (this.error.kind === 'validation' && typeof target?.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
                    target.dispatchEvent(new CustomEvent(FILTER_ERROR_EVENT, { detail: this.error }));
                }
            }
        },

        retry() {
            return this.load(this.activeFilter ?? {});
        },
    };
}

export default () => createDeadlinePanel();
