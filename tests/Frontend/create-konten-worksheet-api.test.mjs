import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

globalThis.document = {
    querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
};

const { buildWorksheetQuery, mapWorksheetContent, mapWorksheetFilterOptions, describeCreateKontenError } = await import(
    '../../resources/js/pages/create-konten/api.js'
);
const { parseWorksheetDeepLink } = await import('../../resources/js/pages/create-konten/deeplink.js');
const { presetForPeriod } = await import('../../resources/js/pages/create-konten/state.js');
const { buildCreatePayload, buildUpdatePayload, contentToForm, createEmptyForm, resolvePeriod, validateContentForm } = await import(
    '../../resources/js/pages/create-konten/state.js'
);

async function loadCreateKontenModule(fetchImpl, windowExtra = {}) {
    const root = new URL('../../resources/js/pages/create-konten/', import.meta.url);
    const context = vm.createContext({
        URL,
        URLSearchParams,
        Intl,
        Date,
        structuredClone,
        setTimeout,
        clearTimeout,
        document: {
            querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
        },
        window: {
            localStorage: { getItem: () => null },
            addEventListener: () => {},
            ...windowExtra,
        },
        fetch: fetchImpl,
    });
    const cache = new Map();

    async function load(url) {
        if (cache.has(url.href)) return cache.get(url.href);
        const mod = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
        cache.set(url.href, mod);
        return mod;
    }

    async function loadToastStub() {
        const key = 'stub:toast';
        if (cache.has(key)) return cache.get(key);
        const mod = new vm.SourceTextModule('export function showToast() {}', { context, identifier: key });
        cache.set(key, mod);
        return mod;
    }

    const entry = await load(new URL('index.js', root));
    await entry.link((specifier, referencing) => {
        if (specifier.endsWith('/toast') || specifier.endsWith('/toast.js')) {
            return loadToastStub();
        }
        const resolved = specifier.endsWith('.js') ? specifier : `${specifier}.js`;
        return load(new URL(resolved, referencing.identifier));
    });
    await entry.evaluate();
    return entry.namespace;
}


const json = (status, body) => ({ ok: status < 400, status, json: async () => body });
const SARI = { id: 201, fullname: 'Sari Creative', username: 'sari', is_active: true, division_id: 1, division: { id: 1, name: 'Creative' } };

// A Supervisor of Marketing: every action allowed (ContentPolicy).
const FULL_ABILITIES = { manage: true, update: true, update_talent: true, update_result_link: true, change_production_status: true, production_status_targets: null };

function apiItem(id, overrides = {}) {
    return {
        id, type: 'Video', type_no: id, platform_id: 1, platform: { id: 1, slug: 'jadiasn', name: 'JADIASN' }, title: `Konten ${id}`, priority: 'priority:2', created_date: '2026-12-01',
        upload_date: '2026-12-20', production_status: 'creative:2', talent_status: 'Menunggu', talent_name: null,
        pic_account_id: 201, pic_division_id: 1, link: null, link_at: null, notes: null, archived: false, sheet: { concept: 'x' },
        marketing_user_id: 202, marketing_label: 'Nadia Marketing', abilities: FULL_ABILITIES,
        ...overrides,
    };
}

function createBackend({ total = 25 } = {}) {
    const state = {
        reqs: [],
        summaryFail: null,
        summary: { total: 25, by_type: { Video: 20, Carousel: 3, Singlepost: 2 }, in_progress: 18, revision: 4, posted: 3, overdue: 6, no_deadline: 5 },
        listFail: null,
        failCreate: null,
        failTalent: false,
        created: null,
        platforms: [
            { id: 1, slug: 'jadiasn', name: 'JADIASN' },
            { id: 2, slug: 'jadisekdin', name: 'JADISEKDIN' },
            { id: 3, slug: 'psikoteskerja', name: 'PSIKOTESKERJA' },
        ],
    };
    const fetchImpl = async (url, options = {}) => {
        const method = options.method ?? 'GET';
        const body = options.body ? JSON.parse(options.body) : null;
        state.reqs.push({ url, method, body });
        if (url === '/api/creative-desk/pic-candidates') return json(200, { data: [SARI] });
        if (url === '/api/platforms') return json(200, { data: state.platforms });
        if (url === '/api/creative-desk/dashboard/filters') {
            return json(200, { data: {
                apps: [{ id: 'app:1', label: 'Instagram', archived: false }, { id: 'app:9', label: 'Lama', archived: true }],
                statuses: [{ id: 'creative:1', label: 'Script', semantic: 'Script', sort: 1 }, { id: 'creative:5', label: 'Revisi', semantic: 'Revision', sort: 2 }],
                divisions: [{ id: 1, name: 'Creative' }], pics: [SARI],
                talents: [{ id: 'talentName:7', label: 'Talent Baru', sort: 0, archived: false }],
                talent_statuses: [{ id: 'talent:1', label: 'Menunggu', semantic: 'Menunggu', sort: 0, archived: false }],
            } });
        }
        if (url.startsWith('/api/creative-desk/contents/summary?')) {
            if (state.summaryFail) return json(state.summaryFail, { message: 'Gagal' });
            return json(200, { data: state.summary });
        }
        if (url.startsWith('/api/creative-desk/contents?')) {
            if (state.listFail) return json(state.listFail, { message: 'Gagal' });
            const page = Number(new URL(url, 'http://x').searchParams.get('page'));
            const first = (page - 1) * 10 + 1;
            const count = Math.max(0, Math.min(10, total - first + 1));
            return json(200, { data: Array.from({ length: count }, (_, i) => apiItem(first + i)), meta: { current_page: page, per_page: 10, total, last_page: Math.max(1, Math.ceil(total / 10)), can_manage: true } });
        }
        if (url === '/api/creative-desk/contents' && method === 'POST') {
            if (state.failCreate) return json(422, state.failCreate);
            const platform = state.platforms.find((p) => p.id === Number(body.platform_id)) ?? null;
            state.created = apiItem(99, { title: body.title, type: body.type, platform_id: Number(body.platform_id), platform, talent_status: body.type === 'Video' ? 'Menunggu' : null, production_status: 'creative:1' });
            return json(201, { data: { ...state.created, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+\/talent(-status)?$/.test(url)) {
            if (state.failTalent) return json(422, { message: 'Talent ditolak', errors: { talent_name: ['Talent ditolak'] } });
            Object.assign(state.created, body.talent_name !== undefined ? { talent_name: body.talent_name } : { talent_status: body.talent_status });
            return json(200, { data: { ...state.created, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+$/.test(url) && method === 'PATCH') {
            const nextPlatformId = body.platform_id !== undefined ? Number(body.platform_id) : 1;
            const nextPlatform = state.platforms.find((p) => p.id === nextPlatformId) ?? null;
            return json(200, { data: { ...apiItem(1), ...body, platform_id: nextPlatformId, platform: nextPlatform, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+$/.test(url)) {
            return json(200, { data: { ...apiItem(1), assignment_history: [], production_status_history: [] } });
        }
        return json(404, { message: 'not found' });
    };
    return { state, fetchImpl };
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 20));

test('the Deadline filter is sent as the backend deadline category, overdue only with the end of the period', () => {
    const base = { productionStatus: 'all', editorId: 'all', divisionId: 'all', app: 'all', type: 'all' };
    const period = { month: '2026-12', dateFrom: '2026-12-01', dateTo: '2026-12-31' };

    const overdue = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'overdue' }, period }));
    assert.equal(overdue.get('deadline'), 'overdue');
    assert.equal(overdue.get('date_to'), '2026-12-31');
    assert.equal(overdue.has('date_from'), false);
    assert.equal(overdue.has('month'), false);

    const today = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'today' }, period }));
    assert.equal(today.get('deadline'), 'due_today');
    assert.equal(today.get('month'), '2026-12');

    const upcoming = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'upcoming' }, period }));
    assert.equal(upcoming.get('deadline'), 'upcoming');

    // "Belum ditetapkan" is a backend category too; its period stays the normal one (created_date on the backend).
    const none = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'none' }, period }));
    assert.equal(none.get('deadline'), 'none');
    assert.equal(none.get('month'), '2026-12');

    const all = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'all' }, period }));
    assert.equal(all.has('deadline'), false);
    assert.equal(all.get('month'), '2026-12');
});

test('buildWorksheetQuery sends the trimmed title search and skips a blank one', () => {
    const base = { productionStatus: 'all', editorId: 'all', divisionId: 'all', app: 'all', type: 'all', deadline: 'all' };

    const searched = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, search: '  promo natal ' }, period: { month: '2026-12' } }));
    assert.equal(searched.get('search'), 'promo natal');

    for (const search of ['', '   ', undefined]) {
        const query = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, search }, period: { month: '2026-12' } }));
        assert.equal(query.has('search'), false);
    }
});

test('createKonten reloads from the backend for the Deadline filter and the title search and does not filter the page again', async () => {
    const { state, fetchImpl } = createBackend({ total: 25 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();

    state.reqs.length = 0;
    vm1.selectFilter('deadline', 'overdue');
    await flush();
    const call = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(call.url), /deadline=overdue/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length, 'the answer of the backend is not narrowed again');

    state.reqs.length = 0;
    vm1.selectFilter('deadline', 'none');
    await flush();
    const none = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(none.url), /deadline=none/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length);

    state.reqs.length = 0;
    vm1.filters.search = 'promo';
    vm1.searchContents();
    await flush();
    assert.equal(vm1.page, 1, 'a search goes back to page 1');
    const searched = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(searched.url), /search=promo/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length, 'the backend result is not narrowed again by the title');
});

test('buildWorksheetQuery follows the SAV-3 filter contract and skips "all"', () => {
    const query = new URLSearchParams(buildWorksheetQuery({
        filters: { app: 1, type: 'Video', productionStatus: 'all', editorId: '201', divisionId: 'all' },
        period: { month: '2026-12' }, page: 2, perPage: 10,
    }));
    assert.equal(query.get('month'), '2026-12');
    assert.deepEqual(query.getAll('platform_ids[]'), ['1']);
    assert.equal(query.has('apps[]'), false);
    assert.deepEqual(query.getAll('types[]'), ['Video']);
    assert.deepEqual(query.getAll('pic_ids[]'), ['201']);
    assert.equal(query.has('statuses[]'), false);
    assert.equal(query.has('division_ids[]'), false);
    assert.equal(query.get('page'), '2');
    assert.equal(query.get('per_page'), '10');

    const range = new URLSearchParams(buildWorksheetQuery({ period: { dateFrom: '2026-12-01', dateTo: '2026-12-07' } }));
    assert.equal(range.get('date_from'), '2026-12-01');
    assert.equal(range.get('date_to'), '2026-12-07');
    assert.equal(range.has('month'), false);

    const platformQuery = new URLSearchParams(buildWorksheetQuery({
        filters: { app: 3, type: 'all', productionStatus: 'all', editorId: 'all', divisionId: 'all' },
    }));
    assert.deepEqual(platformQuery.getAll('platform_ids[]'), ['3']);
    assert.equal(platformQuery.has('apps[]'), false);
});

test('resolvePeriod builds month and range periods in WIB', () => {
    assert.deepEqual([resolvePeriod('this_month', '2026-12-10').month, resolvePeriod('this_month', '2026-12-10').dateTo], ['2026-12', '2026-12-31']);
    assert.equal(resolvePeriod('last_month', '2026-01-10').month, '2025-12');
    assert.equal(resolvePeriod('7d', '2026-12-10').dateFrom, '2026-12-04');
    const today = resolvePeriod('today', '2026-12-10');
    assert.equal(today.month, null);
    assert.equal(today.dateFrom, today.dateTo);
    const custom = resolvePeriod('custom', '2026-12-10', { dateFrom: '2026-11-03', dateTo: '2026-11-09' });
    assert.equal(custom.badge, '3-9 Nov 2026');
});

test('mapWorksheetContent maps the API item to the UI shape', () => {
    const item = mapWorksheetContent(apiItem(7, { type: 'Carousel', type_no: 7, link_at: '2026-12-08T09:00:00+07:00' }), '2026-12-10');
    assert.equal(item.code, '#C-007');
    assert.equal(item.platform_id, 1);
    assert.equal(item.platform.name, 'JADIASN');
    assert.equal(item.editor_account_id, 201);
    assert.equal(item.pic_division_id, 1);
    assert.equal(item.is_fixture, false);
    assert.equal(item.deadline_state, 'upcoming');
    assert.equal(mapWorksheetContent(apiItem(8, { pic_account_id: null, upload_date: null }), '2026-12-10').editor_account_id, null);
});

test('mapWorksheetFilterOptions keeps active options and remembers archived status labels', () => {
    const mapped = mapWorksheetFilterOptions({
        statuses: [
            { id: 'creative:5', label: 'Revisi', semantic: 'Revision', sort: 2, archived: false },
            { id: 'creative:1', label: 'Script', semantic: 'Script', sort: 1, archived: false },
            { id: 'creative:99', label: 'Status Lama', semantic: 'Editing', sort: 9, archived: true },
        ],
        divisions: [{ id: 1, name: 'Creative' }], pics: [SARI],
    });
    assert.deepEqual(mapped.productionStatuses.map((st) => [st.id, st.semantic]), [['creative:1', 'neutral'], ['creative:5', 'danger']]);
    assert.equal(mapped.labels.productionStatuses['creative:99'], 'Status Lama');
    assert.equal(mapped.editors[0].id, 201);
});

test('createKonten loads the list from the backend with pagination and the default month', async () => {
    const { state, fetchImpl } = createBackend({ total: 25 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    assert.equal(vm1.uiState, 'loading');
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'success');
    assert.equal(vm1.contents.length, 10);
    assert.equal(vm1.summary.total, 25);
    assert.equal(vm1.totalPages, 3);
    assert.equal(vm1.contents[0].is_fixture, false);
    const listCall = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(listCall.url, /month=\d{4}-\d{2}/);

    vm1.goToPage(3);
    await flush();
    assert.equal(vm1.page, 3);
    assert.equal(vm1.contents.length, 5);

    state.reqs.length = 0;
    vm1.selectFilter('app', 1);
    await flush();
    assert.equal(vm1.page, 1, 'a filter change goes back to page 1');
    assert.match(decodeURIComponent(state.reqs[0].url), /platform_ids\[\]=1/);
    assert.match(state.reqs[0].url, /page=1/);
});

test('createKonten list: empty, error with retry, and stale answers are ignored', async () => {
    const { state, fetchImpl } = createBackend({ total: 0 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'success');
    assert.equal(vm1.contents.length, 0);
    assert.equal(vm1.worksheetFiltered, false);

    state.listFail = 500;
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'error');
    assert.ok(vm1.listError.length > 0);
    state.listFail = null;
    vm1.retryLoad();
    await flush();
    assert.equal(vm1.uiState, 'success');

    // A slow older response must not overwrite the newer one.
    let release;
    const slow = new Promise((resolve) => { release = resolve; });
    const { createKonten: make } = await loadCreateKontenModule(async (url, options) => {
        if (url.includes('platform_ids')) return json(200, { data: [apiItem(1)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1 } });
        await slow;
        return json(200, { data: [apiItem(2)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1 } });
    });
    const vm2 = make();
    const first = vm2.loadContents();
    vm2.filters.app = 1;
    const second = vm2.loadContents();
    await second;
    release();
    await first;
    assert.equal(vm2.contents[0].id, 1);
});

test('buildCreatePayload and validation: PIC required, no dedicated-endpoint fields', () => {
    const form = createEmptyForm('Video');
    form.platform_id = 1;
    form.title = '  Judul  ';
    assert.ok(validateContentForm(form).editor_account_id);
    form.editor_account_id = 201;
    const payload = buildCreatePayload(form, 1);
    assert.equal(payload.platform_id, 1);
    assert.equal(payload.title, 'Judul');
    assert.equal(payload.pic_account_id, 201);
    assert.equal(payload.pic_division_id, 1);
    for (const key of ['talent_name', 'talent_status', 'link', 'production_status', 'upload_date']) {
        assert.equal(key in payload, false, `${key} must not be sent to POST /contents`);
    }
    assert.deepEqual(Object.keys(payload.sheet).sort(), ['caption_instagram', 'caption_tiktok', 'concept', 'stages']);
    form.upload_date = '2026-12-20';
    assert.equal(buildCreatePayload(form, 1).upload_date, '2026-12-20');
});

test('buildUpdatePayload sends only changed Worksheet fields, or nothing', () => {
    const content = mapWorksheetContent(apiItem(1, { sheet: { concept: 'x', stages: [], caption_tiktok: '', caption_instagram: '' } }), '2026-12-10');
    const form = contentToForm(content);
    assert.equal(buildUpdatePayload(form, content), null);
    form.title = 'Judul baru';
    assert.deepEqual(buildUpdatePayload(form, content), { title: 'Judul baru' });
    form.video.concept = 'konsep baru';
    assert.deepEqual(Object.keys(buildUpdatePayload(form, content)).sort(), ['sheet', 'title']);
});

test('createKonten create flow: POST, then Talent through dedicated endpoints, then Detail', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];

    vm1.options.apps = [{ id: 1, slug: 'jadiasn', name: 'JADIASN', label: 'JADIASN' }];
    vm1.openCreate('Video');
    vm1.form.platform_id = 1;
    vm1.form.title = 'Konten Baru';
    vm1.form.editor_account_id = 201;
    vm1.form.marketing_user_id = 202;
    vm1.form.talent_name = 'talentName:2';
    vm1.form.talent_status = 'talent:3';
    state.reqs.length = 0;
    await vm1.submitForm();

    assert.deepEqual(state.reqs.map((r) => [r.method, r.url.replace(/\d+/g, 'N')]), [
        ['POST', '/api/creative-desk/contents'],
        ['PATCH', '/api/creative-desk/contents/N/talent'],
        ['PATCH', '/api/creative-desk/contents/N/talent-status'],
    ]);
    assert.equal(vm1.view, 'detail');
    assert.equal(vm1.selectedContent.talent_name, 'talentName:2');
    assert.equal(vm1.selectedContent.talent_status, 'talent:3');
    assert.equal(vm1.selectedContent.is_fixture, false);
    assert.equal(vm1.summary.total, 4);
});

test('createKonten create flow: validation errors from the backend stay on the form, Talent failure keeps the content', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];

    vm1.options.apps = [{ id: 1, slug: 'jadiasn', name: 'JADIASN', label: 'JADIASN' }];
    vm1.openCreate('Video');
    vm1.form.platform_id = 1;
    vm1.form.title = 'Judul';
    vm1.form.editor_account_id = 201;
    vm1.form.marketing_user_id = 202;
    state.failCreate = { message: 'Invalid', errors: { title: ['Judul sudah dipakai.'], pic_account_id: ['PIC tidak valid.'] } };
    await vm1.submitForm();
    assert.equal(vm1.view, 'form');
    assert.equal(vm1.saving, false);
    assert.equal(vm1.formErrors.title, 'Judul sudah dipakai.');

    state.failCreate = null;
    state.failTalent = true;
    vm1.form.talent_name = 'talentName:2';
    await vm1.submitForm();
    assert.equal(vm1.view, 'detail', 'the content exists even though Talent failed');
    assert.equal(vm1.selectedContent.talent_name ?? null, null);
});

test('createKonten edit flow: PATCH sends only changed fields and the response replaces local values', async () => {
    const { state, fetchImpl } = createBackend({ total: 2 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];
    vm1.openEdit(vm1.contents[0]);
    await flush();
    vm1.form.title = 'Judul diubah';
    state.reqs.length = 0;
    await vm1.submitForm();
    const patches = state.reqs.filter((r) => r.method === 'PATCH');
    assert.equal(patches.length, 1);
    assert.deepEqual(patches[0].body, { title: 'Judul diubah' });
    assert.equal(vm1.contents.find((c) => c.id === 1).title, 'Judul diubah');
});

test('describeCreateKontenError maps Worksheet field errors', () => {
    const info = describeCreateKontenError({ status: 422, data: { message: 'x', errors: { title: ['Judul wajib.'], 'sheet.stages.0.script': ['Terlalu panjang.'] } } }, 'fallback');
    assert.equal(info.fields.title, 'Judul wajib.');
    assert.equal(info.fields.sheet, 'Terlalu panjang.');
});

const MASTER = { platforms: new Set(['1', '2']), statuses: new Set(['creative:1', 'creative:5']), divisions: new Set(['1']), pics: new Set(['201']) };

test('parseWorksheetDeepLink reads the SAV-33 contract and maps due_today to the Worksheet filter', () => {
    const parsed = parseWorksheetDeepLink('?deadline=due_today&date_from=2026-12-02&date_to=2026-12-04&platform_ids[]=1&types[]=Video&statuses[]=creative:5&division_ids[]=1&pic_ids[]=201', MASTER);
    assert.equal(parsed.recognized, true);
    assert.deepEqual(parsed.filters, { app: 1, type: 'Video', productionStatus: 'creative:5', divisionId: '1', editorId: '201', deadline: 'today' });
    assert.deepEqual(parsed.period, { dateFrom: '2026-12-02', dateTo: '2026-12-04' });
    assert.deepEqual(parsed.ignored, []);
});

test('parseWorksheetDeepLink: Overdue may send date_to alone, other cases may not', () => {
    const overdue = parseWorksheetDeepLink('?deadline=overdue&date_to=2026-11-30');
    assert.deepEqual(overdue.period, { dateFrom: null, dateTo: '2026-11-30' });
    assert.deepEqual(overdue.ignored, []);

    const upcoming = parseWorksheetDeepLink('?deadline=upcoming&date_to=2026-11-30');
    assert.equal(upcoming.period, null);
    assert.ok(upcoming.ignored.includes('date_to'));

    assert.equal(parseWorksheetDeepLink('?date_from=2026-12-10&date_to=2026-12-01').period, null, 'reversed range is dropped');
    assert.equal(parseWorksheetDeepLink('?date_from=2026-02-31&date_to=2026-03-02').period, null, 'impossible date is dropped');
});

test('parseWorksheetDeepLink drops invalid, unknown and conflicting values without failing', () => {
    const parsed = parseWorksheetDeepLink('?platform_ids[]=JadiASN&platform_ids[]=1&platform_ids[]=99&types[]=video&types[]=Carousel&pic_ids[]=abc&pic_ids[]=201&deadline=soon&queue_group=qc&pic_metric=weird&editor_ids[]=3&utm=1', MASTER);
    assert.equal(parsed.filters.app, 1, 'label and unknown ids are dropped');
    assert.equal(parsed.filters.type, 'Carousel', 'types are case sensitive');
    assert.equal(parsed.filters.editorId, '201');
    assert.equal(parsed.filters.deadline, undefined);
    assert.equal(parsed.queueGroup, 'qc', 'an invalid deadline does not block queue_group');
    assert.equal(parsed.picMetric, null);
    for (const name of ['platform_ids[]', 'types[]', 'pic_ids[]', 'deadline', 'pic_metric']) assert.ok(parsed.ignored.includes(name), name);
    assert.equal(parsed.ignored.includes('editor_ids[]'), false, 'legacy/unknown keys are simply not read');

    const both = parseWorksheetDeepLink('?deadline=overdue&date_to=2026-11-30&queue_group=qc');
    assert.equal(both.queueGroup, null, 'the API accepts one of deadline or queue_group');
    assert.equal(both.filters.deadline, 'overdue');

    const monthAndRange = parseWorksheetDeepLink('?month=2026-12&date_from=2026-12-01&date_to=2026-12-05');
    assert.deepEqual(monthAndRange.period, { month: '2026-12' });
    assert.equal(parseWorksheetDeepLink('?foo=bar').recognized, false);
    assert.equal(parseWorksheetDeepLink('?month=2026-13').recognized, true);
    assert.equal(parseWorksheetDeepLink('?month=2026-13').period, null);
});

test('parseWorksheetDeepLink keeps several ids as a list', () => {
    const parsed = parseWorksheetDeepLink('?platform_ids[]=1&platform_ids[]=2&platform_ids[]=1&types[]=Video&types[]=Carousel');
    assert.deepEqual(parsed.filters.app, [1, 2]);
    assert.deepEqual(parsed.filters.type, ['Video', 'Carousel']);
});

test('presetForPeriod recognises presets, and keeps an open-ended range as custom', () => {
    assert.equal(presetForPeriod({ month: '2026-12' }, '2026-12-10').preset, 'this_month');
    assert.equal(presetForPeriod({ month: '2026-11' }, '2026-12-10').preset, 'last_month');
    assert.equal(presetForPeriod({ dateFrom: '2026-12-10', dateTo: '2026-12-10' }, '2026-12-10').preset, 'today');
    assert.equal(presetForPeriod({ dateFrom: '2026-12-04', dateTo: '2026-12-10' }, '2026-12-10').preset, '7d');
    assert.deepEqual(presetForPeriod({ dateFrom: null, dateTo: '2026-11-30' }, '2026-12-10'), { preset: 'custom', custom: { dateFrom: null, dateTo: '2026-11-30' } });
    assert.equal(presetForPeriod({ month: '2026-05' }, '2026-12-10').custom.dateTo, '2026-05-31');
});

test('buildWorksheetQuery sends lists, queue_group and pic_metric; queue_group yields to deadline', () => {
    const query = new URLSearchParams(buildWorksheetQuery({
        filters: { app: [1, 2], type: 'Video', deadline: 'all' },
        period: { month: '2026-12' }, link: { queueGroup: 'qc', picMetric: 'assigned' },
    }));
    assert.deepEqual(query.getAll('platform_ids[]'), ['1', '2']);
    assert.equal(query.get('queue_group'), 'qc');
    // The API rejects pic_metric together with queue_group or deadline (422), so it is never sent with them.
    assert.equal(query.has('pic_metric'), false);
    const metric = new URLSearchParams(buildWorksheetQuery({ filters: { deadline: 'all' }, period: { month: '2026-12' }, link: { picMetric: 'completed' } }));
    assert.equal(metric.get('pic_metric'), 'completed');

    const withDeadline = new URLSearchParams(buildWorksheetQuery({ filters: { deadline: 'overdue' }, period: { dateTo: '2026-11-30' }, link: { queueGroup: 'qc' } }));
    assert.equal(withDeadline.get('deadline'), 'overdue');
    assert.equal(withDeadline.has('queue_group'), false);
    assert.equal(withDeadline.get('date_to'), '2026-11-30');
    assert.equal(withDeadline.has('date_from'), false);
});

function deepLinkWindow(search) {
    const state = { search, pathname: '/creative-desk/create-konten', replaced: [] };
    return {
        state,
        extra: {
            location: { get search() { return state.search; }, pathname: state.pathname },
            history: { state: null, replaceState: (_s, _t, url) => { state.replaced.push(url); state.search = url.includes('?') ? `?${url.split('?')[1]}` : ''; } },
        },
    };
}

test('createKonten opens from a Dashboard deadline deep-link: filters, period, request and URL', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?deadline=overdue&date_to=2026-11-30&platform_ids[]=1&types[]=Video&platform_ids[]=77');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();

    const listUrl = decodeURIComponent(state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?')).url);
    assert.match(listUrl, /deadline=overdue/);
    assert.match(listUrl, /date_to=2026-11-30/);
    assert.doesNotMatch(listUrl, /date_from/);
    assert.match(listUrl, /platform_ids\[\]=1/);
    assert.doesNotMatch(listUrl, /platform_ids\[\]=77/, 'ids unknown to the master data never reach the API');
    assert.equal(vm1.filters.deadline, 'overdue');
    assert.equal(vm1.filters.type, 'Video');
    assert.equal(vm1.periodPreset, 'custom');
    assert.equal(vm1.activePeriod.badge, 's/d 30 Nov 2026');
    assert.match(vm1.deepLinkNotice, /platform_ids\[\]/);
    assert.equal(vm1.uiState, 'success');
    assert.match(win.state.search, /deadline=overdue/, 'the URL keeps the context for a refresh');
    assert.doesNotMatch(win.state.search, /platform_ids.*77/);
});

test('createKonten deep-link: chips, changing a filter, and Reset restore the default view and URL', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?queue_group=revision&pic_ids[]=201&division_ids[]=1&month=2026-12');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    assert.deepEqual(Array.from(vm1.deepLinkChips, (c) => c.key), ['queueGroup']);
    assert.equal(vm1.editorFilterLabel.length > 0, true);
    let list = decodeURIComponent(state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).at(-1).url);
    assert.match(list, /queue_group=revision/);
    assert.match(list, /pic_ids\[\]=201/);
    assert.match(list, /division_ids\[\]=1/);

    // The user can still change filters; choosing a Deadline replaces queue_group (the API takes one of them).
    vm1.selectFilter('deadline', 'upcoming');
    await flush();
    assert.equal(vm1.queueGroup, null);
    list = decodeURIComponent(state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).at(-1).url);
    assert.match(list, /deadline=upcoming/);
    assert.doesNotMatch(list, /queue_group/);
    assert.match(win.state.search, /deadline=upcoming/);

    vm1.clearDeepLinkChip('picMetric');
    await flush();
    assert.equal(vm1.picMetric, null);

    vm1.resetFilters();
    await flush();
    assert.equal(vm1.deepLinkChips.length, 0);
    assert.equal(vm1.deepLinkNotice, '');
    assert.equal(win.state.search, '', 'Reset leaves a clean URL');
    list = decodeURIComponent(state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).at(-1).url);
    assert.doesNotMatch(list, /pic_ids|division_ids|queue_group|pic_metric|deadline/);
});

test('createKonten without deep-link parameters keeps the URL untouched and loads the default month', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?utm_source=x');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    assert.equal(win.state.replaced.length, 0);
    assert.match(state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?')).url, /month=\d{4}-\d{2}/);
    assert.equal(vm1.deepLinkChips.length, 0);
});

test('createKonten deep-link with only invalid parameters still opens the list and says what was ignored', async () => {
    const { fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?types[]=podcast&deadline=later&month=oops');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    assert.equal(vm1.uiState, 'success');
    assert.match(vm1.deepLinkNotice, /types\[\]/);
    assert.match(vm1.deepLinkNotice, /deadline/);
    assert.equal(win.state.search, '', 'ignored parameters are removed from the URL');
});

test('createKonten deep-link: a Deadline without a period sends no assumed month; picking a period ends that', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?deadline=upcoming');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    const lists = () => state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).map((r) => decodeURIComponent(r.url));
    assert.match(lists().at(-1), /deadline=upcoming/);
    assert.doesNotMatch(lists().at(-1), /month=|date_from|date_to/);
    assert.equal(vm1.activePeriod.badge, 'Semua periode');
    assert.doesNotMatch(win.state.search, /month|date_/);

    // Another filter keeps the category range; refreshing reads the same URL.
    vm1.setTypeFilter('Video');
    await flush();
    assert.doesNotMatch(lists().at(-1), /month=/);

    vm1.selectPeriodPreset('last_month');
    await flush();
    assert.match(lists().at(-1), /month=\d{4}-\d{2}/);
    assert.notEqual(vm1.activePeriod.badge, 'Semua periode');

    vm1.resetFilters();
    await flush();
    assert.match(lists().at(-1), /month=\d{4}-\d{2}/);
    assert.equal(win.state.search, '');
});

test('createKonten deep-link: a queue_group without a period uses the default month like the API', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?queue_group=qc');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    const url = decodeURIComponent(state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?')).url);
    assert.match(url, /queue_group=qc/);
    assert.match(url, /month=\d{4}-\d{2}/);
});

test('deep-link: pic_metric is dropped when combined with deadline or queue_group, and selecting a Deadline clears it', async () => {
    for (const q of ['?pic_metric=assigned&deadline=overdue&date_to=2026-12-10', '?pic_metric=completed&queue_group=qc&month=2026-12']) {
        const parsed = parseWorksheetDeepLink(q);
        assert.equal(parsed.picMetric, null, q);
        assert.ok(parsed.ignored.includes('pic_metric'), q);
    }
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?pic_metric=assigned&pic_ids[]=201&division_ids[]=1&month=2026-12');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    const lists = () => state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).map((r) => decodeURIComponent(r.url));
    assert.match(lists().at(-1), /pic_metric=assigned/);
    vm1.selectFilter('deadline', 'upcoming');
    await flush();
    assert.doesNotMatch(lists().at(-1), /pic_metric/);
    assert.equal(vm1.picMetric, null);
});

test('deep-link: a Contribution row keeps PIC and division ids the filter master does not list (inactive PIC)', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?pic_metric=assigned&pic_ids[]=999&division_ids[]=88&month=2026-12');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();
    const url = decodeURIComponent(state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).at(-1).url);
    assert.match(url, /pic_ids\[\]=999/);
    assert.match(url, /division_ids\[\]=88/);
    assert.equal(vm1.deepLinkNotice, '');
    assert.equal(vm1.editorFilterLabel, 'PIC #999');
    assert.match(decodeURIComponent(win.state.search), /pic_ids\[\]=999/);

    // Without a contribution metric the master still protects the list from an unknown id (422).
    const plain = parseWorksheetDeepLink('?pic_ids[]=999&month=2026-12', { pics: new Set(['201']) });
    assert.deepEqual(plain.ignored, ['pic_ids[]']);
    const clash = parseWorksheetDeepLink('?pic_ids[]=999&pic_metric=assigned&deadline=overdue', { pics: new Set(['201']) });
    assert.ok(clash.ignored.includes('pic_ids[]'));
});

test('deep-link: out-of-range calendar date (e.g. 2026-13-01) does not throw, shows notice, and still loads Worksheet list', async () => {
    const parsedExact = parseWorksheetDeepLink('?date_from=2026-13-01&date_to=2026-12-31', MASTER);
    assert.equal(parsedExact.recognized, true);
    assert.equal(parsedExact.period, null);
    assert.deepEqual(parsedExact.ignored, ['date_from', 'date_to']);

    const exact = createBackend({ total: 2 });
    const exactWin = deepLinkWindow('?date_from=2026-13-01&date_to=2026-12-31');
    const exactMod = await loadCreateKontenModule(exact.fetchImpl, exactWin.extra);
    const vmExact = exactMod.createKonten();
    await vmExact.start();
    await flush();

    const exactListReq = exact.state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.ok(exactListReq, 'Worksheet list API must still be called for exact reproduction URL');
    assert.doesNotMatch(decodeURIComponent(exactListReq.url), /2026-13-01/);
    assert.match(vmExact.deepLinkNotice, /date_from/);
    assert.match(vmExact.deepLinkNotice, /date_to/);
    assert.equal(vmExact.uiState, 'success');

    const parsed = parseWorksheetDeepLink('?date_from=2026-13-01&date_to=2026-12-31&platform_ids[]=1', MASTER);
    assert.equal(parsed.recognized, true);
    assert.equal(parsed.period, null);
    assert.deepEqual(parsed.ignored, ['date_from', 'date_to']);
    assert.equal(parsed.filters.app, 1);

    const { state, fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?date_from=2026-13-01&date_to=2026-12-31&platform_ids[]=1');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();

    const listReq = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.ok(listReq, 'Worksheet list API must still be called');
    const listUrl = decodeURIComponent(listReq.url);
    assert.match(listUrl, /platform_ids\[\]=1/);
    assert.doesNotMatch(listUrl, /2026-13-01/);
    assert.match(vm1.deepLinkNotice, /date_from/);
    assert.match(vm1.deepLinkNotice, /date_to/);
    assert.equal(vm1.uiState, 'success');
});

test('SAV-47: a new form has no Apps until the user selects a Master Platform', () => {
    const form = createEmptyForm('Video');
    assert.equal(form.platform_id, null);
    assert.ok(validateContentForm(form).platform_id);
});

test('SAV-51: the summary shows the backend aggregates of the whole filtered list, not of the loaded page', async () => {
    const { state, fetchImpl } = createBackend({ total: 25 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl, deepLinkWindow('').extra);
    const vm1 = createKonten();
    vm1.selectFilter('app', 1);
    await flush();
    const call = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents/summary?'));
    assert.match(decodeURIComponent(call.url), /platform_ids\[\]=1/, 'the summary follows the list filters');
    assert.equal(vm1.contents.length, 10);
    assert.equal(vm1.summary.ready, true);
    assert.deepEqual({ ...vm1.summary.byType }, { Video: 20, Carousel: 3, Singlepost: 2 });
    assert.equal(vm1.summary.published, 3);
    assert.equal(vm1.summary.overdue, 6);
    assert.equal(vm1.summary.noDeadline, 5);

    state.summaryFail = 500;
    await vm1.loadContents();
    await flush();
    assert.equal(vm1.uiState, 'success', 'the list stays usable');
    assert.equal(vm1.summary.ready, false);
    assert.equal(vm1.summaryError, true);
});

test('SAV-39: Talent and Status Talent choices come from the backend, never from the sample lists', async () => {
    const { fetchImpl } = createBackend();
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    assert.equal(vm1.options.talentNames.length, 0);
    assert.equal(vm1.options.talentStatuses.length, 0);
    await vm1.loadFilterOptions();
    assert.equal(vm1.optionLabel('talentNames', 'talentName:7'), 'Talent Baru');
    assert.equal(vm1.optionLabel('talentStatuses', 'talent:1'), 'Menunggu');
    assert.equal(vm1.options.talentNames.length, 1);
});

test('deep-link: refreshing a current-month Deadline link sends the same request', async () => {
    const { dateFrom, dateTo } = resolvePeriod('this_month');
    for (const deadline of ['upcoming', 'due_today', 'overdue']) {
        const { state, fetchImpl } = createBackend({ total: 3 });
        const win = deepLinkWindow(`?deadline=${deadline}&date_from=${dateFrom}&date_to=${dateTo}`);
        const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
        const open = async () => {
            state.reqs.length = 0;
            const vm = createKonten();
            await vm.start();
            await flush();
            return { vm, url: state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?')).url };
        };
        const first = await open();
        const refreshed = await open();
        assert.equal(refreshed.url, first.url, deadline);
        assert.equal(refreshed.vm.periodOpen, false, deadline);
    }
});

test('deep-link: clearing the Deadline of a link without a period shows the current month again', async () => {
    const { fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?deadline=upcoming');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm = createKonten();
    await vm.start();
    await flush();
    assert.equal(vm.periodOpen, true);
    vm.selectFilter('deadline', 'all');
    await flush();
    assert.equal(vm.periodOpen, false);
});

test('SAV-47: a new form of any type preselects no Talent', () => {
    for (const type of ['Video', 'Carousel', 'Singlepost']) {
        assert.equal(createEmptyForm(type).talent_name, null, type);
    }
});

test('createKonten role access: Tugas Saya query, hidden create for non-managers, and status targets from abilities', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    assert.equal(vm1.canManage, true);

    vm1.setScope('mine');
    await flush();
    const listUrl = state.reqs.filter((r) => r.url.startsWith('/api/creative-desk/contents?')).at(-1).url;
    assert.equal(new URL(listUrl, 'http://x').searchParams.get('scope'), 'my_tasks');
    assert.equal(vm1.page, 1);

    // A PIC Produksi on Editing: only Editing, Revision, and QC; no create, no edit of content fields.
    vm1.options.productionStatuses = [
        { id: 'creative:3', label: 'Editing', status_semantic: 'Editing' },
        { id: 'creative:4', label: 'QC', status_semantic: 'QC' },
        { id: 'creative:6', label: 'Ready', status_semantic: 'Ready' },
    ];
    const picRow = { ...vm1.contents[0], production_status: 'creative:3', abilities: {
        manage: false, update: false, update_talent: false, update_result_link: true,
        change_production_status: true, production_status_targets: ['Editing', 'Revision', 'QC'],
    } };
    assert.equal(vm1.canSetStatus(picRow, 'creative:4'), true);
    assert.equal(vm1.canSetStatus(picRow, 'creative:6'), false);
    assert.equal(vm1.can(picRow, 'update'), false);
    assert.equal(vm1.canEditAny(picRow), true);

    const readOnlyRow = { ...picRow, abilities: { manage: false, update: false, update_talent: false, update_result_link: false, change_production_status: false, production_status_targets: [] } };
    assert.equal(vm1.canEditAny(readOnlyRow), false);
    vm1.openEdit(readOnlyRow);
    assert.equal(vm1.view, 'worksheet');
    // Backend rows without abilities are read only; only seeded sample rows fall back to editable.
    assert.equal(vm1.can({ ...picRow, abilities: null, is_fixture: false }, 'update'), false);

    vm1.canManage = false;
    vm1.openCreate('Video');
    assert.equal(vm1.view, 'worksheet');
});

test('Master Platform integration loads /api/platforms, preserves partial failures, reflects renamed platforms, and updates platform_id', async () => {
    const { state, fetchImpl } = createBackend({ total: 2 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm = createKonten();
    const ok = await vm.loadFilterOptions();
    assert.equal(ok, true);
    assert.equal(vm.optionsError, false);
    assert.deepEqual(vm.options.apps.map((p) => [p.id, p.label]), [[1, 'JADIASN'], [2, 'JADISEKDIN'], [3, 'PSIKOTESKERJA']]);

    await vm.loadContents();
    assert.equal(vm.contentAppLabel(vm.contents[0]), 'JADIASN');

    vm.openEdit(vm.contents[0]);
    assert.equal(vm.form.platform_id, 1);
    vm.form.platform_id = 3;
    state.reqs.length = 0;
    await vm.submitForm();
    const patchReq = state.reqs.find((r) => r.method === 'PATCH');
    assert.deepEqual(patchReq.body, { platform_id: 3 });
    assert.equal(vm.contents.find((c) => c.id === 1).platform.name, 'PSIKOTESKERJA');

    // Rename on Master Platform is reflected after reload.
    state.platforms = [
        { id: 1, slug: 'jadiasn-v2', name: 'JadiASN Baru' },
        { id: 2, slug: 'jadisekdin', name: 'JADISEKDIN' },
        { id: 3, slug: 'psikoteskerja', name: 'PSIKOTESKERJA' },
    ];
    await vm.loadFilterOptions();
    assert.equal(vm.options.apps.find((p) => p.id === 1).label, 'JadiASN Baru');
    assert.equal(vm.contentAppLabel({ id: 50, platform_id: 1, platform: { id: 1, name: 'JadiASN Baru' } }), 'JadiASN Baru');

    // Partial failure keeps Master Platform choices populated while signalling optionsError.
    const { createKonten: makePartial } = await loadCreateKontenModule(async (url) => {
        if (url === '/api/platforms') return json(200, { data: [{ id: 7, slug: 'baru', name: 'Platform Baru' }] });
        if (url === '/api/creative-desk/dashboard/filters') return json(500, { message: 'Error' });
        return json(200, { data: [] });
    });
    const vmPartial = makePartial();
    const partialOk = await vmPartial.loadFilterOptions();
    assert.equal(partialOk, false);
    assert.equal(vmPartial.optionsError, true);
    assert.deepEqual(vmPartial.options.apps.map((p) => ({ ...p })), [{ id: 7, slug: 'baru', name: 'Platform Baru', label: 'Platform Baru' }]);

    // Even if /api/platforms failed on load, opening Edit keeps displaying the saved content platform name.
    const { createKonten: makeNoPlatforms } = await loadCreateKontenModule(async (url) => {
        if (url === '/api/platforms') return json(500, { message: 'Server error' });
        if (url === '/api/creative-desk/dashboard/filters') return json(200, { data: { apps: [], statuses: [], divisions: [], pics: [], talents: [], talent_statuses: [] } });
        if (url.startsWith('/api/creative-desk/contents?')) return json(200, { data: [apiItem(1)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, can_manage: true } });
        if (url.startsWith('/api/creative-desk/contents/summary?')) return json(200, { data: { total: 1, by_type: { Video: 1, Carousel: 0, Singlepost: 0 }, in_progress: 1, revision: 0, posted: 0, overdue: 0, no_deadline: 0 } });
        return json(200, { data: [] });
    });
    const vmFallback = makeNoPlatforms();
    await vmFallback.loadFilterOptions();
    await vmFallback.loadContents();
    vmFallback.openEdit(vmFallback.contents[0]);
    assert.equal(vmFallback.optionsError, true);
    assert.equal(vmFallback.formAppLabel('Pilih Apps'), 'JADIASN');
});

test('Coba Lagi pilihan filter hanya meminta ulang request yang gagal dan mempertahankan yang berhasil', async () => {
    const filtersOk = { data: { apps: [], statuses: [], divisions: [], pics: [], talents: [], talent_statuses: [] } };

    for (const failing of ['/api/creative-desk/dashboard/filters', '/api/platforms']) {
        const state = { fail: true, calls: [] };
        const { createKonten } = await loadCreateKontenModule(async (url) => {
            state.calls.push(url);
            if (url === failing && state.fail) return json(500, { message: 'Error' });
            if (url === '/api/platforms') return json(200, { data: [{ id: 7, slug: 'baru', name: 'Platform Baru' }] });
            if (url === '/api/creative-desk/dashboard/filters') return json(200, filtersOk);
            return json(200, { data: [] });
        });
        const vm = createKonten();

        assert.equal(await vm.loadFilterOptions(), false, failing);
        assert.equal(vm.optionsError, true);

        state.calls.length = 0;
        state.fail = false;
        assert.equal(await vm.loadFilterOptions({ retry: true }), true, failing);

        assert.deepEqual(state.calls, [failing], 'hanya request yang gagal yang diminta ulang');
        assert.equal(vm.optionsError, false);
        assert.deepEqual(vm.options.apps.map((p) => p.id), [7], 'pilihan Apps tetap ada');
    }
});

test('Coba Lagi tanpa kegagalan tidak meminta apa pun, dan kegagalan kedua tetap tercatat', async () => {
    const calls = [];
    const { createKonten } = await loadCreateKontenModule(async (url) => {
        calls.push(url);
        return json(500, { message: 'Error' });
    });
    const vm = createKonten();

    await vm.loadFilterOptions();
    assert.deepEqual({ ...vm.optionsFailed }, { filters: true, platforms: true });
    calls.length = 0;
    await vm.loadFilterOptions({ retry: true });
    assert.equal(calls.length, 2, 'dua-duanya masih gagal, jadi dua-duanya diminta ulang');
    assert.equal(vm.optionsError, true);
});

test('daftar konten menampilkan pesan sesuai penyebab gagal dan tindakan yang sesuai', async () => {
    const cases = [
        { status: 500, body: { message: 'Server Error' }, kind: 'server', message: 'Data belum bisa ditampilkan.', retryable: true },
        { status: 403, body: { message: 'Anda tidak punya akses ke daftar konten.' }, kind: 'forbidden', message: 'Anda tidak punya akses ke daftar konten.', retryable: false },
        { status: 401, body: { message: 'Unauthenticated.' }, kind: 'session', message: 'Sesi berakhir. Silakan login kembali.', retryable: false },
    ];

    for (const item of cases) {
        const { createKonten } = await loadCreateKontenModule(async (url) => {
            if (url.startsWith('/api/creative-desk/contents?')) return json(item.status, item.body);
            return json(200, { data: [] });
        });
        const vm = createKonten();
        await vm.loadContents();

        assert.equal(vm.uiState, 'error', String(item.status));
        assert.equal(vm.listError, item.message, String(item.status));
        assert.equal(vm.listErrorKind, item.kind, String(item.status));
        assert.equal(vm.listRetryable, item.retryable, String(item.status));
    }
});

test('changing a filter keeps the open tab in the URL, and the tab is not reported as an invalid parameter', async () => {
    const { fetchImpl } = createBackend({ total: 3 });
    const win = deepLinkWindow('?tab=talent&deadline=overdue&date_to=2026-11-30');
    const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
    const vm1 = createKonten();
    await vm1.start();
    await flush();

    assert.equal(vm1.deepLinkNotice, '');
    assert.match(win.state.search, /^\?tab=talent&.*deadline=overdue/);

    vm1.resetFilters();
    await flush();
    assert.equal(win.state.search, '?tab=talent');
});

test("createKonten keeps the chosen scope across a refresh; a Dashboard link still shows every content", async () => {
    const open = async (search) => {
        const { state, fetchImpl } = createBackend({ total: 3 });
        const win = deepLinkWindow(search);
        const { createKonten } = await loadCreateKontenModule(fetchImpl, win.extra);
        const page = createKonten();
        page.$el = { dataset: { defaultScope: "mine" } };
        await page.start();
        await flush();
        return { page, win, state };
    };

    const first = await open("");
    assert.equal(first.page.scope, "mine");
    first.page.setTypeFilter("Video");
    await flush();
    const refreshed = await open(first.win.state.search);
    assert.equal(refreshed.page.scope, "mine");
    assert.equal(refreshed.page.filters.type, "Video");

    refreshed.page.setScope("all");
    await flush();
    assert.equal((await open(refreshed.win.state.search)).page.scope, "all");

    // Back to the default without filters leaves a clean URL.
    first.page.resetFilters();
    await flush();
    assert.equal(first.win.state.search, "");

    assert.equal((await open("?queue_group=qc")).page.scope, "all");
});

test("Escape closes the open menu and returns focus to its button; Escape with no menu moves nothing", async () => {
    const { fetchImpl } = createBackend({ total: 1 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl, deepLinkWindow("").extra);
    const page = createKonten();
    let focused = 0;
    page.menuTrigger = { focus: () => { focused += 1; } };
    page.openMenu = "app";
    page.escapeMenus();
    assert.equal(page.openMenu, null);
    assert.equal(focused, 1);
    page.escapeMenus();
    assert.equal(focused, 1);
});

test("the list shows deadlines like other dates", async () => {
    const { fetchImpl } = createBackend({ total: 1 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl, deepLinkWindow("").extra);
    const page = createKonten();
    assert.equal(page.shortDate("2026-12-29"), "29 Des 2026");
    assert.equal(page.shortDate(null), "-");
});
