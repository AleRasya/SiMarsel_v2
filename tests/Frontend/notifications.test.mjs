import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

function createFakeBroadcastHub() {
    const channels = new Map();
    return class FakeBroadcastChannel {
        constructor(name) {
            this.name = name;
            this.onmessage = null;
            this.closed = false;
            if (!channels.has(name)) channels.set(name, new Set());
            channels.get(name).add(this);
        }

        postMessage(data) {
            if (this.closed) return;
            for (const peer of channels.get(this.name) ?? []) {
                if (peer !== this && !peer.closed) {
                    peer.onmessage?.({ data });
                }
            }
        }

        close() {
            this.closed = true;
            channels.get(this.name)?.delete(this);
        }
    };
}

function createFakeDoc(initialStateJson = '{"unread_count":0,"latest_id":null}', sessionUserJson = '{"id":10}', visibilityState = 'visible') {
    const listeners = new Map();
    return {
        visibilityState,
        listeners,
        getElementById(id) {
            if (id === 'notification-state') return { textContent: initialStateJson };
            if (id === 'session-user') return { textContent: sessionUserJson };
            return null;
        },
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, new Set());
            listeners.get(type).add(fn);
        },
        removeEventListener(type, fn) {
            listeners.get(type)?.delete(fn);
        },
        emit(type) {
            for (const fn of listeners.get(type) ?? []) fn();
        },
    };
}

function createFakeWindow(origin = 'http://localhost') {
    const listeners = new Map();
    return {
        location: { origin, assign() {} },
        listeners,
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, new Set());
            listeners.get(type).add(fn);
        },
        removeEventListener(type, fn) {
            listeners.get(type)?.delete(fn);
        },
    };
}

function createFakeTimers() {
    let nextId = 1;
    const timers = new Map();
    return {
        timers,
        setTimeoutFn(fn, delay) {
            const id = nextId++;
            timers.set(id, { fn, delay });
            return id;
        },
        clearTimeoutFn(id) {
            timers.delete(id);
        },
        async runNext() {
            const entry = timers.entries().next().value;
            if (!entry) return false;
            const [id, { fn }] = entry;
            timers.delete(id);
            await fn();
            return true;
        },
    };
}

async function loadNotificationsModule() {
    const context = vm.createContext({
        URL,
        URLSearchParams,
        Intl,
        Date,
        Set,
        Map,
        Math,
        console,
        crypto: globalThis.crypto,
        document: createFakeDoc(),
        window: createFakeWindow(),
        setTimeout,
        clearTimeout,
    });
    const url = new URL('../../resources/js/stores/notifications.js', import.meta.url);
    const mod = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
    const httpStub = new vm.SourceTextModule('export async function http() { return { data: {} }; }', { context, identifier: 'stub:http' });
    const toastStub = new vm.SourceTextModule('export function showToast() {}', { context, identifier: 'stub:toast' });

    await mod.link((specifier) => {
        if (specifier.endsWith('/http') || specifier.endsWith('/http.js')) return httpStub;
        if (specifier.endsWith('/toast') || specifier.endsWith('/toast.js')) return toastStub;
        throw new Error(`Unexpected import: ${specifier}`);
    });
    await mod.evaluate();
    return mod.namespace;
}

function notifItem(id, overrides = {}) {
    return {
        id,
        type: 'task.assigned',
        read_at: null,
        created_at: '2026-12-23T08:00:00+07:00',
        data: {
            schema_version: 1,
            module: 'task',
            severity: 'action',
            title: `Notif ${id}`,
            body: 'Oleh Sari Dewi',
            action_url: '/tasks?task=42',
            actor: { id: 3, name: 'Sari Dewi' },
            subject: {
                type: 'task',
                id: 42,
                label: 'Judul',
                division_name: 'SEO',
                category_name: 'SEO - Artikel',
                platform_name: 'JadiASN',
            },
            ...(overrides.data ?? {}),
        },
        ...overrides,
        ...(overrides.data ? { data: { schema_version: 1, module: 'task', severity: 'action', title: `Notif ${id}`, body: 'Oleh Sari Dewi', action_url: '/tasks?task=42', actor: { id: 3, name: 'Sari Dewi' }, subject: { type: 'task', id: 42, division_name: 'SEO', category_name: 'SEO - Artikel', platform_name: 'JadiASN' }, ...overrides.data } } : {}),
    };
}

test('skips_init_when_state_null', async () => {
    const { createNotificationsStore } = await loadNotificationsModule();
    let bcCreated = 0;
    let timerCalls = 0;
    let httpCalls = 0;
    const doc = createFakeDoc('null');
    const win = createFakeWindow();

    const store = createNotificationsStore({
        doc,
        win,
        BroadcastChannelCtor: class {
            constructor() {
                bcCreated += 1;
            }
        },
        http: async () => {
            httpCalls += 1;
            return { data: {} };
        },
        setTimeoutFn: () => {
            timerCalls += 1;
            return 1;
        },
    });

    store.init();
    assert.equal(store.enabled, false);
    assert.equal(bcCreated, 0);
    assert.equal(timerCalls, 0);
    assert.equal(httpCalls, 0);
    assert.equal(doc.listeners.size, 0);
    assert.equal(win.listeners.size, 0);
});

test('formatBadgeCount formats 0, 5, 99, and >99 as 99+', async () => {
    const { formatBadgeCount } = await loadNotificationsModule();
    assert.equal(formatBadgeCount(0), '');
    assert.equal(formatBadgeCount(-2), '');
    assert.equal(formatBadgeCount(5), '5');
    assert.equal(formatBadgeCount(99), '99');
    assert.equal(formatBadgeCount(100), '99+');
    assert.equal(formatBadgeCount(120), '99+');
});

test('groups_by_wib_day separates 23:59 and 00:01 WIB into Kemarin and Hari ini', async () => {
    const { groupNotificationsByWibDay } = await loadNotificationsModule();
    const now = new Date('2026-12-23T00:05:00+07:00');
    const items = [
        notifItem('a', { created_at: '2026-12-23T00:01:00+07:00' }),
        notifItem('b', { created_at: '2026-12-22T23:59:00+07:00' }),
        notifItem('c', { created_at: '2026-12-20T10:15:00+07:00' }),
    ];

    const groups = groupNotificationsByWibDay(items, now);
    assert.equal(groups.length, 3);
    assert.equal(groups[0].label, 'Hari ini');
    assert.deepEqual(Array.from(groups[0].items, (x) => x.id), ['a']);
    assert.equal(groups[1].label, 'Kemarin');
    assert.deepEqual(Array.from(groups[1].items, (x) => x.id), ['b']);
    assert.equal(groups[2].label, '20 Des 2026');
    assert.deepEqual(Array.from(groups[2].items, (x) => x.id), ['c']);
});

test('meta_line formats module, category, brand, reminder, system, and unknown fallback', async () => {
    const { formatMetaLine, notificationVisual } = await loadNotificationsModule();

    assert.equal(formatMetaLine(notifItem('1')), 'Tasklist · SEO - Artikel · JadiASN');
    assert.equal(
        formatMetaLine(notifItem('2', {
            type: 'task.ready_review',
            data: { module: 'task', subject: { division_name: 'Marketing', category_name: null, platform_name: null } },
        })),
        'Tasklist · Marketing',
    );
    assert.equal(
        formatMetaLine(notifItem('3', {
            type: 'content.qc_requested',
            data: { module: 'creative_desk', subject: { platform_name: 'JadiBUMN' } },
        })),
        'CreativeDesk · JadiBUMN',
    );
    assert.equal(
        formatMetaLine(notifItem('4', {
            type: 'markaz.sync_failed',
            data: { module: 'system', subject: { type: 'markaz' } },
        })),
        'Sistem · Markaz',
    );
    assert.equal(
        formatMetaLine(notifItem('5', {
            type: 'task.deadline_reminder',
            data: { module: 'task' },
        })),
        'Pengingat',
    );
    assert.equal(formatMetaLine(notifItem('6', { type: 'task.unassigned' })), '');
    assert.equal(
        formatMetaLine({ type: 'unknown.event', data: { module: 'other' } }),
        'Notifikasi',
    );
    assert.equal(notificationVisual({ type: 'unknown.event' }).icon, 'bell');

    for (const reminderType of ['task.deadline_reminder', 'task.overdue', 'content.deadline_reminder']) {
        assert.equal(formatMetaLine({ type: reminderType, data: { module: 'task' } }), 'Pengingat');
        assert.equal(notificationVisual({ type: reminderType }).metaTone, 'warning');
    }
    for (const mutedMetaType of [
        'content.deadline_changed',
        'markaz.token_expiring',
        'task.revision_requested',
        'content.revision_requested',
        'markaz.sync_failed',
        'task.assigned',
    ]) {
        assert.equal(notificationVisual({ type: mutedMetaType }).metaTone, 'muted');
    }
});

test('state_loading_empty_error_and_retry handles loading, error, empty per tab, and cursor loadMore', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    let mode = 'error';
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_id":"n2"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        http: async (url) => {
            if (url.startsWith('/api/notifications?')) {
                if (mode === 'error') throw { status: 500, data: {} };
                if (mode === 'empty') return { data: [], meta: { next_cursor: null } };
                if (url.includes('cursor=c1')) {
                    return { data: [notifItem('n1')], meta: { next_cursor: null } };
                }
                return { data: [notifItem('n2')], meta: { next_cursor: 'c1' } };
            }
            return { data: {} };
        },
    });
    t.after(() => store.destroy());
    store.init();

    const loadingPromise = store.openDrawer();
    assert.equal(store.listState, 'loading');
    await loadingPromise;
    assert.equal(store.listState, 'error');

    mode = 'empty';
    await store.loadList();
    assert.equal(store.listState, 'ready');
    assert.equal(store.groups.length, 0);

    await store.setTab('unread');
    assert.equal(store.tab, 'unread');
    assert.equal(store.listState, 'ready');
    assert.equal(store.groups.length, 0);

    mode = 'data';
    await store.setTab('all');
    assert.equal(store.items.map((x) => x.id).join(','), 'n2');
    assert.equal(store.nextCursor, 'c1');
    await store.loadList({ append: true });
    assert.deepEqual(Array.from(store.items, (x) => x.id), ['n2', 'n1']);
    assert.equal(store.nextCursor, null);
});

test('safe_url_blocks_unsafe_and_cross_origin', async () => {
    const { safeUrl } = await loadNotificationsModule();
    const origin = 'https://simarsel.internal';

    assert.equal(safeUrl('/tasks?task=1', origin), '/tasks?task=1');
    assert.equal(safeUrl('/creative-desk/create-konten?content=9', origin), '/creative-desk/create-konten?content=9');
    assert.equal(safeUrl('/markaz', origin), '/markaz');

    for (const unsafe of [
        null,
        undefined,
        '',
        '//evil.tld',
        '/\\evil.tld',
        'https://evil.tld',
        'http://evil.tld/tasks?task=1',
        'https://simarsel.internal/tasks?task=1',
        'javascript:alert(1)',
        '%2F%2Fevil.tld',
        '/%5Cevil.tld',
        '/tasks?task=0',
        '/tasks?task=1#frag',
        '/tasks?task=1&next=//evil.tld',
        '/other/page',
    ]) {
        assert.equal(safeUrl(unsafe, origin), null, `Expected null for ${String(unsafe)}`);
    }
});

test('click_null_url_marks_read_without_navigating', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    const calls = [];
    let navigatedTo = null;
    const item = notifItem('u-1', { type: 'task.unassigned', data: { action_url: null, severity: 'info' } });

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":3,"latest_id":"u-1"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        navigate: (url) => { navigatedTo = url; },
        http: async (url, opts) => {
            calls.push({ url, method: opts?.method ?? 'GET' });
            if (url.endsWith('/read')) return { data: { unread_count: 2 } };
            return { data: [item], meta: { next_cursor: null } };
        },
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();
    await store.openNotification(item);

    assert.equal(store.unreadCount, 2);
    assert.ok(item.read_at);
    assert.equal(navigatedTo, null);
    assert.equal(store.open, true);
    assert.deepEqual(calls.at(-1), { url: '/api/notifications/u-1/read', method: 'PATCH' });
});

test('poll_gate_hidden_idle_and_active checks visibility, 15m idle cutoff, backoff, leader, and stopped', async () => {
    const { shouldPoll, IDLE_CUTOFF_MS } = await loadNotificationsModule();
    const base = { enabled: true, stopped: false, isLeader: true, visibilityState: 'visible', lastActiveAt: 1000, nowMs: 1000 + 60_000, backoffUntil: 0 };

    assert.equal(shouldPoll(base), true);
    assert.equal(shouldPoll({ ...base, visibilityState: 'hidden' }), false);
    assert.equal(shouldPoll({ ...base, nowMs: 1000 + IDLE_CUTOFF_MS + 60_000 }), false);
    assert.equal(shouldPoll({ ...base, backoffUntil: base.nowMs + 10_000 }), false);
    assert.equal(shouldPoll({ ...base, isLeader: false }), false);
    assert.equal(shouldPoll({ ...base, stopped: true }), false);
    assert.equal(shouldPoll({ ...base, enabled: false }), false);
});

test('stops_on_401_403_419 permanently', async () => {
    const { createNotificationsStore } = await loadNotificationsModule();

    for (const status of [401, 403, 419]) {
        let requests = 0;
        const timers = createFakeTimers();
        const store = createNotificationsStore({
            doc: createFakeDoc('{"unread_count":1,"latest_id":"n1"}'),
            win: createFakeWindow(),
            BroadcastChannelCtor: null,
            setTimeoutFn: timers.setTimeoutFn,
            clearTimeoutFn: timers.clearTimeoutFn,
            http: async () => {
                requests += 1;
                throw { status, data: {} };
            },
        });
        store.init();
        await timers.runNext();

        assert.equal(requests, 1, `status ${status} runs once`);
        assert.equal(store.stopped, true, `status ${status} sets stopped=true`);
        assert.equal(store.isLeader, false);
        assert.equal(timers.timers.size, 0, `status ${status} schedules no further polls`);
        await store.poll();
        assert.equal(requests, 1, `status ${status} ignores manual poll once stopped`);
    }
});

test('backs_off_on_429_retry_after with header and >=60s fallback', async () => {
    const { createNotificationsStore, POLL_INTERVAL_MS } = await loadNotificationsModule();
    let currentNow = 10_000;
    let retryHeader = '120';
    const timers = createFakeTimers();

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_id":"n1"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        now: () => currentNow,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        http: async () => {
            throw retryHeader !== null ? { status: 429, data: {}, retryAfter: retryHeader } : { status: 429, data: {} };
        },
    });
    store.init();
    await timers.runNext();

    const [firstScheduled] = [...timers.timers.values()];
    assert.equal(firstScheduled.delay, 120_000);
    assert.equal(store.backoffUntil, 10_000 + 120_000);
    assert.equal(store.canPoll(), false);

    currentNow += 120_000;
    assert.equal(store.canPoll(), true);

    retryHeader = null;
    await timers.runNext();
    const [fallbackScheduled] = [...timers.timers.values()];
    assert.ok(fallbackScheduled.delay >= POLL_INTERVAL_MS);
});

test('broadcast_sync coordinates leadership and read state across tabs', async () => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const FakeBC = createFakeBroadcastHub();
    const timersA = createFakeTimers();
    const timersB = createFakeTimers();
    let tabBCalls = 0;
    const peerEvents = [];

    const tabA = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_id":"n2"}', '{"id":10}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersA.setTimeoutFn,
        clearTimeoutFn: timersA.clearTimeoutFn,
        http: async (url) => {
            if (url.endsWith('/read')) return { data: { unread_count: 1 } };
            if (url.endsWith('/read-all')) return { data: { unread_count: 0 } };
            return { data: {} };
        },
    });

    const tabB = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_id":"n2"}', '{"id":10}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersB.setTimeoutFn,
        clearTimeoutFn: timersB.clearTimeoutFn,
        http: async () => {
            tabBCalls += 1;
            return { data: { unread_count: 2, latest_id: 'n2' } };
        },
    });

    tabA.init();
    assert.equal(tabA.isLeader, true);
    tabB.init();
    assert.equal(tabB.isLeader, true);
    assert.equal(tabA.isLeader, false);
    assert.equal(timersA.timers.size, 0, 'tab A clears poll timer when tab B claims');

    const origHandleBroadcast = tabB.handleBroadcast.bind(tabB);
    tabB.handleBroadcast = (msg) => {
        peerEvents.push(msg);
        return origHandleBroadcast(msg);
    };

    await tabA.openNotification(notifItem('n2'));
    assert.equal(tabA.unreadCount, 1);
    assert.equal(tabB.unreadCount, 1);
    assert.equal(tabBCalls, 0);
    assert.equal(peerEvents.filter((m) => m.type === 'read').length, 1);

    await tabA.markAllRead();
    assert.equal(tabA.unreadCount, 0);
    assert.equal(tabB.unreadCount, 0);
    assert.equal(tabBCalls, 0);
});

test('popup_single_merged_info_only_and_baseline enforces severity=action, grouping, and CTA read+navigate', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    const toasts = [];
    const requests = [];
    let navigated = null;
    let pollStep = 0;

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":0,"latest_id":"n0"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        showToast: (opts) => toasts.push(opts),
        navigate: (url) => { navigated = url; },
        http: async (url, opts) => {
            requests.push({ method: opts?.method ?? 'GET', url });
            if (url === '/api/notifications/unread-count') {
                pollStep += 1;
                if (pollStep === 1) return { data: { unread_count: 1, latest_id: 'n1' } };
                if (pollStep === 2) return { data: { unread_count: 4, latest_id: 'n4' } };
                return { data: { unread_count: 5, latest_id: 'n5' } };
            }
            if (url.startsWith('/api/notifications?')) {
                if (pollStep === 1) {
                    return { data: [notifItem('n1', { data: { title: 'Tugas Baru', action_url: '/tasks?task=77', severity: 'action' } })] };
                }
                if (pollStep === 2) {
                    return {
                        data: [
                            notifItem('n4', { type: 'task.assigned', data: { title: 'Judul Terbaru', severity: 'action' } }),
                            notifItem('n3', { type: 'task.revision_requested', data: { title: 'Revisi', severity: 'action' } }),
                            notifItem('n2', { type: 'task.commented', data: { title: 'Komentar', severity: 'info', action_url: '/tasks?task=10' } }),
                            notifItem('n1'),
                        ],
                    };
                }
                return {
                    data: [
                        notifItem('n5', { type: 'task.approved', data: { title: 'Disetujui', severity: 'info' } }),
                        notifItem('n4'),
                    ],
                };
            }
            if (url === '/api/notifications/n1/read') {
                return { data: { unread_count: 0 } };
            }
            return { data: {} };
        },
    });

    store.init();
    t.after(() => store.destroy());
    assert.equal(toasts.length, 0, 'baseline load triggers 0 popups');

    // Poll 1: 1 action notification -> 1 popup + CTA marks read and navigates
    await store.poll();
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].title, 'Tugas Baru');
    assert.equal(toasts[0].action.label, 'Lihat tugas');
    await toasts[0].action.onClick();
    assert.deepEqual(requests.at(-1), { method: 'PATCH', url: '/api/notifications/n1/read' });
    assert.equal(navigated, '/tasks?task=77');

    // Poll 2: 3 new items (2 action, 1 info) -> merged into "2 notifikasi baru"
    await store.poll();
    assert.equal(toasts.length, 2);
    assert.equal(toasts[1].meta, '2 notifikasi baru');
    assert.equal(toasts[1].title, 'Judul Terbaru');
    assert.equal(toasts[1].text, 'dan 1 notifikasi lainnya.');
    assert.equal(toasts[1].action.label, 'Buka notifikasi');

    // Poll 3: only info -> 0 additional popups
    await store.poll();
    assert.equal(toasts.length, 2);
});

test('popup_only_on_visible_leader_tab_not_follower prevents follower popup and replay', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const FakeBC = createFakeBroadcastHub();
    const timersA = createFakeTimers();
    const timersB = createFakeTimers();
    const docA = createFakeDoc('{"unread_count":0,"latest_id":"n0"}', '{"id":10}', 'visible');
    const docB = createFakeDoc('{"unread_count":0,"latest_id":"n0"}', '{"id":10}', 'visible');
    const toastsA = [];
    const toastsB = [];

    const tabA = createNotificationsStore({
        doc: docA,
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersA.setTimeoutFn,
        clearTimeoutFn: timersA.clearTimeoutFn,
        showToast: (opts) => toastsA.push(opts),
        http: async (url) => {
            if (url === '/api/notifications/unread-count') return { data: { unread_count: 1, latest_id: 'n1' } };
            return { data: [] };
        },
    });
    const tabB = createNotificationsStore({
        doc: docB,
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersB.setTimeoutFn,
        clearTimeoutFn: timersB.clearTimeoutFn,
        showToast: (opts) => toastsB.push(opts),
        http: async (url) => {
            if (url === '/api/notifications/unread-count') return { data: { unread_count: 1, latest_id: 'n1' } };
            if (url.startsWith('/api/notifications?')) return { data: [notifItem('n1')] };
            return { data: {} };
        },
    });

    t.after(() => {
        tabA.destroy();
        tabB.destroy();
    });
    tabA.init();
    tabB.init(); // tab B is now visible leader, tab A is follower
    assert.equal(tabB.isLeader, true);
    assert.equal(tabA.isLeader, false);

    await tabB.poll();
    assert.equal(toastsB.length, 1, 'leader tab shows 1 popup');
    assert.equal(toastsA.length, 0, 'follower tab shows 0 popups');
    assert.equal(tabA.unreadCount, 1);
    assert.equal(tabA.latestId, 'n1');

    // Tab B becomes hidden, Tab A claims leadership -> polling same n1 produces 0 popups
    docB.visibilityState = 'hidden';
    docB.emit('visibilitychange');
    assert.equal(tabA.isLeader, true);
    await tabA.poll();
    assert.equal(toastsA.length, 0, 'new leader must not replay already-synced notification popup');
});

test('xss_payload_rendered_as_text_in_drawer_and_popup blocks HTML injection', async () => {
    const blade = await readFile(new URL('../../resources/views/components/notifications.blade.php', import.meta.url), 'utf8');
    const storeJs = await readFile(new URL('../../resources/js/stores/notifications.js', import.meta.url), 'utf8');

    assert.equal(/x-html|innerHTML|insertAdjacentHTML/.test(blade), false, 'Blade drawer must not use x-html or innerHTML');
    assert.equal(/x-html|innerHTML|insertAdjacentHTML/.test(storeJs), false, 'Notification store must not use innerHTML or insertAdjacentHTML');
    assert.match(blade, /x-text="item\._title"/);
    assert.match(blade, /x-text="item\._body"/);
    assert.match(blade, /x-text="item\._meta"/);

    // Exercise real toast.js DOM creation with XSS payload
    const createdNodes = [];
    const body = {
        tagName: 'BODY',
        children: [],
        isConnected: true,
        appendChild(node) { this.children.push(node); node.parentNode = this; return node; },
        append(...nodes) { nodes.forEach((n) => this.appendChild(n)); },
    };
    const doc = {
        body,
        activeElement: body,
        addEventListener() {},
        removeEventListener() {},
        createElement(tag) {
            let innerHtmlVal = '';
            const node = {
                tagName: tag.toUpperCase(),
                className: '',
                textContent: '',
                children: [],
                attrs: new Map(),
                set innerHTML(val) {
                    innerHtmlVal = String(val);
                    if (this.className && !this.className.includes('toast-icon')) {
                        throw new Error(`innerHTML assigned on non-icon element: ${this.className}`);
                    }
                },
                get innerHTML() { return innerHtmlVal; },
                get isConnected() { return Boolean(this.parentNode); },
                setAttribute(k, v) { this.attrs.set(k, String(v)); },
                appendChild(n) { this.children.push(n); n.parentNode = this; return n; },
                append(...ns) { ns.forEach((n) => this.appendChild(n)); },
                contains(target) { return target === this || this.children.some((c) => c.contains?.(target)); },
                addEventListener() {},
                remove() { this.parentNode = null; },
            };
            createdNodes.push(node);
            return node;
        },
        querySelector() { return null; },
    };

    const toastCtx = vm.createContext({ document: doc, window: {}, setTimeout, clearTimeout });
    const toastUrl = new URL('../../resources/js/components/toast.js', import.meta.url);
    const toastMod = new vm.SourceTextModule(await readFile(toastUrl, 'utf8'), { context: toastCtx, identifier: toastUrl.href });
    const cssStub = new vm.SourceTextModule('', { context: toastCtx, identifier: 'stub:toast.css' });
    await toastMod.link(() => cssStub);
    await toastMod.evaluate();

    const titlePayload = '<img src=x onerror=alert("title")>';
    const labelPayload = '<script>alert("label")</script>';
    const actorPayload = '<svg onload=alert("actor")>';
    const bodyPayload = '<a href=javascript:alert("body")>klik</a>';
    const categoryPayload = '<b onmouseover=alert("cat")>SEO</b>';
    const platformPayload = '<i onclick=alert("plat")>JadiASN</i>';
    const { buildPopupPayload, createNotificationsStore } = await loadNotificationsModule();
    const xssItem = notifItem('xss-1', {
        data: {
            title: titlePayload,
            body: bodyPayload,
            severity: 'action',
            actor: { id: 9, name: actorPayload },
            subject: {
                type: 'task',
                id: 99,
                label: labelPayload,
                category_name: categoryPayload,
                platform_name: platformPayload,
            },
        },
    });
    const popupData = buildPopupPayload([xssItem], 'http://localhost');

    const toastEl = toastMod.namespace.showToast({
        variant: 'notification',
        icon: popupData.icon,
        tone: popupData.tone,
        meta: popupData.meta,
        title: popupData.title,
        text: popupData.text,
        action: { label: titlePayload, onClick() {} },
    });

    assert.equal(createdNodes.some((n) => ['IMG', 'SCRIPT', 'SVG', 'A', 'B', 'I'].includes(n.tagName)), false);
    const bodyEl = toastEl.children[1];
    assert.equal(bodyEl.children[0].textContent, `Tasklist · ${categoryPayload} · ${platformPayload}`);
    assert.equal(bodyEl.children[1].textContent, `${titlePayload}: ${labelPayload}`);
    assert.equal(bodyEl.children[2].textContent, `Oleh ${actorPayload} · ${bodyPayload}`);
    assert.equal(bodyEl.children[3].textContent, titlePayload);

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_id":"xss-1"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        http: async () => ({ data: [xssItem], meta: { next_cursor: null } }),
    });
    store.init();
    await store.openDrawer();
    const decorated = store.groups[0].items[0];
    assert.equal(decorated._meta, `Tasklist · ${categoryPayload} · ${platformPayload}`);
    assert.equal(decorated._title, `${titlePayload}: ${labelPayload}`);
    assert.equal(decorated._body, `Oleh ${actorPayload} · ${bodyPayload}`);
    store.destroy();
});

test('contrast_aa_tokens meets WCAG AA (>=4.5:1) for light and dark notification tokens', async () => {
    const css = await readFile(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
    const toastCss = await readFile(new URL('../../resources/css/components/toast.css', import.meta.url), 'utf8');
    const blade = await readFile(new URL('../../resources/views/components/notifications.blade.php', import.meta.url), 'utf8');
    const sidebar = await readFile(new URL('../../resources/views/components/sidebar.blade.php', import.meta.url), 'utf8');

    const hex = (name, scope = css) => scope.match(new RegExp(`${name}:\\s*(#[0-9a-f]{6})`, 'i'))[1];
    const ratio = (a, b) => {
        const lum = (h) => {
            const rgb = [1, 3, 5].map((i) => {
                const v = parseInt(h.slice(i, i + 2), 16) / 255;
                return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
            });
            return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
        };
        const la = lum(a);
        const lb = lum(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    };

    const darkBlock = css.split('html[data-ck-theme="dark"]')[2];
    // Light tokens
    assert.ok(ratio(hex('--color-muted'), hex('--color-primary-soft')) >= 4.5, 'light muted on unread bg >= 4.5');
    assert.ok(ratio(hex('--color-muted'), hex('--color-canvas')) >= 4.5, 'light muted on canvas >= 4.5');
    assert.ok(ratio(hex('--color-ink'), hex('--color-primary-soft')) >= 4.5, 'light ink on unread bg >= 4.5');
    // Dark tokens
    assert.ok(ratio(hex('--color-muted', darkBlock), hex('--color-primary-soft', darkBlock)) >= 4.5, 'dark muted on unread bg >= 4.5');
    assert.ok(ratio(hex('--color-muted', darkBlock), hex('--color-surface', darkBlock)) >= 4.5, 'dark muted on surface >= 4.5');
    assert.ok(ratio(hex('--color-ink', darkBlock), hex('--color-primary-soft', darkBlock)) >= 4.5, 'dark ink on unread bg >= 4.5');
    // Pengingat amber meta tokens (light and dark across read, unread, hover)
    const metaLight = css.match(/\.notif-meta-warning\s*\{\s*color:\s*(#[0-9a-f]{6})/i)[1];
    const metaDark = css.match(/html\[data-ck-theme="dark"\]\s+\.notif-meta-warning\s*\{\s*color:\s*(#[0-9a-f]{6})/i)[1];
    const toastMetaLight = toastCss.match(/\.toast-meta-warning\s*\{\s*color:\s*(#[0-9a-f]{6})/i)[1];
    const toastMetaDark = toastCss.match(/html\[data-ck-theme="dark"\]\s+\.toast-meta-warning\s*\{\s*color:\s*(#[0-9a-f]{6})/i)[1];
    assert.equal(metaDark.toLowerCase(), '#fcd34d');
    assert.equal(toastMetaDark.toLowerCase(), '#fcd34d');
    for (const bg of ['#ffffff', '#f6f7f7', '#e8eef5', '#dfe8f2']) {
        assert.ok(ratio(metaLight, bg) >= 4.5, `light Pengingat meta ${metaLight} on ${bg} >= 4.5`);
    }
    for (const bg of ['#18212b', '#1e2a38', '#243242']) {
        assert.ok(ratio(metaDark, bg) >= 4.5, `dark Pengingat meta ${metaDark} on ${bg} >= 4.5`);
    }
    assert.ok(ratio(toastMetaLight, '#ffffff') >= 4.5, 'light toast Pengingat meta on white >= 4.5');
    assert.ok(ratio(toastMetaDark, '#18212b') >= 4.5, 'dark toast Pengingat meta on dark surface >= 4.5');
    assert.match(blade, /:class="item\._metaTone === 'warning' \? 'notif-meta-warning' : 'text-muted'"/);
    assert.equal(/notif-meta-warning[^}]*(background|border|padding|radius)/i.test(css), false, 'Pengingat meta stays plain text without pill styles');
    assert.equal(/item\._metaTone === 'warning'[^>]*(rounded-full|bg-amber|border-amber)/.test(blade), false);
    // Red unread counter uses fixed #dc2626 so dark mode --color-red-600 override (#f87171) does not drop contrast
    assert.ok(ratio('#ffffff', '#dc2626') >= 4.5, 'white on #dc2626 badge >= 4.5');
    assert.match(blade, /data-notification-badge="tab"[^>]*bg-\[#dc2626\][^>]*text-white/s);
    assert.match(sidebar, /bg-\[#dc2626\][^"]*text-white/);
});

test('popup_fetches_all_and_ignores_old_unread_when_previous_latest_read', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    let currentNow = 20_000;
    const toasts = [];
    const listUrls = [];
    let throw429OnList = false;

    const items = [
        notifItem('n3', {
            type: 'task.assigned',
            read_at: null,
            data: {
                severity: 'action',
                title: 'Tugas baru ditugaskan',
                body: null,
                action_url: '/tasks?task=77',
                actor: { id: 3, name: 'Sari Dewi' },
                subject: {
                    type: 'task',
                    id: 77,
                    label: 'Panduan CPNS',
                    category_name: 'SEO - Artikel',
                    platform_name: 'JadiASN',
                },
            },
        }),
        notifItem('n2', {
            read_at: '2026-12-23T08:01:00+07:00',
            data: { severity: 'action', title: 'Sudah dibaca' },
        }),
        notifItem('n1', {
            read_at: null,
            data: {
                severity: 'action',
                title: 'Tugas lama',
                subject: { type: 'task', id: 10, label: 'Artikel Lama' },
            },
        }),
    ];

    let pollStep = 0;
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_id":"n2"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        now: () => currentNow,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        showToast: (opts) => toasts.push(opts),
        http: async (url) => {
            if (url === '/api/notifications/unread-count') {
                pollStep += 1;
                if (pollStep === 1) return { data: { unread_count: 2, latest_id: 'n3' } };
                if (pollStep === 2) return { data: { unread_count: 2, latest_id: 'n4' } };
                return { data: { unread_count: 3, latest_id: 'n5' } };
            }
            if (url.startsWith('/api/notifications?')) {
                listUrls.push(url);
                if (throw429OnList) {
                    throw { status: 429, data: {}, retryAfter: '90' };
                }
                const params = new URLSearchParams(url.split('?')[1]);
                const filter = params.get('filter');
                const perPage = Number(params.get('per_page') || 20);
                const filtered = filter === 'unread' ? items.filter((item) => !item.read_at) : items;
                return { data: filtered.slice(0, perPage) };
            }
            return { data: {} };
        },
    });

    t.after(() => store.destroy());
    store.init();

    // Scenario A: previousLatestId (n2) is read, n1 is old unread action, n3 is the single new unread action
    await store.poll();
    assert.equal(listUrls[0], '/api/notifications?filter=all&per_page=10');
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].meta, 'Tasklist · SEO - Artikel · JadiASN');
    assert.equal(toasts[0].title, 'Tugas baru ditugaskan: Panduan CPNS');
    assert.equal(toasts[0].text, 'Oleh Sari Dewi');

    // Scenario B: new latest_id (n4) is already read -> 0 new popups even with old unread action n1
    items.unshift(notifItem('n4', {
        read_at: '2026-12-23T08:05:00+07:00',
        data: { severity: 'action', title: 'Sudah dibaca tab lain' },
    }));
    await store.poll();
    assert.equal(toasts.length, 1);

    // Scenario C: 429 Retry-After on showNewActionPopup sets backoffUntil and schedules next poll
    throw429OnList = true;
    await store.poll();
    assert.equal(store.backoffUntil, currentNow + 90_000);
    const scheduled = [...timers.timers.values()];
    assert.equal(scheduled.at(-1)?.delay, 90_000);
});

test('drawer_and_popup_render_subject_label_and_actor_name', async (t) => {
    const { buildPopupPayload, createNotificationsStore } = await loadNotificationsModule();

    const qcItem = notifItem('c-qc', {
        type: 'content.qc_requested',
        data: {
            module: 'creative_desk',
            severity: 'action',
            title: 'Konten masuk QC',
            body: null,
            action_url: '/creative-desk/create-konten?content=5',
            actor: { id: 4, name: 'Andi' },
            subject: { type: 'content', id: 5, label: 'Video Tips TKD', platform_name: 'JadiBUMN' },
        },
    });
    const revItem = notifItem('t-rev', {
        type: 'task.revision_requested',
        data: {
            module: 'task',
            severity: 'action',
            title: 'Tugas perlu direvisi',
            body: 'Perbarui rujukan bagian 2.',
            action_url: '/tasks?task=8',
            actor: { id: 3, name: 'Sari Dewi' },
            subject: { type: 'task', id: 8, label: 'Tips AKHLAK', category_name: 'SEO - Artikel', platform_name: 'JadiBUMN' },
        },
    });
    const deadlineItem = notifItem('c-dl', {
        type: 'content.deadline_changed',
        data: {
            module: 'creative_desk',
            severity: 'action',
            title: 'Deadline konten berubah',
            body: '2026-12-27: talent berhalangan',
            action_url: '/creative-desk/create-konten?content=9',
            actor: { id: 4, name: 'Andi' },
            subject: { type: 'content', id: 9, label: 'Video Tips TKD', platform_name: 'JadiBUMN' },
        },
    });
    const markazItem = notifItem('m-fail', {
        type: 'markaz.sync_failed',
        data: {
            module: 'system',
            severity: 'action',
            title: 'Sinkronisasi Markaz gagal',
            body: 'Unit JadiASN',
            action_url: '/markaz',
            actor: null,
            subject: { type: 'markaz' },
        },
    });
    const noDupTitleItem = notifItem('t-nodup', {
        type: 'task.assigned',
        data: {
            module: 'task',
            severity: 'action',
            title: 'Tugas baru: Riset Keyword',
            body: null,
            actor: { id: 3, name: 'Sari Dewi' },
            subject: { type: 'task', id: 12, label: 'Riset Keyword', category_name: 'SEO', platform_name: 'JadiASN' },
        },
    });

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":5,"latest_id":"c-qc"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        http: async () => ({
            data: [qcItem, revItem, deadlineItem, markazItem, noDupTitleItem],
            meta: { next_cursor: null },
        }),
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();

    const rows = store.groups.flatMap((g) => g.items);

    assert.equal(rows[0]._meta, 'CreativeDesk · JadiBUMN');
    assert.equal(rows[0]._title, 'Konten masuk QC: Video Tips TKD');
    assert.equal(rows[0]._body, 'Oleh Andi');
    assert.equal(rows[0]._italicBody, false);

    assert.equal(rows[1]._title, 'Tugas perlu direvisi: Tips AKHLAK');
    assert.equal(rows[1]._body, 'Sari Dewi: "Perbarui rujukan bagian 2."');
    assert.equal(rows[1]._italicBody, true);

    assert.equal(rows[2]._title, 'Deadline konten berubah: Video Tips TKD');
    assert.equal(rows[2]._body, 'Oleh Andi · 2026-12-27: talent berhalangan');

    assert.equal(rows[3]._meta, 'Sistem · Markaz');
    assert.equal(rows[3]._title, 'Sinkronisasi Markaz gagal');
    assert.equal(rows[3]._body, 'Unit JadiASN');

    assert.equal(rows[4]._title, 'Tugas baru: Riset Keyword');

    const qcPopup = buildPopupPayload([qcItem], 'http://localhost');
    assert.equal(qcPopup.meta, 'CreativeDesk · JadiBUMN');
    assert.equal(qcPopup.title, 'Konten masuk QC: Video Tips TKD');
    assert.equal(qcPopup.text, 'Oleh Andi');

    const revPopup = buildPopupPayload([revItem], 'http://localhost');
    assert.equal(revPopup.title, 'Tugas perlu direvisi: Tips AKHLAK');
    assert.equal(revPopup.text, 'Sari Dewi: "Perbarui rujukan bagian 2."');

    const dlPopup = buildPopupPayload([deadlineItem], 'http://localhost');
    assert.equal(dlPopup.title, 'Deadline konten berubah: Video Tips TKD');
    assert.equal(dlPopup.text, 'Oleh Andi · 2026-12-27: talent berhalangan');

    const groupedPopup = buildPopupPayload([qcItem, revItem], 'http://localhost');
    assert.equal(groupedPopup.mode, 'grouped');
    assert.equal(groupedPopup.metaTone, 'muted');
    assert.equal(groupedPopup.title, 'Konten masuk QC: Video Tips TKD');

    const reminderItem = notifItem('t-rem', {
        type: 'task.deadline_reminder',
        data: {
            module: 'task',
            severity: 'action',
            title: 'Deadline hari ini: Riset Keyword',
            body: 'Tenggat 23 Des 2026',
            action_url: '/tasks?task=15',
            actor: null,
            subject: { type: 'task', id: 15, label: 'Riset Keyword' },
        },
    });
    const overdueItem = notifItem('t-ovd', {
        type: 'task.overdue',
        data: {
            module: 'task',
            severity: 'action',
            title: 'Tugas melewati deadline',
            action_url: '/tasks?task=16',
        },
    });
    const reminderStore = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":3,"latest_id":"t-rem"}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        http: async () => ({
            data: [reminderItem, overdueItem, deadlineItem, revItem],
            meta: { next_cursor: null },
        }),
    });
    t.after(() => reminderStore.destroy());
    reminderStore.init();
    await reminderStore.openDrawer();
    const reminderRows = reminderStore.groups.flatMap((g) => g.items);

    assert.equal(reminderRows[0]._meta, 'Pengingat');
    assert.equal(reminderRows[0]._metaTone, 'warning');
    assert.equal(reminderRows[1]._meta, 'Pengingat');
    assert.equal(reminderRows[1]._metaTone, 'warning');
    assert.equal(reminderRows[2]._meta, 'CreativeDesk · JadiBUMN');
    assert.equal(reminderRows[2]._metaTone, 'muted');
    assert.equal(reminderRows[3]._tone, 'danger');
    assert.equal(reminderRows[3]._metaTone, 'muted');

    const remPopup = buildPopupPayload([reminderItem], 'http://localhost');
    assert.equal(remPopup.meta, 'Pengingat');
    assert.equal(remPopup.metaTone, 'warning');
    assert.equal(revPopup.metaTone, 'muted');
    assert.equal(dlPopup.metaTone, 'muted');
});
