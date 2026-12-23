// KPI Summary & Target Achievement panel (SAV-21) and API integration (SAV-22).
// Every metric (target, realization, achievement, difference, remaining) comes from SAV-20
// (GET /api/creative-desk/dashboard/kpi); nothing is aggregated or recalculated in the frontend.
import { describeError, fetchDashboard } from './api';
import { toQueryString } from './filter-contract';

export const FILTER_EVENT = 'creativedesk-filter-change';
export const FILTER_ERROR_EVENT = 'creativedesk-filter-error';
export const RETRY_EVENT = 'creativedesk-retry';
const PANEL_KEYS = new Set(['kpi', 'target']);

// Deduplicate concurrent /kpi requests for the same filter query when both KPI Summary and Target panels mount.
const inFlightKpi = new Map();

function fetchKpiShared(filter = {}) {
    const key = toQueryString(filter);
    if (inFlightKpi.has(key)) {
        return inFlightKpi.get(key);
    }

    const request = fetchDashboard('kpi', filter).finally(() => {
        inFlightKpi.delete(key);
    });
    inFlightKpi.set(key, request);

    return request;
}

const number = (value) => value.toLocaleString('id-ID');

export const formatCount = (value) => (typeof value === 'number' ? `${number(value)} konten` : null);

export function formatPercent(value) {
    if (typeof value === 'number') {
        return `${value.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
    }

    return value ?? null;
}

export const formatSigned = (value) => (typeof value === 'number' ? `${value > 0 ? '+' : ''}${number(value)}` : null);

// The meter spans 0-125% so a realization above target stays visible past the 100% line.
export const METER_MAX = 125;
export const TARGET_LINE = (100 / METER_MAX) * 100;

export const meterWidth = (achievement) =>
    typeof achievement === 'number' ? (Math.min(Math.max(achievement, 0), METER_MAX) / METER_MAX) * 100 : 0;

export const reached = (achievement) => typeof achievement === 'number' && achievement >= 100;

// Capaian total dinilai dari yang tepat waktu; realisasi produksi ditampilkan terpisah.
export const onTime = (metrics) => metrics && {
    ...metrics,
    realization: metrics.on_time_realization,
    achievement: metrics.on_time_achievement,
};

// Selisih antara realisasi produksi dan yang tepat waktu; kosong bila tidak ada yang terlambat.
export function lateNote(metrics) {
    const late = (metrics?.realization ?? 0) - (metrics?.on_time_realization ?? metrics?.realization ?? 0);

    return late > 0 ? `${number(late)} terlambat` : '';
}

// Headline for calendar or individual card, keeping null, zero, unavailable, and numeric values distinct.
export function headline(metrics) {
    if (!metrics || metrics.target === null || metrics.target_status === 'unavailable') {
        return 'Belum diatur';
    }

    if (metrics.realization === null) {
        return 'Data realisasi belum tersedia';
    }

    if (metrics.target === 0 || metrics.target_status === 'zero') {
        return formatPercent(metrics.achievement) ?? 'N/A';
    }

    return formatPercent(metrics.achievement) ?? 'Belum tersedia';
}

export function caption(metrics) {
    if (!metrics || metrics.target === null || metrics.target_status === 'unavailable') {
        return 'Target periode ini belum diatur.';
    }

    if (metrics.realization === null) {
        return 'Capaian menunggu data realisasi.';
    }

    if (metrics.target === 0 || metrics.target_status === 'zero') {
        return 'Target bernilai 0 sehingga persentase capaian tidak dapat dihitung.';
    }

    if (typeof metrics.achievement !== 'number') {
        return 'Capaian belum tersedia.';
    }

    return `${metrics.on_time_realization === undefined ? 'Realisasi' : 'Tepat waktu'} ${number(metrics.realization)} dari ${number(metrics.target)} konten pada periode terpilih.`;
}

function mapMetricFields(raw) {
    if (!raw || typeof raw !== 'object') {
        throw new TypeError('Format data KPI tidak sesuai.');
    }

    return {
        target: raw.target ?? null,
        target_status: raw.target_status ?? (raw.target === null || raw.target === undefined ? 'unavailable' : raw.target === 0 ? 'zero' : 'available'),
        realization: raw.realization ?? null,
        achievement: raw.achievement ?? null,
        difference: raw.difference ?? null,
        remaining: raw.remaining ?? null,
        on_time_realization: raw.on_time_realization ?? null,
        on_time_achievement: raw.on_time_achievement ?? null,
    };
}

// Map SAV-20 `data` (`filter`, `calendar`, `individual`) without merging sources or recalculating metrics.
export function mapKpi(data) {
    if (!data || typeof data !== 'object' || !Array.isArray(data.individual)) {
        throw new TypeError('Format data KPI tidak sesuai.');
    }

    const calendar = data.calendar === null ? null : mapMetricFields(data.calendar);
    const individual = data.individual.map((row) => {
        if (!row || typeof row !== 'object' || typeof row.account_id !== 'number') {
            throw new TypeError('Format data KPI tidak sesuai.');
        }

        return {
            key: `${row.account_id}:${row.kpi_type ?? ''}`,
            account_id: row.account_id,
            fullname: row.fullname ?? '',
            username: row.username ?? '',
            is_active: Boolean(row.is_active),
            division: row.division
                ? {
                      id: row.division.id,
                      code_division: row.division.code_division ?? null,
                      name: row.division.name ?? '',
                  }
                : null,
            kpi_type: row.kpi_type ?? null,
            ...mapMetricFields(row),
        };
    });

    return {
        filter: data.filter ?? null,
        calendar,
        individual,
    };
}

export function isEmpty(data) {
    if (!data) return true;

    const hasCalendar = data.calendar != null && (data.calendar.target !== null || data.calendar.realization !== null);
    const hasIndividual = Array.isArray(data.individual) && data.individual.length > 0;

    return !hasCalendar && !hasIndividual;
}

export function createTargetPanel({
    fetchKpi = fetchKpiShared,
    target = typeof window !== 'undefined' ? window : null,
} = {}) {
    let requestId = 0;
    let onFilter = null;
    let onRetry = null;

    return {
        state: 'pending',
        tab: 'calendar',
        filterMeta: null,
        calendar: null,
        individual: [],
        activeFilter: null,
        error: null,
        errorMessage: '',
        TARGET_LINE,
        formatCount,
        formatPercent,
        formatSigned,
        meterWidth,
        reached,
        headline,
        caption,
        onTime,
        lateNote,

        init() {
            if (!target) return;

            onFilter = (event) => {
                this.load(event.detail?.filter ?? {});
            };
            onRetry = (event) => {
                if (PANEL_KEYS.has(event.detail?.panel)) {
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

        // Apply a SAV-20 `data` payload while keeping calendar and individual targets strictly separate.
        show(data) {
            this.error = null;
            this.errorMessage = '';

            if (!data) {
                this.filterMeta = null;
                this.calendar = null;
                this.individual = [];
                this.state = 'empty';

                return;
            }

            const mapped = mapKpi(data);
            this.filterMeta = mapped.filter;
            this.calendar = mapped.calendar;
            this.individual = mapped.individual;
            this.state = isEmpty(mapped) ? 'empty' : 'ready';
        },

        // Fetch GET /api/creative-desk/dashboard/kpi for the active global filter; ignores stale replies.
        async load(filter = {}) {
            const id = ++requestId;
            this.activeFilter = filter;
            this.state = 'loading';
            this.error = null;
            this.errorMessage = '';

            try {
                const data = await fetchKpi(filter);
                if (id !== requestId) return;

                if (!data || typeof data !== 'object' || !Array.isArray(data.individual)) {
                    throw new TypeError('Format data KPI tidak sesuai.');
                }

                this.show(data);
            } catch (err) {
                if (id !== requestId) return;

                this.calendar = null;
                this.individual = [];
                this.error = err instanceof TypeError && err.message === 'Format data KPI tidak sesuai.'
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

export default () => createTargetPanel();
