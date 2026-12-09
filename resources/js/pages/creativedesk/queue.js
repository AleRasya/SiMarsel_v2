// Production Queue & Progress panel (SAV-27) and API integration (SAV-28).
// Groups, labels, counts, and optional percentages come from SAV-26
// (GET /api/creative-desk/dashboard/production-queue); no status mapping or recalculation here.
import { describeError, fetchDashboard } from './api';
import { buildQueueDeepLink } from './worksheet-deeplink';

export const FILTER_EVENT = 'creativedesk-filter-change';
export const FILTER_ERROR_EVENT = 'creativedesk-filter-error';
export const RETRY_EVENT = 'creativedesk-retry';
const PANEL_KEY = 'queue';

export const isEmpty = (data) => !data?.groups?.length;

export const allZero = (groups) => groups.length > 0 && groups.every((group) => group.count === 0);

// Show percentage only when backend sends it; never fabricate a percentage in the frontend.
export function amount(group) {
    const count = group.count.toLocaleString('id-ID');

    if (typeof group.percentage !== 'number') {
        return count;
    }

    return `${count} (${group.percentage.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%)`;
}

// Visual bar width: uses backend percentage if provided, otherwise scales proportionally to max group count.
export function barWidth(group, maxCount = 0) {
    if (typeof group.percentage === 'number') {
        return Math.min(Math.max(group.percentage, 0), 100);
    }

    if (maxCount <= 0 || group.count <= 0) {
        return 0;
    }

    return Math.min((group.count / maxCount) * 100, 100);
}

// Worksheet drilldown URL (SAV-32) built from the SAV-33 contract; null when the group has no contents.
export function linkOf(group, filter = {}) {
    if (!(group.count > 0)) {
        return null;
    }

    return buildQueueDeepLink(group, filter)?.url ?? null;
}

// Map SAV-26 `data` without altering workflow group keys, labels, or counts.
export function mapQueue(data) {
    if (!data || typeof data !== 'object' || !Array.isArray(data.groups)) {
        throw new TypeError('Format data antrean produksi tidak sesuai.');
    }

    const groups = data.groups.map((group) => {
        if (!group || typeof group !== 'object' || typeof group.key !== 'string' || typeof group.count !== 'number' || !Number.isFinite(group.count)) {
            throw new TypeError('Format data antrean produksi tidak sesuai.');
        }

        return {
            key: group.key,
            label: group.label ?? group.key,
            count: group.count,
            percentage: typeof group.percentage === 'number' ? group.percentage : null,
            criteria: group.criteria ?? null,
        };
    });

    return {
        filter: data.filter ?? null,
        dateBasis: data.date_basis ?? 'upload_date',
        dateBasisFallback: data.date_basis_fallback ?? 'created_date',
        total: typeof data.total === 'number' ? data.total : null,
        mappedTotal: typeof data.mapped_total === 'number' ? data.mapped_total : null,
        unmappedCount: typeof data.unmapped_count === 'number' ? data.unmapped_count : 0,
        groups,
    };
}

export function createQueuePanel({
    fetchQueue = (filter) => fetchDashboard('production-queue', filter),
    target = typeof window !== 'undefined' ? window : null,
} = {}) {
    let requestId = 0;
    let onFilter = null;
    let onRetry = null;

    return {
        state: 'pending',
        total: null,
        mappedTotal: null,
        unmappedCount: 0,
        groups: [],
        activeFilter: null,
        error: null,
        errorMessage: '',
        allZero,
        amount,
        barWidth,
        linkTo(group) {
            return linkOf(group, this.activeFilter ?? {});
        },

        get maxCount() {
            return this.groups.reduce((max, group) => Math.max(max, group.count), 0);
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

        // Apply SAV-26 `data` payload while keeping zero counts distinct from empty responses.
        show(data) {
            this.error = null;
            this.errorMessage = '';

            if (isEmpty(data)) {
                this.total = data?.total ?? null;
                this.mappedTotal = data?.mapped_total ?? null;
                this.unmappedCount = data?.unmapped_count ?? 0;
                this.groups = [];
                this.state = 'empty';

                return;
            }

            const mapped = mapQueue(data);
            this.total = mapped.total;
            this.mappedTotal = mapped.mappedTotal;
            this.unmappedCount = mapped.unmappedCount;
            this.groups = mapped.groups;
            this.state = 'ready';
        },

        // Fetch GET /api/creative-desk/dashboard/production-queue for active global filter; ignores stale replies.
        async load(filter = {}) {
            const id = ++requestId;
            this.activeFilter = filter;
            this.state = 'loading';
            this.error = null;
            this.errorMessage = '';

            try {
                const data = await fetchQueue(filter);
                if (id !== requestId) return;

                if (!data || typeof data !== 'object' || !Array.isArray(data.groups)) {
                    throw new TypeError('Format data antrean produksi tidak sesuai.');
                }

                this.show(data);
            } catch (err) {
                if (id !== requestId) return;

                this.total = null;
                this.mappedTotal = null;
                this.unmappedCount = 0;
                this.groups = [];
                this.error = err instanceof TypeError && err.message === 'Format data antrean produksi tidak sesuai.'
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

export default () => createQueuePanel();
