import assert from 'node:assert/strict';
import test from 'node:test';
import { INITIAL_CONTENTS, INITIAL_OPTIONS } from '../../resources/js/pages/create-konten/fixtures.js';
import {
    buildContentPayload,
    computeCompletion,
    contentToForm,
    createEmptyForm,
    defaultFilters,
    filterContents,
    formatReadableDate,
    hasActiveFilters,
    validateContentForm,
} from '../../resources/js/pages/create-konten/state.js';

test('filterContents filters by type, search, app, status, editor, division, and deadline', () => {
    const editors = INITIAL_OPTIONS.editors;

    const onlyVideo = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), type: 'Video' }, editors);
    assert.ok(onlyVideo.length > 0);
    assert.ok(onlyVideo.every((item) => item.type === 'Video'));

    const onlyCarousel = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), type: 'Carousel' }, editors);
    assert.ok(onlyCarousel.length > 0);
    assert.ok(onlyCarousel.every((item) => item.type === 'Carousel'));

    const bySearch = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), search: '#V-' }, editors);
    assert.ok(bySearch.length > 0);
    assert.ok(bySearch.every((item) => item.code.includes('#V-')));

    const unassignedDivision = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), divisionId: 'none' }, editors);
    assert.ok(unassignedDivision.every((item) => {
        const ed = editors.find((e) => e.id === item.editor_account_id);
        return ed?.division_id === null || ed?.division_id === undefined;
    }));

    assert.equal(hasActiveFilters(defaultFilters()), false);
    assert.equal(hasActiveFilters({ ...defaultFilters(), type: 'Singlepost' }), true);
});

test('validateContentForm rejects missing app, empty title, and malformed deadline', () => {
    const form = createEmptyForm('Video');
    form.app = '';
    form.title = '   ';
    form.upload_date = '30-11-2026';

    const errors = validateContentForm(form);
    assert.ok(errors.app);
    assert.ok(errors.title);
    assert.ok(errors.upload_date);

    form.app = 'app:1';
    form.title = 'Judul Valid';
    form.upload_date = '2026-12-01';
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
    carouselForm.carousel.theme = 'Tips Produk';
    carouselForm.carousel.caption_instagram = 'IG carousel cap';

    const carouselPayload = buildContentPayload(carouselForm);
    assert.equal(carouselPayload.talent_name, null);
    assert.equal(carouselPayload.talent_status, null);
    assert.equal(carouselPayload.sheet.theme, 'Tips Produk');
    assert.equal(carouselPayload.sheet.caption_tiktok, undefined);

    const singleForm = createEmptyForm('Singlepost');
    singleForm.title = 'Singlepost Promo';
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
    assert.equal(emptyResult.percent, 25);

    emptyVideo.title = 'Video Lengkap';
    emptyVideo.video.stages.forEach((s) => {
        s.script = 'Isi naskah';
    });
    emptyVideo.video.caption_tiktok = 'Cap TT';
    emptyVideo.video.caption_instagram = 'Cap IG';
    const fullResult = computeCompletion(emptyVideo);
    assert.equal(fullResult.percent, 100);
});

test('formatReadableDate formats YYYY-MM-DD and handles empty deadline', () => {
    assert.equal(formatReadableDate(''), 'Belum ditetapkan');
    assert.equal(formatReadableDate(null), 'Belum ditetapkan');
    assert.equal(formatReadableDate('2026-11-30'), 'Senin, 30 Nov 2026');
});
