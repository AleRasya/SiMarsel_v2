import { http } from '../http';
import { showToast } from '../components/toast';

export const POLL_INTERVAL_MS = 60_000;
export const IDLE_CUTOFF_MS = 15 * 60_000;
export const POPUP_DURATION_MS = 6_000;
export const PER_PAGE = 20;

const WIB_PARTS_FORMATTER = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

const WIB_DATE_LABEL_FORMATTER = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const SAFE_PATH_PATTERNS = [
    /^\/tasks\?task=[1-9]\d*$/,
    /^\/creative-desk\/create-konten\?content=[1-9]\d*$/,
    /^\/markaz$/,
];

const REMINDER_TYPES = new Set([
    'task.deadline_reminder',
    'task.overdue',
    'content.deadline_reminder',
]);

const QUOTE_TYPES = new Set([
    'task.revision_requested',
    'content.revision_requested',
    'task.commented',
]);

const VISUAL_MAP = new Map([
    ['task.assigned', ['user-plus', 'primary']],
    ['task.unassigned', ['user-minus', 'muted']],
    ['task.ready_review', ['clipboard', 'primary']],
    ['task.revision_requested', ['pencil', 'danger']],
    ['task.approved', ['check', 'success']],
    ['task.commented', ['message', 'muted']],
    ['task.deadline_reminder', ['clock', 'warning']],
    ['task.overdue', ['clock', 'warning']],
    ['content.assigned', ['user-plus', 'primary']],
    ['content.qc_requested', ['video', 'info']],
    ['content.revision_requested', ['pencil', 'danger']],
    ['content.ready_to_post', ['check', 'success']],
    ['content.deadline_changed', ['clock', 'warning']],
    ['content.deadline_reminder', ['clock', 'warning']],
    ['markaz.sync_failed', ['alert', 'danger']],
    ['markaz.token_expiring', ['alert', 'warning']],
]);

function readJson(doc, id) {
    try {
        const raw = doc?.getElementById?.(id)?.textContent;
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

export function formatBadgeCount(count) {
    const value = Number(count) || 0;
    if (value <= 0) return '';
    return value > 99 ? '99+' : String(value);
}

export function safeUrl(value, origin = globalThis.location?.origin ?? 'http://localhost') {
    if (typeof value !== 'string' || !origin) return null;
    const trimmed = value.trim();
    if (!trimmed.startsWith('/') || trimmed.startsWith('//') || trimmed.includes('\\')) return null;
    if (/[\u0000-\u001f\u007f]|%2f|%5c/i.test(trimmed)) return null;
    if (!SAFE_PATH_PATTERNS.some((pattern) => pattern.test(trimmed))) return null;

    try {
        const parsed = new URL(trimmed, origin);
        if (parsed.origin !== origin) return null;
        return `${parsed.pathname}${parsed.search}` === trimmed ? trimmed : null;
    } catch {
        return null;
    }
}

export function parseRetryAfterMs(headerValue, nowMs = Date.now(), fallbackMs = POLL_INTERVAL_MS) {
    if (headerValue === null || headerValue === undefined) return fallbackMs;
    const trimmed = String(headerValue).trim();
    if (!trimmed) return fallbackMs;

    if (/^\d+$/.test(trimmed)) {
        const seconds = Number(trimmed);
        return seconds > 0 ? Math.max(seconds * 1000, 1_000) : fallbackMs;
    }

    const targetMs = Date.parse(trimmed);
    if (!Number.isNaN(targetMs)) {
        const diff = targetMs - nowMs;
        return diff > 0 ? Math.max(diff, 1_000) : fallbackMs;
    }

    return fallbackMs;
}

export function shouldPoll({
    enabled,
    stopped,
    isLeader,
    visibilityState,
    lastActiveAt,
    nowMs = Date.now(),
    backoffUntil = 0,
}) {
    return Boolean(
        enabled
        && !stopped
        && isLeader
        && visibilityState === 'visible'
        && nowMs - lastActiveAt <= IDLE_CUTOFF_MS
        && nowMs >= backoffUntil,
    );
}

function wibParts(date) {
    const parts = Object.fromEntries(
        WIB_PARTS_FORMATTER.formatToParts(date)
            .filter((part) => part.type !== 'literal')
            .map((part) => [part.type, part.value]),
    );
    return {
        dateKey: `${parts.year}-${parts.month}-${parts.day}`,
        time: `${parts.hour}:${parts.minute}`,
    };
}

function previousWibDateKey(dateKey) {
    const [year, month, day] = dateKey.split('-').map(Number);
    const prev = new Date(Date.UTC(year, month - 1, day - 1));
    return `${prev.getUTCFullYear()}-${String(prev.getUTCMonth() + 1).padStart(2, '0')}-${String(prev.getUTCDate()).padStart(2, '0')}`;
}

function wibDayRef(now = new Date()) {
    const refNow = now instanceof Date ? now : new Date(now);
    const todayKey = wibParts(refNow).dateKey;
    return { refNow, todayKey, yesterdayKey: previousWibDateKey(todayKey) };
}

export function groupNotificationsByWibDay(items, now = new Date(), dayRef = wibDayRef(now)) {
    const list = Array.isArray(items) ? items : [];
    const groups = [];
    const byKey = new Map();

    for (const item of list) {
        let date = item?._date;
        let key = item?._dateKey;
        if (date === undefined || key === undefined) {
            const rawDate = item?.created_at ?? item?.raw?.created_at;
            const parsed = rawDate ? new Date(rawDate) : null;
            const valid = parsed && !Number.isNaN(parsed.getTime());
            date = valid ? parsed : null;
            key = valid ? wibParts(parsed).dateKey : 'unknown';
        }

        let label = 'Lainnya';
        if (key === dayRef.todayKey) label = 'Hari ini';
        else if (key === dayRef.yesterdayKey) label = 'Kemarin';
        else if (date) label = WIB_DATE_LABEL_FORMATTER.format(date);

        let group = byKey.get(key);
        if (!group) {
            group = { key, label, items: [] };
            byKey.set(key, group);
            groups.push(group);
        }
        group.items.push(item);
    }

    return groups;
}

export function formatNotificationTime(isoString, now = new Date(), dayRef = null, parsedWib = null) {
    let date = parsedWib?.date;
    let itemWib = parsedWib?.parts;
    if (!date || !itemWib) {
        if (!isoString) return '';
        date = new Date(isoString);
        if (Number.isNaN(date.getTime())) return '';
        itemWib = wibParts(date);
    }

    const ref = dayRef ?? wibDayRef(now);
    if (itemWib.dateKey === ref.todayKey) {
        const diffMs = ref.refNow.getTime() - date.getTime();
        if (diffMs >= 0 && diffMs < 60_000) return 'Baru saja';
        if (diffMs >= 60_000 && diffMs < 3_600_000) return `${Math.floor(diffMs / 60_000)} mnt lalu`;
        if (diffMs >= 3_600_000 && diffMs < 6 * 3_600_000) return `${Math.floor(diffMs / 3_600_000)} jam lalu`;
        return itemWib.time;
    }

    if (itemWib.dateKey === ref.yesterdayKey) {
        return `Kemarin ${itemWib.time}`;
    }

    return `${WIB_DATE_LABEL_FORMATTER.format(date)}, ${itemWib.time}`;
}

export function formatMetaLine(notification) {
    const type = String(notification?.type ?? '');
    const data = notification?.data ?? {};
    const moduleName = data.module ?? '';
    const subject = data.subject ?? {};

    if (REMINDER_TYPES.has(type)) return 'Pengingat';
    if (type === 'task.unassigned') return '';
    if (moduleName === 'system' || type.startsWith('markaz.')) {
        return type.startsWith('markaz.') || subject.type === 'markaz' ? 'Sistem · Markaz' : 'Sistem';
    }
    if (moduleName === 'creative_desk' || type.startsWith('content.')) {
        return ['CreativeDesk', subject.platform_name].filter(Boolean).join(' · ');
    }
    if (moduleName === 'task' || type.startsWith('task.')) {
        return ['Tasklist', subject.category_name || subject.division_name, subject.platform_name].filter(Boolean).join(' · ');
    }
    return 'Notifikasi';
}

function ctaLabelFor(type) {
    if (type.endsWith('.revision_requested')) return 'Lihat revisi';
    if (type === 'task.commented') return 'Lihat komentar';
    if (type === 'task.unassigned') return 'Buka';
    if (type.startsWith('task.')) return 'Lihat tugas';
    if (type.startsWith('content.')) return 'Lihat konten';
    if (type.startsWith('markaz.')) return 'Buka Markaz';
    return 'Buka';
}

export function notificationVisual(notification) {
    const type = String(notification?.type ?? '');
    const [icon, tone] = VISUAL_MAP.get(type) ?? ['bell', 'primary'];
    return {
        icon,
        tone,
        metaTone: REMINDER_TYPES.has(type) ? 'warning' : 'muted',
        ctaLabel: ctaLabelFor(type),
        italicBody: QUOTE_TYPES.has(type),
    };
}

function formatTitleText(notification, fallback = '') {
    const title = String(notification?.data?.title ?? '').trim();
    const label = String(notification?.data?.subject?.label ?? '').trim();
    if (!title && !label) return fallback;
    if (!title) return label;
    if (!label || title.toLowerCase().includes(label.toLowerCase())) return title;
    return title.endsWith(':') ? `${title} ${label}` : `${title}: ${label}`;
}

const UNIT_DAY = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

function formatUnitDay(date) {
    const parsed = /^\d{4}-\d{2}-\d{2}$/.test(String(date ?? '')) ? new Date(`${date}T00:00:00Z`) : null;
    return parsed ? UNIT_DAY.format(parsed) : '';
}

// One line per failed Markaz unit: platform, dataset, and date range from data.units.
export function formatMarkazUnits(notification) {
    if (notification?.type !== 'markaz.sync_failed' || !Array.isArray(notification?.data?.units)) return [];
    return notification.data.units.map((unit) => {
        const name = String(unit?.platform_name ?? '').trim() || `Platform ${unit?.platform_id ?? ''}`.trim();
        const from = formatUnitDay(unit?.date_from);
        const to = formatUnitDay(unit?.date_to);
        const range = from && to && from !== to ? `${from} s.d. ${to}` : (from || to);
        return [`${name} (${unit?.dataset ?? ''})`, range].filter(Boolean).join(' ');
    });
}

function formatBodyText(notification) {
    const type = String(notification?.type ?? '');
    const units = formatMarkazUnits(notification);
    // The full list lives in the panel; popup and summary lines stay one short sentence.
    if (units.length > 1) return `${units[0]} dan ${units.length - 1} unit lainnya`;
    const actor = String(notification?.data?.actor?.name ?? '').trim();
    const rawBody = String(notification?.data?.body ?? '').trim()
        || (type === 'task.unassigned' ? 'Kamu tidak lagi menjadi PIC tugas ini' : '');

    if (!rawBody) {
        return actor ? `Oleh ${actor}` : '';
    }
    if (actor && rawBody.toLowerCase().includes(actor.toLowerCase())) {
        return rawBody;
    }
    if (QUOTE_TYPES.has(type)) {
        const quoted = /^".*"$/.test(rawBody) ? rawBody : `"${rawBody}"`;
        return actor ? `${actor}: ${quoted}` : quoted;
    }
    return actor ? `Oleh ${actor} · ${rawBody}` : rawBody;
}

export function buildPopupPayload(newItems, origin = globalThis.location?.origin ?? 'http://localhost', hasMore = false) {
    const actionItems = (Array.isArray(newItems) ? newItems : [])
        .filter((item) => !item?.read_at && item?.data?.severity === 'action');
    if (actionItems.length === 0) return null;

    if (actionItems.length === 1) {
        const item = actionItems[0];
        const visual = notificationVisual(item);
        const actionUrl = safeUrl(item?.data?.action_url, origin);
        const hasDetail = formatMarkazUnits(item).length > 1;
        return {
        mode: hasDetail ? 'detail' : 'single',
            item,
            icon: visual.icon,
            tone: visual.tone,
            meta: formatMetaLine(item),
            metaTone: visual.metaTone,
            metaEmphasized: false,
            title: formatTitleText(item, 'Notifikasi baru'),
            text: formatBodyText(item),
            ctaLabel: hasDetail ? 'Lihat rincian' : (actionUrl ? visual.ctaLabel : 'Buka notifikasi'),
            actionUrl,
        };
    }

    const latest = actionItems[0];
    const restCount = actionItems.length - 1;
    // hasMore: the popup query hit its page size, so the real count is higher.
    const plus = hasMore ? '+' : '';
    return {
        mode: 'grouped',
        count: actionItems.length,
        item: latest,
        icon: 'bell',
        tone: 'primary',
        meta: `${actionItems.length}${plus} notifikasi baru`,
        metaTone: 'muted',
        metaEmphasized: true,
        title: formatTitleText(latest, 'Notifikasi baru'),
        text: `dan ${restCount}${plus} notifikasi lainnya.`,
        ctaLabel: 'Buka notifikasi',
        actionUrl: null,
    };
}

export function createNotificationsStore(deps = {}) {
    const httpFn = deps.http ?? http;
    const showToastFn = deps.showToast ?? showToast;
    const doc = deps.doc ?? globalThis.document;
    const win = deps.win ?? globalThis.window;
    const BroadcastChannelCtor = 'BroadcastChannelCtor' in deps
        ? deps.BroadcastChannelCtor
        : globalThis.BroadcastChannel;
    const now = deps.now ?? (() => Date.now());
    const setTimeoutFn = deps.setTimeoutFn ?? ((fn, ms) => globalThis.setTimeout(fn, ms));
    const clearTimeoutFn = deps.clearTimeoutFn ?? ((id) => globalThis.clearTimeout(id));
    const navigate = deps.navigate ?? ((url) => {
        if (win?.location) win.location.assign(url);
    });
    const getOrigin = () => win?.location?.origin ?? globalThis.location?.origin ?? 'http://localhost';

    let pollTimerId = null;
    let channel = null;
    let initialized = false;
    let listRequestToken = 0;
    // Bumped on every confirmed read so a list response that started earlier is known to be stale.
    let readVersion = 0;
    let activityHandler = null;
    let visibilityHandler = null;
    let unloadHandler = null;

    const store = {
        enabled: false,
        open: false,
        unreadCount: 0,
        latestSeq: 0,
        // Separate from latestSeq: only advances once the popup detail fetch succeeded.
        popupSeq: 0,
        tab: 'all',
        module: 'all',
        focusId: null,
        items: [],
        nextCursor: null,
        listState: 'idle',
        loadingMore: false,
        loadMoreError: '',
        markAllLoading: false,
        stopped: false,
        isLeader: false,
        backoffUntil: 0,
        lastActiveAt: now(),
        accountId: null,
        tabId: globalThis.crypto?.randomUUID?.() ?? `tab-${Math.random().toString(36).slice(2)}-${Date.now()}`,

        get badgeLabel() {
            return formatBadgeCount(this.unreadCount);
        },

        get groups() {
            const origin = getOrigin();
            const dayRef = wibDayRef(now());
            const decorated = this.items.map((item) => {
                const visual = notificationVisual(item);
                const url = safeUrl(item?.data?.action_url, origin);
                const parsedDate = item?.created_at ? new Date(item.created_at) : null;
                const validDate = parsedDate && !Number.isNaN(parsedDate.getTime()) ? parsedDate : null;
                const parts = validDate ? wibParts(validDate) : null;
                return {
                    id: item.id,
                    created_at: item.created_at,
                    read_at: item.read_at,
                    raw: item,
                    _date: validDate,
                    _dateKey: parts ? parts.dateKey : 'unknown',
                    _meta: formatMetaLine(item),
                    _metaTone: visual.metaTone,
                    _title: formatTitleText(item),
                    _body: formatBodyText(item),
                    _units: formatMarkazUnits(item),
                    _timeLabel: validDate ? formatNotificationTime(item.created_at, dayRef.refNow, dayRef, { date: validDate, parts }) : '',
                    _icon: visual.icon,
                    _tone: visual.tone,
                    _italicBody: visual.italicBody && Boolean(String(item?.data?.body ?? '').trim()),
                    _safeUrl: url,
                    _clickable: !item.read_at || Boolean(url),
                };
            });

            return groupNotificationsByWibDay(decorated, dayRef.refNow, dayRef);
        },

        clearPollTimer() {
            if (pollTimerId !== null) {
                clearTimeoutFn(pollTimerId);
                pollTimerId = null;
            }
        },

        postMessage(payload) {
            try {
                channel?.postMessage?.(payload);
            } catch {
                // Channel could already be closed on unload.
            }
        },

        markActivity() {
            this.lastActiveAt = now();
        },

        claimLeadership() {
            if (!this.enabled || this.stopped) return;
            this.isLeader = true;
            this.postMessage({ type: 'claim', tabId: this.tabId });
            this.scheduleNextPoll();
        },

        resignLeadership() {
            if (!this.isLeader) return;
            this.isLeader = false;
            this.clearPollTimer();
            this.postMessage({ type: 'resign', tabId: this.tabId });
        },

        scheduleNextPoll(delayMs = POLL_INTERVAL_MS) {
            this.clearPollTimer();
            if (!this.enabled || this.stopped || !this.isLeader) return;
            const waitMs = Math.max(delayMs, this.backoffUntil - now());
            pollTimerId = setTimeoutFn(() => {
                pollTimerId = null;
                return this.poll();
            }, Math.max(waitMs, 0));
        },

        handleIfAuthError(error) {
            if (![401, 403, 419].includes(error?.status)) return false;
            this.stopPolling();
            this.postMessage({ type: 'stop', status: error.status, tabId: this.tabId });
            return true;
        },

        applyBackoff(error) {
            if (error?.status !== 429) return false;
            const delayMs = parseRetryAfterMs(error?.retryAfter ?? error?.data?.retry_after, now());
            this.backoffUntil = now() + delayMs;
            this.scheduleNextPoll(delayMs);
            return true;
        },

        stopPolling() {
            this.stopped = true;
            this.isLeader = false;
            this.clearPollTimer();
        },

        init() {
            if (initialized) return;
            initialized = true;

            const state = readJson(doc, 'notification-state');
            if (!state || typeof state !== 'object' || Array.isArray(state)) {
                this.enabled = false;
                return;
            }

            this.enabled = true;
            this.unreadCount = Math.max(0, Number(state.unread_count) || 0);
            this.latestSeq = Math.max(0, Number(state.latest_seq) || 0);
            this.popupSeq = this.latestSeq;
            this.accountId = readJson(doc, 'session-user')?.id ?? null;
            this.lastActiveAt = now();

            activityHandler = () => this.markActivity();
            for (const eventName of ['pointerdown', 'keydown', 'wheel']) {
                win?.addEventListener?.(eventName, activityHandler, { passive: true });
            }

            visibilityHandler = () => {
                if (!this.enabled || this.stopped) return;
                if (doc?.visibilityState === 'visible') {
                    this.markActivity();
                    if (!this.isLeader) this.claimLeadership();
                    else this.scheduleNextPoll();
                } else {
                    this.resignLeadership();
                }
            };
            doc?.addEventListener?.('visibilitychange', visibilityHandler);

            unloadHandler = () => this.destroy();
            win?.addEventListener?.('pagehide', unloadHandler);

            if (typeof BroadcastChannelCtor === 'function') {
                channel = new BroadcastChannelCtor(`simarsel-notifications:${this.accountId ?? 'guest'}`);
                channel.onmessage = (event) => this.handleBroadcast(event?.data ?? event);
                if (doc?.visibilityState === 'visible') this.claimLeadership();
            } else {
                this.isLeader = true;
                if (doc?.visibilityState === 'visible') this.scheduleNextPoll();
            }
        },

        destroy() {
            this.clearPollTimer();
            for (const eventName of ['pointerdown', 'keydown', 'wheel']) {
                if (activityHandler) win?.removeEventListener?.(eventName, activityHandler);
            }
            if (visibilityHandler) doc?.removeEventListener?.('visibilitychange', visibilityHandler);
            if (unloadHandler) win?.removeEventListener?.('pagehide', unloadHandler);
            this.resignLeadership();
            try {
                channel?.close?.();
            } catch {
                // Ignore already-closed channel errors.
            }
            channel = null;
        },

        applyReadAll(nextUnread = 0) {
            readVersion += 1;
            this.unreadCount = nextUnread;
            if (this.tab === 'unread') {
                this.items = [];
                this.nextCursor = null;
                return;
            }
            const readAt = new Date(now()).toISOString();
            this.items.forEach((item) => {
                if (!item.read_at) item.read_at = readAt;
            });
        },

        handleBroadcast(message) {
            if (!message || message.tabId === this.tabId) return;

            if (message.type === 'claim') {
                this.isLeader = false;
                this.clearPollTimer();
                return;
            }
            if (message.type === 'resign') {
                if (this.enabled && !this.stopped && doc?.visibilityState === 'visible') this.claimLeadership();
                return;
            }
            if (message.type === 'sync') {
                const prevUnread = this.unreadCount;
                const prevLatestSeq = this.latestSeq;
                if (typeof message.unread_count === 'number') this.unreadCount = Math.max(0, message.unread_count);
                if (typeof message.latest_seq === 'number') this.latestSeq = message.latest_seq;
                if (typeof message.popup_seq === 'number') this.popupSeq = Math.max(this.popupSeq, message.popup_seq);
                // Reloading resets "Muat lebih banyak" pages and scroll, so only do it when the data changed.
                if (this.open && (this.unreadCount !== prevUnread || this.latestSeq !== prevLatestSeq)) this.loadList();
                return;
            }
            if (message.type === 'read') {
                if (typeof message.unread_count === 'number') this.unreadCount = Math.max(0, message.unread_count);
                const target = message.id ? this.items.find((item) => item.id === message.id) : null;
                if (target && !target.read_at) target.read_at = message.read_at ?? new Date(now()).toISOString();
                if (message.confirmed) {
                    readVersion += 1;
                    if (this.tab === 'unread') this.items = this.items.filter((item) => item.id !== message.id);
                }
                return;
            }
            if (message.type === 'read-rollback') {
                if (typeof message.unread_count === 'number') this.unreadCount = Math.max(0, message.unread_count);
                const target = message.id ? this.items.find((item) => item.id === message.id) : null;
                if (target) target.read_at = null;
                return;
            }
            if (message.type === 'read-all') {
                this.applyReadAll(0);
                return;
            }
            if (message.type === 'stop') {
                this.stopPolling();
            }
        },

        canPoll() {
            return shouldPoll({
                enabled: this.enabled,
                stopped: this.stopped,
                isLeader: this.isLeader,
                visibilityState: doc?.visibilityState ?? 'visible',
                lastActiveAt: this.lastActiveAt,
                nowMs: now(),
                backoffUntil: this.backoffUntil,
            });
        },

        async poll() {
            if (!this.enabled || this.stopped || !this.isLeader) return;
            if (!this.canPoll()) {
                this.scheduleNextPoll();
                return;
            }

            const prevLatestSeq = this.latestSeq;
            const prevUnreadCount = this.unreadCount;

            try {
                const res = await httpFn('/api/notifications/unread-count');
                if (this.stopped) return;

                const nextUnread = Math.max(0, Number(res?.data?.unread_count) || 0);
                const nextLatestSeq = Math.max(0, Number(res?.data?.latest_seq) || 0);
                this.unreadCount = nextUnread;
                this.latestSeq = nextLatestSeq;
                this.postMessage({ type: 'sync', unread_count: nextUnread, latest_seq: nextLatestSeq, popup_seq: this.popupSeq, tabId: this.tabId });

                if (this.open && (nextLatestSeq !== prevLatestSeq || nextUnread !== prevUnreadCount)) {
                    this.loadList();
                }
                if (nextLatestSeq > this.popupSeq && this.isLeader && doc?.visibilityState === 'visible') {
                    await this.showNewActionPopup();
                }

                this.scheduleNextPoll();
            } catch (error) {
                if (this.handleIfAuthError(error) || this.applyBackoff(error)) return;
                this.scheduleNextPoll();
            }
        },

        async showNewActionPopup() {
            const targetSeq = this.latestSeq;
            try {
                const res = await httpFn(`/api/notifications?filter=unread&severity=action&after_seq=${this.popupSeq}&per_page=30`);
                if (this.stopped || !this.isLeader || doc?.visibilityState !== 'visible') return;

                const items = Array.isArray(res?.data) ? res.data : [];
                this.popupSeq = Math.max(this.popupSeq, targetSeq, ...items.map((item) => Number(item?.seq) || 0));
                this.postMessage({ type: 'sync', unread_count: this.unreadCount, latest_seq: this.latestSeq, popup_seq: this.popupSeq, tabId: this.tabId });

                const payload = buildPopupPayload(items, getOrigin(), Boolean(res?.meta?.next_cursor));
                if (!payload) return;

                showToastFn({
                    variant: 'notification',
                    duration: POPUP_DURATION_MS,
                    dismissOnEscape: true,
                    replaceKey: 'notification',
                    icon: payload.icon,
                    tone: payload.tone,
                    meta: payload.meta,
                    metaTone: payload.metaTone,
                    metaEmphasized: payload.metaEmphasized,
                    title: payload.title,
                    text: payload.text,
                    action: {
                        label: payload.ctaLabel,
                        onClick: () => {
                            if (payload.mode === 'detail') return this.openDetail(payload.item);
                            return payload.mode === 'single' && payload.actionUrl
                                ? this.openNotification(payload.item)
                                : this.openDrawer();
                        },
                    },
                });
            } catch (error) {
                if (this.handleIfAuthError(error)) return;
                this.applyBackoff(error);
            }
        },

        // Pages through Sistem until the chosen alert is loaded, so "Lihat rincian" lands on it even past page one.
        async openDetail(item) {
            this.tab = 'all';
            this.module = 'system';
            this.focusId = item?.id ?? null;
            await this.openDrawer();
            const loaded = () => this.items.some((entry) => entry.id === this.focusId);
            while (this.focusId && this.open && !loaded() && this.nextCursor && !this.loadMoreError) {
                const cursor = this.nextCursor;
                await this.loadList({ append: true });
                if (this.nextCursor === cursor) break; // no progress (request skipped or superseded)
            }
        },

        openDrawer() {
            if (!this.enabled) return Promise.resolve();
            this.markActivity();
            this.open = true;
            return this.loadList();
        },

        setTab(nextTab) {
            if (!['all', 'unread'].includes(nextTab) || this.tab === nextTab) return Promise.resolve();
            this.tab = nextTab;
            this.markActivity();
            return this.loadList();
        },

        setModule(nextModule) {
            if (!['all', 'task', 'creative_desk', 'system'].includes(nextModule) || this.module === nextModule) return Promise.resolve();
            this.module = nextModule;
            this.markActivity();
            return this.loadList();
        },

        async loadList({ append = false } = {}) {
            if (!this.enabled) return;
            // A second "Muat lebih banyak" while one runs must not take the token, or the first never clears loadingMore.
            if (append && (!this.nextCursor || this.loadingMore)) return;
            const token = ++listRequestToken;
            const readVersionAtStart = readVersion;

            if (append) {
                this.loadingMore = true;
                this.loadMoreError = '';
            } else {
                this.loadMoreError = '';
                this.nextCursor = null;
                this.listState = 'loading';
            }

            const params = new URLSearchParams({
                filter: this.tab,
                module: this.module,
                per_page: String(PER_PAGE),
            });
            if (append && this.nextCursor) params.set('cursor', this.nextCursor);

            try {
                const res = await httpFn(`/api/notifications?${params.toString()}`);
                if (token !== listRequestToken) return;
                if (readVersion !== readVersionAtStart) {
                    // A read was confirmed while this request ran, so the response may still list it as unread.
                    if (append) this.loadingMore = false;
                    return this.loadList({ append });
                }

                const incoming = Array.isArray(res?.data) ? res.data : [];
                if (append) {
                    const seen = new Set(this.items.map((item) => item.id));
                    this.items = [...this.items, ...incoming.filter((item) => !seen.has(item.id))];
                } else {
                    this.items = incoming;
                }

                this.nextCursor = res?.meta?.next_cursor ?? null;
                this.listState = 'ready';
            } catch (error) {
                if (token !== listRequestToken) return;
                this.handleIfAuthError(error);
                if (append) this.loadMoreError = 'Gagal mengambil notifikasi lama. Coba lagi.';
                else this.listState = 'error';
            } finally {
                if (token === listRequestToken) this.loadingMore = false;
            }
        },

        async openNotification(item) {
            if (!item) return;
            const target = this.items.find((entry) => entry.id === item.id) ?? item;
            const url = safeUrl(target?.data?.action_url, getOrigin());

            if (!target.read_at) {
                const prevReadAt = target.read_at ?? null;
                const optimisticReadAt = new Date(now()).toISOString();

                target.read_at = optimisticReadAt;
                this.unreadCount = Math.max(0, this.unreadCount - 1);
                this.postMessage({
                    type: 'read',
                    id: target.id,
                    unread_count: this.unreadCount,
                    read_at: optimisticReadAt,
                    tabId: this.tabId,
                });

                try {
                    const res = await httpFn(`/api/notifications/${encodeURIComponent(target.id)}/read`, { method: 'PATCH' });
                    readVersion += 1;
                    if (this.tab === 'unread') this.items = this.items.filter((entry) => entry.id !== target.id);
                    if (typeof res?.data?.unread_count === 'number') this.unreadCount = Math.max(0, res.data.unread_count);
                    this.postMessage({
                        type: 'read',
                        confirmed: true,
                        id: target.id,
                        unread_count: this.unreadCount,
                        read_at: optimisticReadAt,
                        tabId: this.tabId,
                    });
                } catch (error) {
                    // Undo only this item's decrement: other reads may have succeeded meanwhile.
                    target.read_at = prevReadAt;
                    this.unreadCount += 1;
                    const authError = this.handleIfAuthError(error);
                    if (!authError) {
                        try {
                            const state = await httpFn('/api/notifications/unread-count');
                            if (typeof state?.data?.unread_count === 'number') this.unreadCount = Math.max(0, state.data.unread_count);
                        } catch {
                            // Keep the local estimate; the next poll corrects it.
                        }
                    }
                    this.postMessage({
                        type: 'read-rollback',
                        id: target.id,
                        unread_count: this.unreadCount,
                        tabId: this.tabId,
                    });
                    if (authError) return;
                }
            }

            if (url) {
                this.open = false;
                navigate(url);
            }
        },

        async markAllRead() {
            if (!this.enabled || this.markAllLoading || this.unreadCount === 0) return;
            this.markAllLoading = true;

            try {
                const res = await httpFn('/api/notifications/read-all', { method: 'POST' });
                const nextUnread = typeof res?.data?.unread_count === 'number' ? Math.max(0, res.data.unread_count) : 0;
                this.applyReadAll(nextUnread);
                this.postMessage({ type: 'read-all', unread_count: nextUnread, tabId: this.tabId });
            } catch (error) {
                if (!this.handleIfAuthError(error)) this.applyBackoff(error);
            } finally {
                this.markAllLoading = false;
            }
        },
    };

    return store;
}

export default createNotificationsStore();
