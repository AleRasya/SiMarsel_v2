import assert from 'node:assert/strict';
import fs from 'node:fs';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import { INITIAL_CONTENTS, INITIAL_OPTIONS } from '../../resources/js/pages/create-konten/fixtures.js';
import {
    applyContentEdit,
    applyProductionStatus,
    applyDeadlineUpdate,
    applyEditorAssignment,
    applyResultLink,
    applyTalentUpdate,
    buildContentPayload,
    computeCompletion,
    contentToForm,
    createEmptyForm,
    defaultFilters,
    formatReadableDate,
    hasActiveFilters,
    POSTED_STATUS_ID,
    isInitialDeadlineEvent,
    validateContentForm,
    validateDeadlineChange,
    validateResultLink,
} from '../../resources/js/pages/create-konten/state.js';

test('hasActiveFilters tells default filters from a chosen one', () => {
    assert.equal(hasActiveFilters(defaultFilters()), false);
    assert.equal(hasActiveFilters({ ...defaultFilters(), type: 'Singlepost' }), true);
    assert.equal(hasActiveFilters({ ...defaultFilters(), search: 'promo' }), true);
});

test('validateContentForm rejects missing app, empty title, and malformed deadline', () => {
    const form = createEmptyForm('Video');
    form.platform_id = null;
    form.title = '   ';
    form.upload_date = '30-11-2026';

    const errors = validateContentForm(form);
    assert.ok(errors.platform_id);
    assert.ok(errors.title);
    assert.ok(errors.upload_date);
    assert.match(errors.editor_account_id, /PIC Produksi wajib/, 'Create requires a PIC (backend contract)');

    form.platform_id = 1;
    form.title = 'Judul Valid';
    form.upload_date = '2026-12-01';
    form.editor_account_id = 201;
    assert.match(validateContentForm(form).marketing_user_id, /PIC Marketing wajib/, 'Create requires a PIC Marketing');
    form.marketing_user_id = 202;
    assert.deepEqual(validateContentForm(form), {});
});

test('buildContentPayload enforces type separation across Video, Carousel, and Singlepost', () => {
    const videoForm = createEmptyForm('Video');
    videoForm.title = 'Video Promo';
    videoForm.talent_name = 'talentName:1';
    videoForm.talent_status = 'talent:2';
    videoForm.video.caption_tiktok = 'TikTok cap';
    videoForm.video.caption_instagram = 'IG cap';

    const videoPayload = buildContentPayload(videoForm);
    assert.equal(videoPayload.talent_name, 'talentName:1');
    assert.equal(videoPayload.talent_status, 'talent:2');
    assert.equal(videoPayload.sheet.caption_tiktok, 'TikTok cap');
    assert.equal(videoPayload.sheet.caption_instagram, 'IG cap');

    const carouselForm = createEmptyForm('Carousel');
    carouselForm.title = 'Carousel Edukasi';
    carouselForm.talent_name = 'talentName:1';
    carouselForm.talent_status = 'talent:3';
    carouselForm.carousel.theme = 'Tips Produk';
    carouselForm.carousel.caption_instagram = 'IG carousel cap';

    const carouselPayload = buildContentPayload(carouselForm);
    assert.equal(carouselPayload.talent_name, 'talentName:1');
    assert.equal(carouselPayload.talent_status, 'talent:3');
    assert.equal(carouselPayload.sheet.theme, 'Tips Produk');
    assert.equal(carouselPayload.sheet.caption_tiktok, undefined);

    const singleForm = createEmptyForm('Singlepost');
    singleForm.title = 'Singlepost Promo';
    assert.equal(buildContentPayload(singleForm).talent_status, null);
    singleForm.singlepost.visual_hook = 'Hemat 40%';
    singleForm.singlepost.body_cta = 'Daftar sekarang';

    const singlePayload = buildContentPayload(singleForm);
    assert.equal(singlePayload.talent_name, null);
    assert.equal(singlePayload.talent_status, null);
    assert.equal(singlePayload.sheet.visual_hook, 'Hemat 40%');
    assert.equal(singlePayload.sheet.slides, undefined);
    assert.equal(singlePayload.sheet.stages, undefined);
});

test('contentToForm preserves locked edit mode and maps fields by type', () => {
    const sample = INITIAL_CONTENTS.find((item) => item.type === 'Carousel');
    assert.ok(sample);

    const editForm = contentToForm(sample);
    assert.equal(editForm.mode, 'edit');
    assert.equal(editForm.type, 'Carousel');
    assert.equal(editForm.talent_name, null);
    assert.equal(editForm.title, sample.title);
});

test('computeCompletion calculates accurate percentages for all 3 types', () => {
    const emptyVideo = createEmptyForm('Video');
    const emptyResult = computeCompletion(emptyVideo);
    assert.equal(emptyResult.total, 4);
    assert.equal(emptyResult.percent, 0); // no footage yet, so nothing is complete

    emptyVideo.platform_id = 1;
    emptyVideo.title = 'Video Lengkap';
    emptyVideo.video.stages.forEach((s) => {
        s.script = 'Isi naskah';
        s.footage_url = 'https://drive.google.com/file/d/x';
    });
    emptyVideo.video.caption_tiktok = 'Cap TT';
    emptyVideo.video.caption_instagram = 'Cap IG';
    const fullResult = computeCompletion(emptyVideo);
    assert.equal(fullResult.percent, 100);
});

test('Video footage is complete only when every stage has an attachment (BUG-04)', () => {
    const form = createEmptyForm('Video');
    const footage = () => computeCompletion(form).items[3].status;
    const fill = (stage) => { stage.footage_url = 'https://drive.google.com/file/d/x'; };

    assert.equal(footage(), 'pending');
    fill(form.video.stages[0]);
    assert.equal(footage(), 'pending');
    form.video.stages.forEach(fill);
    assert.equal(footage(), 'ok');
    assert.equal(computeCompletion(form).percent, 25);
    for (const invalid of ['   ', 'abc', 'drive.google.com/x', 'ftp://example.com/x']) {
        form.video.stages[0].footage_url = invalid;
        assert.equal(footage(), 'pending', invalid);
    }
    fill(form.video.stages[0]);
    form.video.stages.push({ id: 'baru', script: '', footage_url: '', footage_status: 'empty' });
    assert.equal(footage(), 'pending');
    form.video.stages.pop();
    assert.equal(footage(), 'ok');
});

test('formatReadableDate formats YYYY-MM-DD and handles empty deadline', () => {
    assert.equal(formatReadableDate(''), 'Belum ditetapkan');
    assert.equal(formatReadableDate(null), 'Belum ditetapkan');
    assert.equal(formatReadableDate('2026-11-30'), 'Senin, 30 Nov 2026');
});

test('validateResultLink allows empty or http/https URLs and rejects invalid ones', () => {
    assert.equal(validateResultLink(''), null);
    assert.equal(validateResultLink('   '), null);
    assert.equal(validateResultLink('https://drive.google.com/file/d/abc'), null);
    assert.equal(validateResultLink('http://example.com/hasil'), null);
    assert.ok(validateResultLink('http:abc'));
    assert.ok(validateResultLink('https:abc'));
    assert.ok(validateResultLink('http://'));
    assert.ok(validateResultLink('ftp://example.com/hasil'));
    assert.ok(validateResultLink('not-a-url'));
    assert.ok(validateResultLink('javascript:alert(1)'));
});

test('applyEditorAssignment only accepts backend candidates or null without altering other fields', () => {
    const sample = structuredClone(INITIAL_CONTENTS[0]);
    const candidates = INITIAL_OPTIONS.editorCandidates;

    const assigned = applyEditorAssignment(sample, 105, candidates);
    assert.equal(assigned.editor_account_id, 105);
    assert.equal(assigned.title, sample.title);
    assert.equal(assigned.link, sample.link);

    const rejectedInactive = applyEditorAssignment(assigned, 103, candidates);
    assert.equal(rejectedInactive.editor_account_id, 105);

    const cleared = applyEditorAssignment(assigned, null, candidates);
    assert.equal(cleared.editor_account_id, null);
});

test('applyResultLink updates only link fields without mutating other content properties', () => {
    const sample = structuredClone(INITIAL_CONTENTS[0]);
    const updated = applyResultLink(sample, 'https://drive.google.com/file/d/baru', '2026-12-02 09:20 WIB');
    assert.equal(updated.link, 'https://drive.google.com/file/d/baru');
    assert.equal(updated.link_at, '2026-12-02 09:20 WIB');
    assert.equal(updated.editor_account_id, sample.editor_account_id);
    assert.equal(updated.production_status, sample.production_status);

    const cleared = applyResultLink(updated, '');
    assert.equal(cleared.link, null);
    assert.equal(cleared.link_at, null);
});

test('applyProductionStatus only accepts existing statuses and applyTalentUpdate applies Talent and Status Talent to every type', () => {
    const video = structuredClone(INITIAL_CONTENTS.find((c) => c.type === 'Video'));
    const carousel = structuredClone(INITIAL_CONTENTS.find((c) => c.type === 'Carousel'));

    const validStatus = applyProductionStatus(video, 'creative:7', INITIAL_OPTIONS.productionStatuses);
    assert.equal(validStatus.production_status, 'creative:7');

    const freeJumpStatus = applyProductionStatus(validStatus, 'creative:2', INITIAL_OPTIONS.productionStatuses);
    assert.equal(freeJumpStatus.production_status, 'creative:2');

    const invalidStatus = applyProductionStatus(freeJumpStatus, 'creative:99', INITIAL_OPTIONS.productionStatuses);
    assert.equal(invalidStatus.production_status, 'creative:2');

    const updatedVideo = applyTalentUpdate(video, 'talentName:2', 'talent:1');
    assert.equal(updatedVideo.talent_name, 'talentName:2');
    assert.equal(updatedVideo.talent_status, 'talent:1');

    const videoWithoutTakeStatus = { ...video, talent_name: null, talent_status: null };
    const onlyTalentChanged = applyTalentUpdate(videoWithoutTakeStatus, 'talentName:1', videoWithoutTakeStatus.talent_status);
    assert.equal(onlyTalentChanged.talent_name, 'talentName:1');
    assert.equal(onlyTalentChanged.talent_status, null);

    const carouselWithStatus = applyTalentUpdate(carousel, 'talentName:1', 'talent:1');
    assert.equal(carouselWithStatus.talent_name, 'talentName:1');
    assert.equal(carouselWithStatus.talent_status, 'talent:1');
    assert.equal(applyTalentUpdate(carouselWithStatus, null, null).talent_status, null);
    assert.equal(applyTalentUpdate(carouselWithStatus, null, null).talent_name, null);
});

test('status lists match final labels and new content defaults to Script and an empty Status Talent', () => {
    assert.deepEqual(
        INITIAL_OPTIONS.productionStatuses.map((s) => s.label),
        ['Script', 'Execution', 'Editing', 'QC', 'Revision', 'Ready', 'Posted'],
    );
    assert.deepEqual(
        INITIAL_OPTIONS.talentStatuses.map((s) => s.label),
        ['Menunggu', 'Dijadwalkan', 'Berjalan', 'Selesai', 'Tidak Diperlukan'],
    );

    const newVideo = createEmptyForm('Video');
    assert.equal(newVideo.talent_status, null);
    assert.equal(createEmptyForm('Carousel').talent_status, null);
    assert.equal(INITIAL_OPTIONS.productionStatuses[0].id, 'creative:1');
    assert.equal(INITIAL_OPTIONS.productionStatuses[0].label, 'Script');
    assert.equal(INITIAL_OPTIONS.talentStatuses[0].label, 'Menunggu');
});

test('validateDeadlineChange differentiates initial assignment, required reason on change, unchanged date, and invalid dates', () => {
    const initial = validateDeadlineChange(null, '2026-12-05', '');
    assert.equal(initial.status, 'valid');
    assert.equal(initial.mode, 'initial');
    assert.equal(initial.reason, null);

    const unchanged = validateDeadlineChange('2026-11-28', '2026-11-28', '');
    assert.equal(unchanged.status, 'unchanged');

    const emptyReason = validateDeadlineChange('2026-11-28', '2026-12-03', '');
    assert.equal(emptyReason.status, 'invalid');
    assert.ok(emptyReason.errors.reason);

    const spacesReason = validateDeadlineChange('2026-11-28', '2026-12-03', '     ');
    assert.equal(spacesReason.status, 'invalid');
    assert.ok(spacesReason.errors.reason);

    const validChange = validateDeadlineChange('2026-11-28', '2026-12-03', '  Jadwal studio mundur  ');
    assert.equal(validChange.status, 'valid');
    assert.equal(validChange.mode, 'change');
    assert.equal(validChange.reason, 'Jadwal studio mundur');

    const badDate = validateDeadlineChange(null, '2026-02-31', '');
    assert.equal(badDate.status, 'invalid');
    assert.ok(badDate.errors.date);
});

test('applyDeadlineUpdate logs initial and changed deadline events without mutating other fields or archived content', () => {
    const withoutDeadline = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-014'));
    const initialResult = applyDeadlineUpdate(
        withoutDeadline,
        '2026-12-04',
        '',
        { name: 'Pengguna Contoh', active: true },
        '2026-11-30 10:00 WIB',
        '2026-11-30',
    );
    assert.equal(initialResult.changed, true);
    assert.equal(initialResult.mode, 'initial');
    assert.equal(initialResult.content.upload_date, '2026-12-04');
    assert.equal(initialResult.content.published_date, withoutDeadline.published_date);
    assert.equal(initialResult.content.events.length, 1);
    assert.equal(initialResult.event.field, 'upload_date');
    assert.equal(initialResult.event.from_value, null);
    assert.equal(initialResult.event.to_value, '2026-12-04');
    assert.equal(initialResult.event.reason, null);
    assert.equal(isInitialDeadlineEvent(initialResult.event), true);

    const withDeadline = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-012'));
    const originalNonDeadlineEvent = withDeadline.events.find((e) => e.field === 'production_status');
    const unchangedResult = applyDeadlineUpdate(withDeadline, withDeadline.upload_date, 'Tidak berubah');
    assert.equal(unchangedResult.changed, false);
    assert.equal(unchangedResult.status, 'unchanged');
    assert.equal(unchangedResult.content.events.length, withDeadline.events.length);

    const changeResult = applyDeadlineUpdate(
        withDeadline,
        '2026-12-05',
        '  Menunggu revisi naskah  ',
        { name: 'Editor 01', active: true },
        '2026-11-30 11:00 WIB',
        '2026-11-30',
    );
    assert.equal(changeResult.changed, true);
    assert.equal(changeResult.mode, 'change');
    assert.equal(changeResult.content.upload_date, '2026-12-05');
    assert.equal(changeResult.event.from_value, '2026-11-28');
    assert.equal(changeResult.event.to_value, '2026-12-05');
    assert.equal(changeResult.event.reason, 'Menunggu revisi naskah');
    assert.equal(isInitialDeadlineEvent(changeResult.event), false);
    assert.deepEqual(
        changeResult.content.events.find((e) => e.field === 'production_status'),
        originalNonDeadlineEvent,
    );

    const archived = structuredClone(INITIAL_CONTENTS.find((c) => c.archived));
    const archivedResult = applyDeadlineUpdate(archived, '2026-12-10', 'Coba ubah arsip');
    assert.equal(archivedResult.changed, false);
    assert.equal(archivedResult.status, 'blocked');
    assert.equal(archivedResult.content.upload_date, archived.upload_date);
});

test('validateContentForm in edit mode enforces deadline reason on change and strict Link Hasil URL', () => {
    const existing = INITIAL_CONTENTS.find((c) => c.code === '#V-012');
    const editForm = contentToForm(existing);

    // Unchanged deadline passes without reason
    assert.deepEqual(validateContentForm(editForm), {});

    // Changed deadline with spaces-only reason is rejected
    editForm.upload_date = '2026-12-08';
    editForm.deadline_reason = '   ';
    const errMissingReason = validateContentForm(editForm);
    assert.ok(errMissingReason.deadline_reason);

    // Valid reason + invalid Link Hasil is rejected on link only
    editForm.deadline_reason = 'Penyesuaian jadwal studio';
    editForm.link = 'http:abc';
    const errBadLink = validateContentForm(editForm);
    assert.equal(errBadLink.deadline_reason, undefined);
    assert.ok(errBadLink.link);

    // Valid reason + valid Link Hasil passes
    editForm.link = 'https://drive.google.com/file/d/baru';
    assert.deepEqual(validateContentForm(editForm), {});

    // Initial deadline assignment in edit mode passes without reason
    const noDeadlineItem = INITIAL_CONTENTS.find((c) => c.code === '#V-014');
    const initialEditForm = contentToForm(noDeadlineItem);
    initialEditForm.upload_date = '2026-12-09';
    initialEditForm.deadline_reason = '';
    assert.deepEqual(validateContentForm(initialEditForm), {});
});

test('applyContentEdit rejects all changes on archived content even if form was opened before archiving', () => {
    const activeItem = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-012'));
    const editForm = contentToForm(activeItem);

    // User edits Link Hasil, Deadline, Reason, Title, and Status while form is open
    editForm.title = 'Judul diubah setelah arsip';
    editForm.link = 'https://drive.google.com/file/d/link-baru-terlarang';
    editForm.upload_date = '2026-12-15';
    editForm.deadline_reason = 'Alasan perubahan';
    editForm.production_status = 'creative:6';

    // Content becomes archived before user clicks Simpan Perubahan
    const archivedBeforeSave = { ...activeItem, archived: true };
    const result = applyContentEdit(
        archivedBeforeSave,
        editForm,
        INITIAL_OPTIONS,
        INITIAL_OPTIONS.editorCandidates,
    );

    assert.equal(result.saved, false);
    assert.equal(result.blocked, true);
    assert.equal(result.error, 'Konten sudah diarsipkan dan tidak dapat diubah.');
    assert.equal(result.content.link, activeItem.link);
    assert.equal(result.content.upload_date, activeItem.upload_date);
    assert.equal(result.content.title, activeItem.title);
    assert.equal(result.content.production_status, activeItem.production_status);
    assert.equal(result.content.events.length, activeItem.events.length);

    // Also verify already-archived fixture item is rejected
    const archivedItem = structuredClone(INITIAL_CONTENTS.find((c) => c.archived));
    const archivedForm = contentToForm(archivedItem);
    archivedForm.link = 'https://drive.google.com/file/d/edit-arsip';
    const archivedResult = applyContentEdit(
        archivedItem,
        archivedForm,
        INITIAL_OPTIONS,
        INITIAL_OPTIONS.editorCandidates,
    );
    assert.equal(archivedResult.saved, false);
    assert.equal(archivedResult.blocked, true);
    assert.equal(archivedResult.content.link, archivedItem.link);
    assert.equal(archivedResult.content.upload_date, archivedItem.upload_date);
});

test('worksheet template hides Edit button for archived content and for accounts without any ability', () => {
    const worksheetMarkup = fs.readFileSync(
        new URL('../../resources/views/pages/create-konten/components/worksheet.blade.php', import.meta.url),
        'utf8',
    );
    const guardedEditMatches = worksheetMarkup.match(
        /<template\s+x-if="!item\.archived && canEditAny\(item\)">[\s\S]*?@click="openEdit\(item\)"[\s\S]*?<\/template>/g,
    );
    const totalEditCalls = worksheetMarkup.match(/@click="openEdit\(item\)"/g);

    assert.equal(totalEditCalls?.length, 2);
    assert.equal(guardedEditMatches?.length, 2);
});

test('POSTED_STATUS_ID is the id of the option labelled Posted, regardless of its color semantic', () => {
    const posted = INITIAL_OPTIONS.productionStatuses.find((st) => st.label === 'Posted');
    assert.ok(posted);
    assert.equal(POSTED_STATUS_ID, posted.id);
    assert.equal(INITIAL_OPTIONS.productionStatuses.filter((st) => st.id === POSTED_STATUS_ID).length, 1);
});

async function mountCreateKontenForQuery(search, fetchImpl) {
    const state = { search, pathname: '/creative-desk/create-konten', replaced: [] };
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
            location: { get search() { return state.search; }, pathname: state.pathname },
            history: {
                state: null,
                replaceState: (_s, _t, url) => {
                    state.replaced.push(url);
                    state.search = url.includes('?') ? `?${url.split('?')[1]}` : '';
                },
            },
        },
        fetch: fetchImpl,
    });
    const cache = new Map();
    const load = async (url) => {
        if (cache.has(url.href)) return cache.get(url.href);
        const mod = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
        cache.set(url.href, mod);
        return mod;
    };
    const entry = await load(new URL('index.js', root));
    await entry.link((specifier, referencing) => {
        if (specifier.endsWith('/toast') || specifier.endsWith('/toast.js')) {
            if (!cache.has('stub:toast')) {
                cache.set('stub:toast', new vm.SourceTextModule('export function showToast() {}', { context, identifier: 'stub:toast' }));
            }
            return cache.get('stub:toast');
        }
        const resolved = specifier.endsWith('.js') ? specifier : `${specifier}.js`;
        return load(new URL(resolved, referencing.identifier));
    });
    await entry.evaluate();
    return { createKonten: entry.namespace.createKonten, state };
}

test('opens_content_from_query opens active page item, falls back to GET /contents/{id}, and clears ?content= on filter change', async () => {
    const mkItem = (id) => ({
        id,
        type: 'Video',
        type_no: id,
        platform_id: 1,
        platform: { id: 1, slug: 'jadiasn', name: 'JadiASN' },
        title: `Konten ${id}`,
        priority: 'priority:2',
        created_date: '2026-12-01',
        upload_date: '2026-12-20',
        production_status: 'creative:2',
        talent_status: 'Menunggu',
        talent_name: null,
        pic_account_id: 201,
        pic_division_id: 1,
        link: null,
        link_at: null,
        notes: null,
        archived: false,
        sheet: { concept: 'x' },
        marketing_user_id: 202,
        marketing_label: 'Nadia Marketing',
        abilities: { manage: true, update: true, update_talent: true, update_result_link: true, change_production_status: true, production_status_targets: null },
        assignment_history: [],
        production_status_history: [],
    });
    const okJson = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });
    const reqs = [];
    const fetchImpl = async (url) => {
        reqs.push(url);
        if (url === '/api/platforms') return okJson({ data: [{ id: 1, slug: 'jadiasn', name: 'JadiASN' }] });
        if (url === '/api/creative-desk/dashboard/filters') return okJson({ data: { statuses: [{ id: 'creative:2', label: 'Editing', semantic: 'Editing', sort: 1 }], divisions: [{ id: 1, name: 'Creative' }], pics: [], talents: [], talent_statuses: [] } });
        if (url.startsWith('/api/creative-desk/contents/summary?')) return okJson({ data: { total: 1 } });
        if (url.startsWith('/api/creative-desk/contents?')) return okJson({ data: [mkItem(1)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, can_manage: true } });
        if (url === '/api/creative-desk/contents/1') return okJson({ data: mkItem(1) });
        if (url === '/api/creative-desk/contents/42') return okJson({ data: mkItem(42) });
        return okJson({ message: 'Not found' }, 404);
    };

    // Case 1: content already on active page
    const inPage = await mountCreateKontenForQuery('?content=1', fetchImpl);
    const vm1 = inPage.createKonten();
    await vm1.start();
    assert.equal(vm1.view, 'detail');
    assert.equal(vm1.selectedId, 1);

    // Case 2: content outside active page -> falls back to fetchWorksheetContent(42)
    reqs.length = 0;
    const outPage = await mountCreateKontenForQuery('?content=42', fetchImpl);
    const vm2 = outPage.createKonten();
    await vm2.start();
    assert.equal(vm2.view, 'detail');
    assert.equal(vm2.selectedId, 42);
    assert.ok(reqs.includes('/api/creative-desk/contents/42'));

    // Changing filter strips ?content=42 and syncs filter URL normally
    vm2.selectFilter('type', 'Video');
    await new Promise((r) => setTimeout(r, 10));
    assert.doesNotMatch(outPage.state.search, /content=/);
    assert.match(decodeURIComponent(outPage.state.search), /types\[\]=Video/);
});

test('content_query_not_found shows friendly not-found state on 404', async () => {
    const okJson = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });
    const mounted = await mountCreateKontenForQuery('?content=999', async (url) => {
        if (url === '/api/platforms') return okJson({ data: [] });
        if (url === '/api/creative-desk/dashboard/filters') return okJson({ data: { statuses: [], divisions: [], pics: [], talents: [], talent_statuses: [] } });
        if (url.startsWith('/api/creative-desk/contents/summary?')) return okJson({ data: { total: 0 } });
        if (url.startsWith('/api/creative-desk/contents?')) return okJson({ data: [], meta: { current_page: 1, per_page: 10, total: 0, last_page: 1, can_manage: false } });
        if (url === '/api/creative-desk/contents/999') return okJson({ message: 'Not found' }, 404);
        return okJson({}, 404);
    });
    const vm1 = mounted.createKonten();
    await vm1.start();

    assert.equal(vm1.view, 'worksheet');
    assert.equal(vm1.uiState, 'not-found');
    assert.equal(vm1.selectedId, null);
});
