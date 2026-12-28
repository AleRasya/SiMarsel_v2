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

function createFakeDoc(initialStateJson = '{"unread_count":0,"latest_seq":0}', sessionUserJson = '{"id":10}', visibilityState = 'visible') {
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

// Mirrors NotificationController: seq ordering, filter, severity=action and after_seq.
function createFakeServer(initialItems = []) {
    const server = {
        items: [],
        requests: [],
        listUrls: [],
        failList: null,
        failRead: null,
        nextSeq: 1,
        add(item) {
            server.items.push({ ...item, seq: item.seq ?? server.nextSeq });
            server.nextSeq = Math.max(server.nextSeq, item.seq ?? server.nextSeq) + 1;
        },
        async http(url, opts) {
            server.requests.push({ method: opts?.method ?? 'GET', url });
            const unread = () => server.items.filter((item) => !item.read_at).length;
            if (url === '/api/notifications/unread-count') {
                return { data: { unread_count: unread(), latest_seq: Math.max(0, ...server.items.map((item) => item.seq)) } };
            }
            if (url.endsWith('/read')) {
                if (server.failRead) throw server.failRead;
                const id = decodeURIComponent(url.split('/').at(-2));
                const item = server.items.find((entry) => entry.id === id);
                if (item && !item.read_at) item.read_at = '2026-12-23T09:00:00+07:00';
                return { data: { unread_count: unread() } };
            }
            if (url.startsWith('/api/notifications?')) {
                server.listUrls.push(url);
                if (server.failList) throw server.failList;
                const params = new URLSearchParams(url.split('?')[1]);
                const after = Number(params.get('after_seq') ?? -1);
                const rows = server.items
                    .filter((item) => params.get('filter') !== 'unread' || !item.read_at)
                    .filter((item) => params.get('severity') !== 'action' || item.data?.severity === 'action')
                    .filter((item) => item.seq > after)
                    .sort((a, b) => b.seq - a.seq)
                    .slice(0, Number(params.get('per_page') || 20));
                return { data: rows.map((item) => ({ ...item, data: { ...item.data } })), meta: { next_cursor: null } };
            }
            return { data: {} };
        },
    };
    initialItems.forEach((item) => server.add(item));
    return server;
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
        doc: createFakeDoc('{"unread_count":2,"latest_seq":1}'),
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
        doc: createFakeDoc('{"unread_count":3,"latest_seq":1}'),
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
            doc: createFakeDoc('{"unread_count":1,"latest_seq":1}'),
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
        doc: createFakeDoc('{"unread_count":1,"latest_seq":1}'),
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
        doc: createFakeDoc('{"unread_count":2,"latest_seq":1}', '{"id":10}'),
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
        doc: createFakeDoc('{"unread_count":2,"latest_seq":1}', '{"id":10}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersB.setTimeoutFn,
        clearTimeoutFn: timersB.clearTimeoutFn,
        http: async () => {
            tabBCalls += 1;
            return { data: { unread_count: 2, latest_seq: 2 } };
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
    assert.deepEqual(peerEvents.filter((m) => m.type === 'read').map((m) => Boolean(m.confirmed)), [false, true]);

    await tabA.markAllRead();
    assert.equal(tabA.unreadCount, 0);
    assert.equal(tabB.unreadCount, 0);
    assert.equal(tabBCalls, 0);
});

test('popup_single_merged_info_only_and_baseline enforces severity=action, grouping, and CTA read+navigate', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    const toasts = [];
    let navigated = null;
    const server = createFakeServer([notifItem('n0', { read_at: '2026-12-23T07:00:00+07:00' })]);

    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":0,"latest_seq":1}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        showToast: (opts) => toasts.push(opts),
        navigate: (url) => { navigated = url; },
        http: server.http,
    });

    store.init();
    t.after(() => store.destroy());
    assert.equal(toasts.length, 0, 'baseline load triggers 0 popups');

    // Poll 1: 1 action notification -> 1 popup + CTA marks read and navigates
    server.add(notifItem('n1', { data: { title: 'Tugas Baru', action_url: '/tasks?task=77', severity: 'action' } }));
    await store.poll();
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].title, 'Tugas Baru');
    assert.equal(toasts[0].action.label, 'Lihat tugas');
    await toasts[0].action.onClick();
    assert.deepEqual(server.requests.at(-1), { method: 'PATCH', url: '/api/notifications/n1/read' });
    assert.equal(navigated, '/tasks?task=77');

    // Poll 2: 3 new items (2 action, 1 info) -> merged into "2 notifikasi baru"
    server.add(notifItem('n2', { type: 'task.commented', data: { title: 'Komentar', severity: 'info', action_url: '/tasks?task=10' } }));
    server.add(notifItem('n3', { type: 'task.revision_requested', data: { title: 'Revisi', severity: 'action' } }));
    server.add(notifItem('n4', { type: 'task.assigned', data: { title: 'Judul Terbaru', severity: 'action' } }));
    await store.poll();
    assert.equal(toasts.length, 2);
    assert.equal(toasts[1].meta, '2 notifikasi baru');
    assert.equal(toasts[1].title, 'Judul Terbaru');
    assert.equal(toasts[1].text, 'dan 1 notifikasi lainnya.');
    assert.equal(toasts[1].action.label, 'Buka notifikasi');

    // Poll 3: only info -> 0 additional popups
    server.add(notifItem('n5', { type: 'task.approved', data: { title: 'Disetujui', severity: 'info' } }));
    await store.poll();
    assert.equal(toasts.length, 2);
});

test('popup_only_on_visible_leader_tab_not_follower prevents follower popup and replay', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const FakeBC = createFakeBroadcastHub();
    const timersA = createFakeTimers();
    const timersB = createFakeTimers();
    const docA = createFakeDoc('{"unread_count":0,"latest_seq":0}', '{"id":10}', 'visible');
    const docB = createFakeDoc('{"unread_count":0,"latest_seq":0}', '{"id":10}', 'visible');
    const toastsA = [];
    const toastsB = [];
    const server = createFakeServer([notifItem('n1')]);

    const tabA = createNotificationsStore({
        doc: docA,
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersA.setTimeoutFn,
        clearTimeoutFn: timersA.clearTimeoutFn,
        showToast: (opts) => toastsA.push(opts),
        http: server.http,
    });
    const tabB = createNotificationsStore({
        doc: docB,
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: timersB.setTimeoutFn,
        clearTimeoutFn: timersB.clearTimeoutFn,
        showToast: (opts) => toastsB.push(opts),
        http: server.http,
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
    assert.equal(tabA.latestSeq, 1);
    assert.equal(tabA.popupSeq, 1, 'follower receives the advanced popup marker');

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
        doc: createFakeDoc('{"unread_count":1,"latest_seq":1}'),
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

test('popup_queries_new_unread_actions_after_marker_and_backs_off_on_429', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    let currentNow = 20_000;
    const toasts = [];
    const server = createFakeServer([
        notifItem('n1', { seq: 1, data: { severity: 'action', title: 'Tugas lama', subject: { type: 'task', id: 10, label: 'Artikel Lama' } } }),
        notifItem('n2', { seq: 2, read_at: '2026-12-23T08:01:00+07:00', data: { severity: 'action', title: 'Sudah dibaca' } }),
    ]);
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_seq":2}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        now: () => currentNow,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        showToast: (opts) => toasts.push(opts),
        http: server.http,
    });
    t.after(() => store.destroy());
    store.init();

    // Scenario A: old unread action n1 sits below the marker, n3 is the single new unread action
    server.add(notifItem('n3', {
        type: 'task.assigned',
        data: {
            severity: 'action', title: 'Tugas baru ditugaskan', body: null, action_url: '/tasks?task=77',
            actor: { id: 3, name: 'Sari Dewi' },
            subject: { type: 'task', id: 77, label: 'Panduan CPNS', category_name: 'SEO - Artikel', platform_name: 'JadiASN' },
        },
    }));
    await store.poll();
    assert.equal(server.listUrls[0], '/api/notifications?filter=unread&severity=action&after_seq=2&per_page=30');
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].meta, 'Tasklist · SEO - Artikel · JadiASN');
    assert.equal(toasts[0].title, 'Tugas baru ditugaskan: Panduan CPNS');
    assert.equal(toasts[0].text, 'Oleh Sari Dewi');
    assert.equal(store.popupSeq, 3);

    // Scenario B: the new item n4 is already read -> 0 popups, marker still advances
    server.add(notifItem('n4', { read_at: '2026-12-23T08:05:00+07:00', data: { severity: 'action', title: 'Sudah dibaca tab lain' } }));
    await store.poll();
    assert.equal(toasts.length, 1);
    assert.equal(store.popupSeq, 4);

    // Scenario C: 429 Retry-After on the popup query sets backoffUntil and schedules next poll
    server.add(notifItem('n5'));
    server.failList = { status: 429, data: {}, retryAfter: '90' };
    await store.poll();
    assert.equal(store.backoffUntil, currentNow + 90_000);
    const scheduled = [...timers.timers.values()];
    assert.equal(scheduled.at(-1)?.delay, 90_000);
    assert.equal(store.popupSeq, 4, 'failed popup query keeps the marker');
});

test('popup_retries_failed_detail_fetch_on_next_poll_and_skips_items_read_meanwhile', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const timers = createFakeTimers();
    const toasts = [];
    const server = createFakeServer([]);
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":0,"latest_seq":0}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: timers.setTimeoutFn,
        clearTimeoutFn: timers.clearTimeoutFn,
        showToast: (opts) => toasts.push(opts),
        http: server.http,
    });
    t.after(() => store.destroy());
    store.init();

    // Badge updates right away even though the popup detail fetch fails
    server.add(notifItem('n1', { data: { title: 'Tugas Satu' } }));
    server.failList = { status: 500, data: {} };
    await store.poll();
    assert.equal(store.unreadCount, 1);
    assert.equal(toasts.length, 0);
    assert.equal(store.popupSeq, 0);

    // Next poll retries with the same marker and shows the popup
    server.failList = null;
    await store.poll();
    assert.equal(server.listUrls.at(-1), '/api/notifications?filter=unread&severity=action&after_seq=0&per_page=30');
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].title, 'Tugas Satu');
    assert.equal(store.popupSeq, 1);

    // Fails again, then the item is read in another tab before the retry -> no popup
    server.add(notifItem('n2', { data: { title: 'Tugas Dua' } }));
    server.failList = { status: 500, data: {} };
    await store.poll();
    server.failList = null;
    server.items.find((item) => item.id === 'n2').read_at = '2026-12-23T08:10:00+07:00';
    await store.poll();
    assert.equal(toasts.length, 1);
    assert.equal(store.popupSeq, 2);
});

test('unread_tab_drops_item_after_mark_read_and_keeps_it_when_server_fails', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const server = createFakeServer([
        notifItem('n1', { data: { action_url: null } }),
        notifItem('n2', { data: { action_url: null } }),
    ]);
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_seq":2}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        http: server.http,
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();
    await store.setTab('unread');
    assert.deepEqual(store.items.map((item) => item.id), ['n2', 'n1']);

    await store.openNotification(store.items[0]);
    assert.deepEqual(store.items.map((item) => item.id), ['n1']);
    assert.equal(store.unreadCount, 1);

    server.failRead = { status: 500, data: {} };
    await store.openNotification(store.items[0]);
    assert.deepEqual(store.items.map((item) => item.id), ['n1']);
    assert.equal(store.items[0].read_at, null);
    assert.equal(store.unreadCount, 1);

    // Expired session (419) is a failed save too: roll back before polling stops
    server.failRead = { status: 419, data: {} };
    await store.openNotification(store.items[0]);
    assert.deepEqual(store.items.map((item) => item.id), ['n1']);
    assert.equal(store.items[0].read_at, null);
    assert.equal(store.unreadCount, 1);
    assert.equal(store.stopped, true);

    server.failRead = null;
    await store.setTab('all');
    assert.deepEqual(store.items.map((item) => item.id), ['n2', 'n1']);
    assert.ok(store.items[0].read_at);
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
        doc: createFakeDoc('{"unread_count":5,"latest_seq":1}'),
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
        doc: createFakeDoc('{"unread_count":3,"latest_seq":1}'),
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

test('popup_count_shows_plus_when_more_than_page_size_are_new', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const toasts = [];
    const server = createFakeServer([]);
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":0,"latest_seq":0}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        showToast: (opts) => toasts.push(opts),
        http: async (url, opts) => {
            const res = await server.http(url, opts);
            if (url.includes('severity=action') && server.items.filter((item) => !item.read_at).length > 30) res.meta.next_cursor = 'next';
            return res;
        },
    });
    t.after(() => store.destroy());
    store.init();

    for (let i = 1; i <= 30; i++) server.add(notifItem(`a${i}`));
    await store.poll();
    assert.equal(toasts.at(-1).meta, '30 notifikasi baru');

    for (let i = 1; i <= 31; i++) server.add(notifItem(`b${i}`));
    await store.poll();
    assert.equal(store.unreadCount, 61);
    assert.equal(toasts.at(-1).meta, '30+ notifikasi baru');
    assert.equal(toasts.at(-1).text, 'dan 29+ notifikasi lainnya.');
});

test('confirmed_read_removes_item_from_unread_tab_in_other_tabs_and_failure_keeps_it', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const FakeBC = createFakeBroadcastHub();
    const server = createFakeServer([
        notifItem('n1', { data: { action_url: null } }),
        notifItem('n2', { data: { action_url: null } }),
    ]);
    const make = (visibility) => createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_seq":2}', '{"id":10}', visibility),
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: server.http,
    });
    const tabA = make('visible');
    const tabB = make('hidden');
    t.after(() => {
        tabA.destroy();
        tabB.destroy();
    });
    tabA.init();
    tabB.init();
    await tabA.openDrawer();
    await tabB.openDrawer();
    await tabB.setTab('unread');
    assert.deepEqual(tabB.items.map((item) => item.id), ['n2', 'n1']);

    await tabA.openNotification(tabA.items.find((item) => item.id === 'n2'));
    assert.deepEqual(tabB.items.map((item) => item.id), ['n1']);
    assert.equal(tabB.unreadCount, 1);

    server.failRead = { status: 500, data: {} };
    await tabA.openNotification(tabA.items.find((item) => item.id === 'n1'));
    assert.deepEqual(tabB.items.map((item) => item.id), ['n1']);
    assert.equal(tabB.items[0].read_at, null);
    assert.equal(tabB.unreadCount, 1);
    assert.equal(tabA.unreadCount, 1);
});

test('load_more_pages_survive_unchanged_sync_from_other_tab_and_reload_on_real_change', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const FakeBC = createFakeBroadcastHub();
    const pages = { first: [notifItem('n3'), notifItem('n2')], second: [notifItem('n1')] };
    let listCalls = 0;
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":3,"latest_seq":3}', '{"id":10}', 'hidden'),
        win: createFakeWindow(),
        BroadcastChannelCtor: FakeBC,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => {
            listCalls += 1;
            return url.includes('cursor=')
                ? { data: pages.second, meta: { next_cursor: null } }
                : { data: pages.first, meta: { next_cursor: 'c1' } };
        },
    });
    const peer = new FakeBC('simarsel-notifications:10');
    t.after(() => {
        store.destroy();
        peer.close();
    });
    store.init();
    await store.openDrawer();
    await store.loadList({ append: true });
    assert.deepEqual([...store.items].map((item) => item.id), ['n3', 'n2', 'n1']);
    const callsAfterPaging = listCalls;

    // Leader tab polled and nothing changed: keep the three loaded items.
    peer.postMessage({ type: 'sync', unread_count: 3, latest_seq: 3, popup_seq: 3, tabId: 'leader' });
    await Promise.resolve();
    assert.equal(listCalls, callsAfterPaging);
    assert.deepEqual([...store.items].map((item) => item.id), ['n3', 'n2', 'n1']);

    // A new notification arrived: reload from the first page.
    peer.postMessage({ type: 'sync', unread_count: 4, latest_seq: 4, popup_seq: 3, tabId: 'leader' });
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(listCalls, callsAfterPaging + 1);
});

test('load_more_failure_keeps_list_shows_message_and_allows_retry', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    let failNext = true;
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":3,"latest_seq":3}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => {
            if (!url.includes('cursor=')) return { data: [notifItem('n3'), notifItem('n2')], meta: { next_cursor: 'c1' } };
            if (failNext) {
                failNext = false;
                throw { status: 500, data: {} };
            }
            return { data: [notifItem('n1')], meta: { next_cursor: null } };
        },
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();

    await store.loadList({ append: true });
    assert.equal(store.loadMoreError, 'Gagal mengambil notifikasi lama. Coba lagi.');
    assert.equal(store.listState, 'ready');
    assert.equal(store.nextCursor, 'c1');
    assert.deepEqual([...store.items].map((item) => item.id), ['n3', 'n2']);

    await store.loadList({ append: true });
    assert.equal(store.loadMoreError, '');
    assert.deepEqual([...store.items].map((item) => item.id), ['n3', 'n2', 'n1']);
});

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
}

test('failed read restores only that item and badge follows server count when another read succeeded', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const readA = deferred();
    const readB = deferred();
    const items = [notifItem('b', { data: { action_url: null } }), notifItem('a', { data: { action_url: null } })];
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_seq":2}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => {
            if (url.endsWith('/a/read')) return readA.promise;
            if (url.endsWith('/b/read')) return readB.promise;
            if (url.includes('unread-count')) return { data: { unread_count: 1, latest_seq: 2 } };
            return { data: items.map((item) => ({ ...item })), meta: { next_cursor: null } };
        },
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();
    await store.setTab('unread');

    const openA = store.openNotification(store.items.find((item) => item.id === 'a'));
    const openB = store.openNotification(store.items.find((item) => item.id === 'b'));
    assert.equal(store.unreadCount, 0);

    // B succeeds first (server still has A unread), then A fails.
    readB.resolve({ data: { unread_count: 1 } });
    await openB;
    readA.reject({ status: 500, data: {} });
    await openA;

    assert.equal(store.unreadCount, 1);
    assert.deepEqual([...store.items].map((item) => [item.id, item.read_at]), [['a', null]]);
});

test('stale list response that started before a confirmed read is ignored and the list is refetched', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const staleList = deferred();
    const server = { aRead: false, listCalls: 0 };
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":2,"latest_seq":2}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => {
            if (url.endsWith('/a/read')) {
                server.aRead = true;
                return { data: { unread_count: 1 } };
            }
            server.listCalls += 1;
            const fresh = [notifItem('b', { data: { action_url: null } })];
            if (!server.aRead) fresh.push(notifItem('a', { data: { action_url: null } }));
            if (server.listCalls === 2) return staleList.promise.then(() => ({ data: [notifItem('b'), notifItem('a')], meta: { next_cursor: null } }));
            return { data: fresh, meta: { next_cursor: null } };
        },
    });
    t.after(() => store.destroy());
    store.init();
    await store.setTab('unread');
    store.open = true;

    const refresh = store.loadList();
    await store.openNotification(store.items.find((item) => item.id === 'a'));
    // The refresh that started before the read now answers with A still unread.
    staleList.resolve();
    await refresh;

    assert.deepEqual([...store.items].map((item) => item.id), ['b']);
    assert.equal(server.listCalls, 3);
    assert.equal(store.unreadCount, 1);
});

test('stale unread list response is dropped after another tab confirms a read or mark all read succeeds', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    for (const scenario of ['other-tab-read', 'mark-all-read']) {
        const stale = deferred();
        const server = { readIds: new Set(), allRead: false, listCalls: 0 };
        const FakeBC = createFakeBroadcastHub();
        const store = createNotificationsStore({
            doc: createFakeDoc('{"unread_count":2,"latest_seq":2}', '{"id":10}', 'hidden'),
            win: createFakeWindow(),
            BroadcastChannelCtor: FakeBC,
            setTimeoutFn: () => 0,
            clearTimeoutFn: () => {},
            http: async (url) => {
                if (url.endsWith('/read-all')) {
                    server.allRead = true;
                    return { data: { unread_count: 0 } };
                }
                server.listCalls += 1;
                const unread = server.allRead ? [] : ['b', 'a'].filter((id) => !server.readIds.has(id)).map((id) => notifItem(id));
                if (server.listCalls === 2) {
                    // Started before the read: answers late with both items still unread.
                    return stale.promise.then(() => ({ data: [notifItem('b'), notifItem('a')], meta: { next_cursor: null } }));
                }
                return { data: unread, meta: { next_cursor: null } };
            },
        });
        const peer = new FakeBC('simarsel-notifications:10');
        t.after(() => {
            store.destroy();
            peer.close();
        });
        store.init();
        await store.setTab('unread');
        store.open = true;

        const refresh = store.loadList();
        if (scenario === 'other-tab-read') {
            server.readIds.add('a');
            peer.postMessage({ type: 'read', confirmed: true, id: 'a', unread_count: 1, read_at: '2026-12-28T08:00:00+07:00', tabId: 'other' });
            await Promise.resolve();
            assert.deepEqual([...store.items].map((item) => item.id), ['b'], scenario);
        } else {
            await store.markAllRead();
            assert.deepEqual([...store.items], [], scenario);
        }
        stale.resolve();
        await refresh;
        await new Promise((resolve) => setTimeout(resolve, 0));

        const expected = scenario === 'other-tab-read' ? ['b'] : [];
        assert.deepEqual([...store.items].map((item) => item.id), expected, scenario);
        assert.equal(server.listCalls, 3, scenario);
    }
});

test('overlapping load more calls still clear loadingMore and append the page', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const page2 = deferred();
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":3,"latest_seq":3}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => (url.includes('cursor=')
            ? page2.promise
            : { data: [notifItem('n3'), notifItem('n2')], meta: { next_cursor: 'c1' } }),
    });
    t.after(() => store.destroy());
    store.init();
    await store.openDrawer();

    const first = store.loadList({ append: true });
    await store.loadList({ append: true });
    page2.resolve({ data: [notifItem('n1')], meta: { next_cursor: null } });
    await first;

    assert.equal(store.loadingMore, false);
    assert.deepEqual([...store.items].map((item) => item.id), ['n3', 'n2', 'n1']);
});

function markazFourRangesAlert() {
    const day = (d) => ({ platform_id: 1, platform_name: 'JadiASN', dataset: 'transaction', date_from: `2026-12-${d}`, date_to: `2026-12-${d}` });
    return notifItem('mk4', {
        seq: 9,
        type: 'markaz.sync_failed',
        data: {
            severity: 'action',
            module: 'system',
            title: 'Sinkronisasi Markaz gagal: 4 unit',
            body: 'JadiASN (transaction) 24 Des 2026, JadiASN (transaction) 25 Des 2026, JadiASN (transaction) 26 Des 2026, JadiASN (transaction) 27 Des 2026',
            action_url: '/markaz',
            subject: { type: 'markaz', id: 1, label: 'Sinkronisasi Markaz' },
            units: [day(24), day(25), day(26), day(27)],
        },
    });
}

test('markaz alert with four failed ranges keeps popup short and lists every range in the panel', async (t) => {
    const { buildPopupPayload, createNotificationsStore } = await loadNotificationsModule();
    const alert = markazFourRangesAlert();

    const popup = buildPopupPayload([alert], 'http://localhost');
    assert.equal(popup.mode, 'detail');
    assert.equal(popup.ctaLabel, 'Lihat rincian');
    assert.equal(popup.text, 'JadiASN (transaction) 24 Des 2026 dan 3 unit lainnya');

    const urls = [];
    const toasts = [];
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_seq":9}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        showToast: (opts) => toasts.push(opts),
        http: async (url) => {
            urls.push(url);
            return { data: [alert], meta: { next_cursor: null } };
        },
    });
    t.after(() => store.destroy());
    store.init();
    await store.showNewActionPopup();
    assert.equal(toasts.length, 1);
    assert.equal(toasts[0].action.label, 'Lihat rincian');

    await toasts[0].action.onClick();
    assert.equal(store.open, true);
    assert.equal(store.module, 'system');
    assert.equal(store.focusId, 'mk4');
    assert.match(urls.at(-1), /module=system/);
    const row = store.groups.flatMap((group) => group.items).find((item) => item.id === 'mk4');
    assert.deepEqual([...row._units], [
        'JadiASN (transaction) 24 Des 2026',
        'JadiASN (transaction) 25 Des 2026',
        'JadiASN (transaction) 26 Des 2026',
        'JadiASN (transaction) 27 Des 2026',
    ]);
});

test('lihat rincian pages through Sistem until the chosen alert on page two is loaded', async (t) => {
    const { createNotificationsStore } = await loadNotificationsModule();
    const alert = markazFourRangesAlert();
    const urls = [];
    const store = createNotificationsStore({
        doc: createFakeDoc('{"unread_count":1,"latest_seq":9}'),
        win: createFakeWindow(),
        BroadcastChannelCtor: null,
        setTimeoutFn: () => 0,
        clearTimeoutFn: () => {},
        http: async (url) => {
            urls.push(url);
            if (url.includes('cursor=c2')) return { data: [alert], meta: { next_cursor: 'c3' } };
            if (url.includes('cursor=c3')) return { data: [notifItem('old', { type: 'markaz.token_expiring' })], meta: { next_cursor: null } };
            return { data: [notifItem('newer', { type: 'markaz.token_expiring' })], meta: { next_cursor: 'c2' } };
        },
    });
    t.after(() => store.destroy());
    store.init();

    await store.openDetail(alert);

    assert.deepEqual([...store.items].map((item) => item.id), ['newer', 'mk4']);
    assert.equal(store.focusId, 'mk4');
    assert.equal(urls.filter((url) => url.includes('cursor=')).length, 1);
    assert.ok(urls.every((url) => url.includes('module=system')));
});
