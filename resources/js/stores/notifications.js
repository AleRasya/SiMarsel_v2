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

const VISUAL_MAP = {
    'task.assigned': { icon: 'user-plus', tone: 'primary', ctaLabel: 'Lihat tugas', italicBody: false },
    'task.unassigned': { icon: 'user-minus', tone: 'muted', ctaLabel: 'Buka', italicBody: false },
    'task.ready_review': { icon: 'clipboard', tone: 'primary', ctaLabel: 'Lihat tugas', italicBody: false },
    'task.revision_requested': { icon: 'pencil', tone: 'danger', ctaLabel: 'Lihat revisi', italicBody: true },
    'task.approved': { icon: 'check', tone: 'success', ctaLabel: 'Lihat tugas', italicBody: false },
    'task.commented': { icon: 'message', tone: 'muted', ctaLabel: 'Lihat komentar', italicBody: true },
    'task.deadline_reminder': { icon: 'clock', tone: 'warning', ctaLabel: 'Lihat tugas', italicBody: false },
    'task.overdue': { icon: 'clock', tone: 'warning', ctaLabel: 'Lihat tugas', italicBody: false },
    'content.assigned': { icon: 'user-plus', tone: 'primary', ctaLabel: 'Lihat konten', italicBody: false },
    'content.qc_requested': { icon: 'video', tone: 'info', ctaLabel: 'Lihat konten', italicBody: false },
    'content.revision_requested': { icon: 'pencil', tone: 'danger', ctaLabel: 'Lihat revisi', italicBody: true },
    'content.ready_to_post': { icon: 'check', tone: 'success', ctaLabel: 'Lihat konten', italicBody: false },
    'content.deadline_changed': { icon: 'clock', tone: 'warning', ctaLabel: 'Lihat konten', italicBody: false },
    'content.deadline_reminder': { icon: 'clock', tone: 'warning', ctaLabel: 'Lihat konten', italicBody: false },
    'markaz.sync_failed': { icon: 'alert', tone: 'danger', ctaLabel: 'Buka Markaz', italicBody: false },
    'markaz.token_expiring': { icon: 'alert', tone: 'warning', ctaLabel: 'Buka Markaz', italicBody: false },
};

const FALLBACK_VISUAL = { icon: 'bell', tone: 'primary', ctaLabel: 'Buka', italicBody: false };

const SHORT_ACTION_LABELS = {
    'task.assigned': 'penugasan baru',
    'task.ready_review': 'siap direview',
    'task.revision_requested': 'revisi diminta',
    'content.assigned': 'penugasan konten',
    'content.qc_requested': 'konten masuk QC',
    'content.revision_requested': 'revisi konten',
    'content.deadline_changed': 'jadwal upload diubah',
    'markaz.sync_failed': 'sinkronisasi Markaz gagal',
    'markaz.token_expiring': 'token Markaz hampir habis',
};

function readJsonScript(doc, id) {
    try {
        const raw = doc?.getElementById?.(id)?.textContent;
        if (!raw) return null;
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

export function readInitialState(doc = globalThis.document) {
    const parsed = readJsonScript(doc, 'notification-state');
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return null;
    return parsed;
}

export function readAccountId(doc = globalThis.document) {
    const parsed = readJsonScript(doc, 'session-user');
    return parsed?.id ?? null;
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

export function wibDateKey(isoString) {
    const date = isoString instanceof Date ? isoString : new Date(isoString);
    if (Number.isNaN(date.getTime())) return '';
    return wibParts(date).dateKey;
}

export function groupNotificationsByWibDay(items, now = new Date()) {
    const list = Array.isArray(items) ? items : [];
    const todayKey = wibParts(now instanceof Date ? now : new Date(now)).dateKey;
    const yesterdayKey = previousWibDateKey(todayKey);
    const groups = [];
    const byKey = new Map();

    for (const item of list) {
        const rawDate = item?.created_at ?? item?.raw?.created_at;
        const date = rawDate ? new Date(rawDate) : null;
        const valid = date && !Number.isNaN(date.getTime());
        const key = valid ? wibParts(date).dateKey : 'unknown';

        let label = 'Lainnya';
        if (key === todayKey) label = 'Hari ini';
        else if (key === yesterdayKey) label = 'Kemarin';
        else if (valid) label = WIB_DATE_LABEL_FORMATTER.format(date);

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

export function formatNotificationTime(isoString, now = new Date()) {
    if (!isoString) return '';
    const date = new Date(isoString);
    if (Number.isNaN(date.getTime())) return '';

    const refNow = now instanceof Date ? now : new Date(now);
    const itemWib = wibParts(date);
    const todayKey = wibParts(refNow).dateKey;
    const yesterdayKey = previousWibDateKey(todayKey);

    if (itemWib.dateKey === todayKey) {
        const diffMs = refNow.getTime() - date.getTime();
        if (diffMs >= 0 && diffMs < 60_000) return 'Baru saja';
        if (diffMs >= 60_000 && diffMs < 3_600_000) return `${Math.floor(diffMs / 60_000)} mnt lalu`;
        if (diffMs >= 3_600_000 && diffMs < 6 * 3_600_000) return `${Math.floor(diffMs / 3_600_000)} jam lalu`;
        return itemWib.time;
    }

    if (itemWib.dateKey === yesterdayKey) {
        return `Kemarin ${itemWib.time}`;
    }

    return `${WIB_DATE_LABEL_FORMATTER.format(date)}, ${itemWib.time}`;
}

export function formatMetaLine(notification) {
    const type = String(notification?.type ?? '');
    const data = notification?.data ?? {};
    const moduleName = data.module ?? '';
    const subject = data.subject ?? {};

    if (REMINDER_TYPES.has(type)) {
        return 'Pengingat';
    }

    if (type === 'task.unassigned') {
        return '';
    }

    if (moduleName === 'system' || type.startsWith('markaz.')) {
        return type.startsWith('markaz.') || subject.type === 'markaz' ? 'Sistem · Markaz' : 'Sistem';
    }

    if (moduleName === 'creative_desk' || type.startsWith('content.')) {
        return ['CreativeDesk', subject.platform_name].filter(Boolean).join(' · ');
    }

    if (moduleName === 'task' || type.startsWith('task.')) {
        const scope = subject.category_name || subject.division_name;
        return ['Tasklist', scope, subject.platform_name].filter(Boolean).join(' · ');
    }

    return 'Notifikasi';
}

export function notificationVisual(notification) {
    const type = String(notification?.type ?? '');
    return Object.hasOwn(VISUAL_MAP, type) ? VISUAL_MAP[type] : FALLBACK_VISUAL;
}

function formatTitleText(notification, fallback = '') {
    const title = String(notification?.data?.title ?? '').trim();
    const label = String(notification?.data?.subject?.label ?? '').trim();
    if (!title && !label) return fallback;
    if (!title) return label;
    if (!label || title.toLowerCase().includes(label.toLowerCase())) return title;
    return title.endsWith(':') ? `${title} ${label}` : `${title}: ${label}`;
}

function formatBodyText(notification) {
    const type = String(notification?.type ?? '');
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

export function extractNewItems(items, previousLatestId) {
    if (!Array.isArray(items) || items.length === 0) return [];
    if (!previousLatestId) return items;

    const result = [];
    for (const item of items) {
        if (item?.id === previousLatestId) break;
        result.push(item);
    }
    return result;
}

export function buildPopupPayload(newItems, origin = globalThis.location?.origin ?? 'http://localhost') {
    const actionItems = (Array.isArray(newItems) ? newItems : [])
        .filter((item) => !item?.read_at && item?.data?.severity === 'action');
    if (actionItems.length === 0) return null;

    if (actionItems.length === 1) {
        const item = actionItems[0];
        const visual = notificationVisual(item);
        const actionUrl = safeUrl(item?.data?.action_url, origin);
        return {
            mode: 'single',
            item,
            icon: visual.icon,
            tone: visual.tone,
            meta: formatMetaLine(item),
            metaEmphasized: false,
            title: formatTitleText(item, 'Notifikasi baru'),
            text: formatBodyText(item),
            ctaLabel: actionUrl ? visual.ctaLabel : 'Buka notifikasi',
            actionUrl,
        };
    }

    const latest = actionItems[0];
    const restCount = actionItems.length - 1;
    const summaryLabels = [...new Set(
        actionItems
            .slice(1, 3)
            .map((entry) => (Object.hasOwn(SHORT_ACTION_LABELS, entry?.type) ? SHORT_ACTION_LABELS[entry.type] : null))
            .filter(Boolean),
    )];

    return {
        mode: 'grouped',
        count: actionItems.length,
        item: latest,
        icon: 'bell',
        tone: 'primary',
        meta: `${actionItems.length} notifikasi baru`,
        metaEmphasized: true,
        title: formatTitleText(latest, 'Notifikasi baru'),
        text: summaryLabels.length > 0
            ? `dan ${restCount} lainnya: ${summaryLabels.join(', ')}.`
            : `dan ${restCount} notifikasi lainnya.`,
        ctaLabel: 'Buka notifikasi',
        actionUrl: null,
    };
}

function createTabId() {
    if (typeof globalThis.crypto?.randomUUID === 'function') {
        return globalThis.crypto.randomUUID();
    }
    return `tab-${Math.random().toString(36).slice(2)}-${Date.now()}`;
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
    const getOrigin = () => deps.origin ?? win?.location?.origin ?? globalThis.location?.origin ?? 'http://localhost';

    let pollTimerId = null;
    let channel = null;
    let initialized = false;
    let listRequestToken = 0;
    let activityHandler = null;
    let visibilityHandler = null;
    let unloadHandler = null;

    const store = {
        enabled: false,
        open: false,
        unreadCount: 0,
        latestId: null,
        tab: 'all',
        module: 'all',
        items: [],
        nextCursor: null,
        listState: 'idle',
        listError: '',
        loadingMore: false,
        markAllLoading: false,
        stopped: false,
        isLeader: false,
        backoffUntil: 0,
        lastActiveAt: now(),
        lastPollAt: 0,
        accountId: null,
        tabId: deps.tabId ?? createTabId(),

        get badgeLabel() {
            return formatBadgeCount(this.unreadCount);
        },

        get groups() {
            const origin = getOrigin();
            const currentNow = new Date(now());
            const decorated = this.items.map((item) => {
                const visual = notificationVisual(item);
                const url = safeUrl(item?.data?.action_url, origin);
                return {
                    id: item.id,
                    created_at: item.created_at,
                    read_at: item.read_at,
                    raw: item,
                    _meta: formatMetaLine(item),
                    _title: formatTitleText(item),
                    _body: formatBodyText(item),
                    _timeLabel: formatNotificationTime(item?.created_at, currentNow),
                    _icon: visual.icon,
                    _tone: visual.tone,
                    _italicBody: visual.italicBody && Boolean(String(item?.data?.body ?? '').trim()),
                    _safeUrl: url,
                    _clickable: !item.read_at || Boolean(url),
                };
            });

            return groupNotificationsByWibDay(decorated, currentNow);
        },

        origin() {
            return getOrigin();
        },

        now() {
            return now();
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

        handleAuthFailure(status) {
            this.stopPolling();
            this.postMessage({ type: 'stop', status, tabId: this.tabId });
        },

        stopPolling() {
            this.stopped = true;
            this.isLeader = false;
            this.clearPollTimer();
        },

        init() {
            if (initialized) return;
            initialized = true;

            const state = 'initialState' in deps ? deps.initialState : readInitialState(doc);
            if (!state) {
                this.enabled = false;
                return;
            }

            this.enabled = true;
            this.unreadCount = Math.max(0, Number(state.unread_count) || 0);
            this.latestId = state.latest_id ?? null;
            this.accountId = 'accountId' in deps ? deps.accountId : readAccountId(doc);
            this.lastActiveAt = now();

            activityHandler = () => this.markActivity();
            for (const eventName of ['pointerdown', 'keydown', 'wheel']) {
                win?.addEventListener?.(eventName, activityHandler, { passive: true });
            }

            visibilityHandler = () => {
                if (!this.enabled || this.stopped) return;
                if (doc?.visibilityState === 'visible') {
                    this.markActivity();
                    if (!this.isLeader) {
                        this.claimLeadership();
                    } else {
                        this.scheduleNextPoll();
                    }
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
                if (doc?.visibilityState === 'visible') {
                    this.claimLeadership();
                }
            } else {
                this.isLeader = true;
                if (doc?.visibilityState === 'visible') {
                    this.scheduleNextPoll();
                }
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

        handleBroadcast(message) {
            if (!message || message.tabId === this.tabId) return;

            if (message.type === 'claim') {
                this.isLeader = false;
                this.clearPollTimer();
                return;
            }

            if (message.type === 'resign') {
                if (this.enabled && !this.stopped && doc?.visibilityState === 'visible') {
                    this.claimLeadership();
                }
                return;
            }

            if (message.type === 'sync') {
                if (typeof message.unread_count === 'number') {
                    this.unreadCount = Math.max(0, message.unread_count);
                }
                if ('latest_id' in message) {
                    this.latestId = message.latest_id ?? null;
                }
                if (this.open) {
                    this.loadList();
                }
                return;
            }

            if (message.type === 'read') {
                if (typeof message.unread_count === 'number') {
                    this.unreadCount = Math.max(0, message.unread_count);
                }
                if (message.id) {
                    const target = this.items.find((item) => item.id === message.id);
                    if (target && !target.read_at) {
                        target.read_at = message.read_at ?? new Date(now()).toISOString();
                    }
                }
                return;
            }

            if (message.type === 'read-rollback') {
                if (typeof message.unread_count === 'number') {
                    this.unreadCount = Math.max(0, message.unread_count);
                }
                if (message.id) {
                    const target = this.items.find((item) => item.id === message.id);
                    if (target) target.read_at = null;
                }
                return;
            }

            if (message.type === 'read-all') {
                this.unreadCount = 0;
                const readAt = new Date(now()).toISOString();
                if (this.tab === 'unread') {
                    this.items = [];
                    this.nextCursor = null;
                } else {
                    this.items.forEach((item) => {
                        if (!item.read_at) item.read_at = readAt;
                    });
                }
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

            const prevLatestId = this.latestId;
            const prevUnreadCount = this.unreadCount;
            this.lastPollAt = now();

            try {
                const res = await httpFn('/api/notifications/unread-count');
                if (this.stopped) return;

                const nextUnread = Math.max(0, Number(res?.data?.unread_count) || 0);
                const nextLatestId = res?.data?.latest_id ?? null;

                this.unreadCount = nextUnread;
                this.latestId = nextLatestId;

                this.postMessage({
                    type: 'sync',
                    unread_count: nextUnread,
                    latest_id: nextLatestId,
                    tabId: this.tabId,
                });

                if (this.open && (nextLatestId !== prevLatestId || nextUnread !== prevUnreadCount)) {
                    this.loadList();
                }

                if (nextLatestId && nextLatestId !== prevLatestId && this.isLeader && doc?.visibilityState === 'visible') {
                    await this.showNewActionPopup(prevLatestId);
                }

                this.scheduleNextPoll();
            } catch (error) {
                if ([401, 403, 419].includes(error?.status)) {
                    this.handleAuthFailure(error.status);
                    return;
                }

                if (error?.status === 429) {
                    const delayMs = parseRetryAfterMs(error?.retryAfter ?? error?.data?.retry_after, now());
                    this.backoffUntil = now() + delayMs;
                    this.scheduleNextPoll(delayMs);
                    return;
                }

                this.scheduleNextPoll();
            }
        },

        async showNewActionPopup(previousLatestId) {
            try {
                const res = await httpFn('/api/notifications?filter=all&per_page=10');
                if (this.stopped || !this.isLeader || doc?.visibilityState !== 'visible') return;

                const freshItems = extractNewItems(res?.data, previousLatestId);
                const payload = buildPopupPayload(freshItems, getOrigin());
                if (!payload) return;

                showToastFn({
                    variant: 'notification',
                    duration: POPUP_DURATION_MS,
                    dismissOnEscape: true,
                    replaceKey: 'notification',
                    icon: payload.icon,
                    tone: payload.tone,
                    meta: payload.meta,
                    metaEmphasized: payload.metaEmphasized,
                    title: payload.title,
                    text: payload.text,
                    action: {
                        label: payload.ctaLabel,
                        onClick: () => {
                            if (payload.mode === 'single' && payload.actionUrl) {
                                return this.openNotification(payload.item);
                            }
                            return this.openDrawer();
                        },
                    },
                });
            } catch (error) {
                if ([401, 403, 419].includes(error?.status)) {
                    this.handleAuthFailure(error.status);
                    return;
                }
                if (error?.status === 429) {
                    const delayMs = parseRetryAfterMs(error?.retryAfter ?? error?.data?.retry_after, now());
                    this.backoffUntil = now() + delayMs;
                    this.scheduleNextPoll(delayMs);
                }
            }
        },

        openDrawer() {
            if (!this.enabled) return Promise.resolve();
            this.markActivity();
            this.open = true;
            return this.loadList();
        },

        close() {
            this.open = false;
        },

        toggle() {
            if (this.open) this.close();
            else return this.openDrawer();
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

        retry() {
            return this.loadList();
        },

        async loadList({ append = false } = {}) {
            if (!this.enabled) return;
            const token = ++listRequestToken;

            if (append) {
                if (!this.nextCursor || this.loadingMore) return;
                this.loadingMore = true;
            } else {
                this.nextCursor = null;
                this.listState = 'loading';
                this.listError = '';
            }

            const params = new URLSearchParams({
                filter: this.tab,
                module: this.module,
                per_page: String(PER_PAGE),
            });
            if (append && this.nextCursor) {
                params.set('cursor', this.nextCursor);
            }

            try {
                const res = await httpFn(`/api/notifications?${params.toString()}`);
                if (token !== listRequestToken) return;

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

                if ([401, 403, 419].includes(error?.status)) {
                    this.handleAuthFailure(error.status);
                }

                if (!append) {
                    this.listState = 'error';
                    this.listError = 'Periksa koneksi lalu coba lagi.';
                }
            } finally {
                if (token === listRequestToken) {
                    this.loadingMore = false;
                }
            }
        },

        loadMore() {
            return this.loadList({ append: true });
        },

        async openNotification(item) {
            if (!item) return;
            const target = this.items.find((entry) => entry.id === item.id) ?? item;
            const url = safeUrl(target?.data?.action_url, getOrigin());

            if (!target.read_at) {
                const prevReadAt = target.read_at ?? null;
                const prevUnread = this.unreadCount;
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
                    if (typeof res?.data?.unread_count === 'number') {
                        this.unreadCount = Math.max(0, res.data.unread_count);
                        this.postMessage({
                            type: 'read',
                            id: target.id,
                            unread_count: this.unreadCount,
                            read_at: optimisticReadAt,
                            tabId: this.tabId,
                        });
                    }
                } catch (error) {
                    if ([401, 403, 419].includes(error?.status)) {
                        this.handleAuthFailure(error.status);
                        return;
                    }
                    target.read_at = prevReadAt;
                    this.unreadCount = prevUnread;
                    this.postMessage({
                        type: 'read-rollback',
                        id: target.id,
                        unread_count: prevUnread,
                        tabId: this.tabId,
                    });
                }
            }

            if (url) {
                this.close();
                navigate(url);
            }
        },

        async markAllRead() {
            if (!this.enabled || this.markAllLoading || this.unreadCount === 0) return;
            this.markAllLoading = true;

            try {
                const res = await httpFn('/api/notifications/read-all', { method: 'POST' });
                const nextUnread = typeof res?.data?.unread_count === 'number' ? Math.max(0, res.data.unread_count) : 0;
                this.unreadCount = nextUnread;
                const readAt = new Date(now()).toISOString();

                if (this.tab === 'unread') {
                    this.items = [];
                    this.nextCursor = null;
                } else {
                    this.items.forEach((item) => {
                        if (!item.read_at) item.read_at = readAt;
                    });
                }

                this.postMessage({ type: 'read-all', unread_count: nextUnread, tabId: this.tabId });
            } catch (error) {
                if ([401, 403, 419].includes(error?.status)) {
                    this.handleAuthFailure(error.status);
                    return;
                }
                if (error?.status === 429) {
                    const delayMs = parseRetryAfterMs(error?.retryAfter ?? error?.data?.retry_after, now());
                    this.backoffUntil = now() + delayMs;
                    this.scheduleNextPoll(delayMs);
                }
            } finally {
                this.markAllLoading = false;
            }
        },
    };

    return store;
}

export default createNotificationsStore();
