import { showToast } from '../../components/toast';
import { INITIAL_CONTENTS, INITIAL_OPTIONS } from './fixtures';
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
} from './state';

function createKonten() {
    return {
        options: INITIAL_OPTIONS,
        contents: INITIAL_CONTENTS.map((item) => structuredClone(item)),
        filters: defaultFilters(),
        view: 'worksheet',
        uiState: 'success',
        darkMode: false,
        page: 1,
        perPage: 6,
        selectedId: null,
        form: createEmptyForm('Video'),
        formErrors: {},
        formSubmitError: '',
        formDirty: false,
        saving: false,
        confirmLeaveOpen: false,
        pendingRowDelete: null,
        openMenu: null,
        periodPreset: 'this_month',
        periodPresets: [
            { id: 'today', label: 'Hari ini', badge: '30 Nov 2026 WIB', range: '2026-11-30 s/d 2026-11-30', start: 30, end: 30 },
            { id: '7d', label: '7 hari terakhir', badge: '24-30 Nov 2026 WIB', range: '2026-11-24 s/d 2026-11-30', start: 24, end: 30 },
            { id: 'this_month', label: 'Bulan ini', badge: '1-30 Nov 2026 WIB', range: '2026-11-01 s/d 2026-11-30', start: 1, end: 30 },
            { id: 'last_month', label: 'Bulan lalu', badge: '1-31 Okt 2026 WIB', range: '2026-10-01 s/d 2026-10-31', start: 1, end: 30 },
            { id: 'custom', label: 'Pilih tanggal', badge: '1-30 Nov 2026 WIB', range: '2026-11-01 s/d 2026-11-30', start: 1, end: 30 },
        ],
        deadlineOptions: [
            { id: 'all', label: 'Semua' },
            { id: 'overdue', label: 'Terlambat' },
            { id: 'today', label: 'Hari ini' },
            { id: 'upcoming', label: 'Mendekat' },
            { id: 'none', label: 'Belum ditetapkan' },
        ],

        init() {
            const savedTheme = window.localStorage?.getItem('simarsel.createKonten.theme');
            this.darkMode = savedTheme === 'dark';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', this.darkMode ? 'dark' : 'light');
            window.addEventListener('creative-desk:theme-changed', (event) => {
                this.darkMode = Boolean(event?.detail?.darkMode);
            });
        },

        toggleMenu(name) {
            this.openMenu = this.openMenu === name ? null : name;
        },

        closeMenus() {
            this.openMenu = null;
        },

        selectFilter(key, value) {
            this.filters[key] = value;
            this.page = 1;
            this.openMenu = null;
        },

        selectPeriodPreset(id) {
            this.periodPreset = id;
            this.filters.period = id === 'last_month' ? '2026-10' : '2026-11';
            this.page = 1;
            this.openMenu = null;
        },

        get activePeriod() {
            return this.periodPresets.find((p) => p.id === this.periodPreset) ?? this.periodPresets[2];
        },

        get activeFilterCount() {
            let count = 0;
            if (this.filters.type !== 'all') count += 1;
            if (String(this.filters.search ?? '').trim() !== '') count += 1;
            if (this.filters.app !== 'all') count += 1;
            if (this.periodPreset !== 'this_month') count += 1;
            if (this.filters.creativeStatus !== 'all') count += 1;
            if (this.filters.editorId !== 'all') count += 1;
            if (this.filters.divisionId !== 'all') count += 1;
            if (this.filters.deadline !== 'all') count += 1;
            return count;
        },

        get appFilterLabel() {
            return this.filters.app === 'all' ? 'Semua' : this.optionLabel('apps', this.filters.app);
        },

        get statusFilterLabel() {
            return this.filters.creativeStatus === 'all' ? 'Semua' : this.creativeStatusObj(this.filters.creativeStatus).label;
        },

        get editorFilterLabel() {
            if (this.filters.editorId === 'all') return 'Semua';
            const ed = this.editorObj(Number(this.filters.editorId));
            return ed ? (ed.fullname ?? ed.name) : 'Semua';
        },

        get divisionFilterLabel() {
            if (this.filters.divisionId === 'all') return 'Semua';
            if (this.filters.divisionId === 'none') return 'Tanpa Divisi';
            return this.options.divisions.find((d) => String(d.id) === String(this.filters.divisionId))?.name ?? 'Semua';
        },

        get deadlineFilterLabel() {
            return this.deadlineOptions.find((d) => d.id === this.filters.deadline)?.label ?? 'Semua';
        },

        toggleTheme() {
            this.darkMode = !this.darkMode;
            const theme = this.darkMode ? 'dark' : 'light';
            window.localStorage?.setItem('simarsel.createKonten.theme', theme);
            document.documentElement.setAttribute('data-ck-theme', theme);
            window.dispatchEvent(new CustomEvent('creative-desk:theme-changed', { detail: { darkMode: this.darkMode } }));
        },

        get filteredContents() {
            return filterContents(this.contents, this.filters, this.options.editors);
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredContents.length / this.perPage));
        },

        get paginatedContents() {
            const start = (this.page - 1) * this.perPage;
            return this.filteredContents.slice(start, start + this.perPage);
        },

        get summary() {
            const list = this.contents;
            const byType = { Video: 0, Carousel: 0, Singlepost: 0 };
            let inProgress = 0;
            let revision = 0;
            let published = 0;
            let overdue = 0;
            let noDeadline = 0;

            for (const item of list) {
                if (byType[item.type] !== undefined) {
                    byType[item.type] += 1;
                }
                if (item.creative_status === 'creative:6') {
                    published += 1;
                } else if (item.creative_status === 'creative:4') {
                    revision += 1;
                } else {
                    inProgress += 1;
                }
                if (item.deadline_state === 'overdue') {
                    overdue += 1;
                }
                if (!item.upload_date) {
                    noDeadline += 1;
                }
            }

            return { total: list.length, byType, inProgress, revision, published, overdue, noDeadline };
        },

        get filtersActive() {
            return hasActiveFilters(this.filters);
        },

        get selectedContent() {
            return this.contents.find((item) => item.id === this.selectedId) ?? null;
        },

        get formCompletion() {
            return computeCompletion(this.form);
        },

        resetFilters() {
            this.filters = defaultFilters();
            this.periodPreset = 'this_month';
            this.openMenu = null;
            this.page = 1;
        },

        setTypeFilter(type) {
            this.filters.type = type;
            this.page = 1;
        },

        setUiState(nextState) {
            this.uiState = nextState;
            if (nextState === 'not-found') {
                this.selectedId = null;
            }
        },

        retryLoad() {
            this.uiState = 'loading';
            setTimeout(() => {
                this.uiState = 'success';
            }, 350);
        },

        openWorksheet(force = false) {
            if (!force && this.view === 'form' && this.formDirty) {
                this.confirmLeaveOpen = true;
                return;
            }
            this.confirmLeaveOpen = false;
            this.formDirty = false;
            this.view = 'worksheet';
            if (this.uiState === 'not-found') {
                this.uiState = 'success';
            }
        },

        openCreate(type = 'Video') {
            this.form = createEmptyForm(type);
            this.formErrors = {};
            this.formSubmitError = '';
            this.formDirty = false;
            this.view = 'form';
        },

        openEdit(content) {
            this.form = contentToForm(content);
            this.formErrors = {};
            this.formSubmitError = '';
            this.formDirty = false;
            this.view = 'form';
        },

        openDetail(id) {
            const exists = this.contents.some((item) => item.id === id);
            if (!exists) {
                this.selectedId = null;
                this.uiState = 'not-found';
                this.view = 'worksheet';
                return;
            }
            this.selectedId = id;
            this.uiState = 'success';
            this.view = 'detail';
        },

        switchFormType(type) {
            if (this.form.mode === 'edit') {
                return;
            }
            this.form.type = type;
            if (type === 'Video') {
                this.form.talent_name = this.form.talent_name ?? 'talentName:1';
                this.form.talent_status = this.form.talent_status ?? 'talent:1';
            } else {
                this.form.talent_name = null;
                this.form.talent_status = null;
            }
            this.formDirty = true;
        },

        markDirty() {
            this.formDirty = true;
        },

        addVideoStage() {
            const count = this.form.video.stages.length;
            this.form.video.stages.push({
                id: `stage-${Date.now()}`,
                label: `Tahapan ${count}`,
                script: '',
                footage_mode: 'link',
                footage_url: '',
                footage_name: '',
                footage_status: 'empty',
                upload_progress: 0,
                editing_note: '',
            });
            this.formDirty = true;
        },

        addCarouselSlide() {
            const count = this.form.carousel.slides.length;
            this.form.carousel.slides.push({
                id: `slide-${Date.now()}`,
                label: `Slide ${count}`,
                text: '',
                visual_note: '',
            });
            this.formDirty = true;
        },

        requestDeleteRow(kind, index) {
            const list = kind === 'stage' ? this.form.video.stages : this.form.carousel.slides;
            const row = list[index];
            if (!row) {
                return;
            }
            const hasContent = kind === 'stage'
                ? Boolean(String(row.script ?? '').trim() || String(row.footage_url ?? '').trim() || String(row.editing_note ?? '').trim())
                : Boolean(String(row.text ?? '').trim() || String(row.visual_note ?? '').trim());

            if (hasContent) {
                this.pendingRowDelete = { kind, index, label: row.label };
                return;
            }
            list.splice(index, 1);
            this.formDirty = true;
        },

        confirmDeleteRow() {
            if (!this.pendingRowDelete) {
                return;
            }
            const { kind, index } = this.pendingRowDelete;
            const list = kind === 'stage' ? this.form.video.stages : this.form.carousel.slides;
            list.splice(index, 1);
            this.pendingRowDelete = null;
            this.formDirty = true;
        },

        submitForm() {
            this.formErrors = validateContentForm(this.form);
            if (Object.keys(this.formErrors).length > 0) {
                this.formSubmitError = 'Konten gagal disimpan. Lengkapi kolom wajib di bawah lalu coba simpan lagi.';
                return;
            }

            this.formSubmitError = '';
            this.saving = true;
            const payload = buildContentPayload(this.form);

            setTimeout(() => {
                if (this.form.mode === 'edit' && this.form.id !== null) {
                    const idx = this.contents.findIndex((item) => item.id === this.form.id);
                    if (idx !== -1) {
                        this.contents[idx] = {
                            ...this.contents[idx],
                            ...payload,
                            deadline_state: payload.upload_date ? this.contents[idx].deadline_state : 'none',
                            deadline_note: payload.upload_date ? this.contents[idx].deadline_note : 'Belum ditetapkan',
                        };
                        this.selectedId = this.contents[idx].id;
                    }
                    showToast({ title: 'Perubahan tersimpan', text: 'Worksheet diperbarui dengan data terbaru.' });
                } else {
                    const nextId = Math.max(0, ...this.contents.map((item) => item.id)) + 1;
                    const prefix = payload.type === 'Video' ? 'V' : payload.type === 'Carousel' ? 'C' : 'S';
                    const created = {
                        id: nextId,
                        code: `#${prefix}-${String(nextId + 14).padStart(3, '0')}`,
                        type_no: nextId + 14,
                        created_date: '2026-11-30',
                        deadline_state: payload.upload_date ? 'upcoming' : 'none',
                        deadline_note: payload.upload_date ? 'Terjadwal' : 'Belum ditetapkan',
                        creative_status: 'creative:1',
                        script_status: 'script:1',
                        qc_status: 'qc:1',
                        editor_account_id: null,
                        link: null,
                        link_at: null,
                        published_url: null,
                        published_date: null,
                        published_by_name: null,
                        archived: false,
                        events: payload.upload_date
                            ? [
                                  {
                                      id: Date.now(),
                                      field: 'upload_date',
                                      from_value: null,
                                      to_value: payload.upload_date,
                                      reason: null,
                                      actor_name: 'Pengguna Contoh',
                                      actor_active: true,
                                      at: '2026-11-30 15:00 WIB',
                                  },
                              ]
                            : [],
                        ...payload,
                    };
                    this.contents.unshift(created);
                    this.selectedId = created.id;
                    showToast({ title: 'Konten tersimpan', text: 'Konten baru ditambahkan ke daftar Worksheet.' });
                }

                this.saving = false;
                this.formDirty = false;
                this.view = 'detail';
            }, 200);
        },

        optionLabel(group, id, fallback = '-') {
            if (!id) {
                return fallback;
            }
            return this.options[group]?.find((opt) => opt.id === id)?.label ?? fallback;
        },

        creativeStatusObj(id) {
            return this.options.creativeStatuses.find((opt) => opt.id === id) ?? { label: '-', stage: 1, semantic: 'neutral' };
        },

        editorObj(id) {
            return this.options.editors.find((ed) => ed.id === id) ?? null;
        },

        readableDate(iso) {
            return formatReadableDate(iso);
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('createKonten', createKonten);
});

export default createKonten;
