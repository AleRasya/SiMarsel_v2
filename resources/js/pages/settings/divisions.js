import Alpine from 'alpinejs';
import { showToast } from '../../components/toast';
import { notifyMasterDataChanged, syncMasterData } from '../../master-data-sync';
import { http, errorMessage, validationErrors } from '../../http';

const ENDPOINT = '/api/divisions';

const emptyForm = () => ({ code_division: '', name: '' });

Alpine.data('divisionManagement', (canManage = false, initiallyActive = false) => ({
    canManage,
    divisions: [],

    draft: emptyForm(),
    draftErrors: {},
    draftError: '',
    creating: false,

    loaded: false,
    loading: false,
    loadError: '',
    saving: false,

    search: '',

    modal: null,
    discardConfirmation: false,
    formBaseline: null,
    form: emptyForm(),
    errors: {},
    formError: '',
    editingId: null,
    deletingDivision: null,

    init() {
        // Member counts follow the account list, so an account move or delete refreshes them.
        this.stopSync = syncMasterData(this, ['accounts'], () => (this.loaded ? this.fetchDivisions({ silent: true }) : null));
        if (initiallyActive) this.activate('divisions');
    },

    destroy() {
        this.stopSync?.();
    },

    activate(tab) {
        if (tab === 'divisions' && !this.loaded && !this.loading) this.fetchDivisions();
    },

    get filteredDivisions() {
        const keyword = this.search.trim().toLowerCase();
        if (!keyword) return this.divisions;

        return this.divisions.filter((division) =>
            [division.code_division, division.name].some((value) => value.toLowerCase().includes(keyword)),
        );
    },

    get totalMembers() {
        return this.divisions.reduce((total, division) => total + (division.accounts_count ?? 0), 0);
    },

    get emptyDivisions() {
        return this.divisions.filter((division) => !division.accounts_count).length;
    },

    async fetchDivisions({ silent = false } = {}) {
        if (!silent) this.loading = true;
        this.loadError = '';

        try {
            const { data } = await http(ENDPOINT);
            this.divisions = data;
            this.loaded = true;
            // The delete dialog shows the member count, so it follows the refreshed record.
            if (this.deletingDivision) {
                this.deletingDivision = data.find((division) => division.id === this.deletingDivision.id) ?? this.deletingDivision;
            }
        } catch (error) {
            this.loadError = errorMessage(error, 'Daftar divisi belum bisa ditampilkan.');
        } finally {
            this.loading = false;
        }
    },

    resetDraft() {
        this.draft = emptyForm();
        this.draftErrors = {};
        this.draftError = '';
    },

    openCreate() {
        this.resetDraft();
        this.formBaseline = { ...this.draft };
        this.modal = 'create';
    },

    openEdit(division) {
        this.form = { code_division: division.code_division, name: division.name };
        this.editingId = division.id;
        this.errors = {};
        this.formError = '';
        this.formBaseline = { ...this.form };
        this.modal = 'edit';
    },

    openDelete(division) {
        this.deletingDivision = division;
        this.formError = '';
        this.modal = 'delete';
    },

    get hasUnsavedChanges() {
        const form = this.modal === 'create' ? this.draft : this.modal === 'edit' ? this.form : null;
        return Boolean(form && this.formBaseline
            && Object.keys(this.formBaseline).some((key) => form[key] !== this.formBaseline[key]));
    },

    requestClose() {
        if (this.saving || this.creating || this.discardConfirmation) return;
        if (this.hasUnsavedChanges) this.discardConfirmation = true;
        else this.closeModal();
    },

    closeModal() {
        if (this.saving || this.creating) return;

        this.discardConfirmation = false;
        this.formBaseline = null;
        this.modal = null;
        this.editingId = null;
        this.deletingDivision = null;
        this.errors = {};
        this.formError = '';
    },

    payload(form) {
        return { code_division: form.code_division.trim(), name: form.name.trim() };
    },

    focusFirstError(mode, errors) {
        this.$nextTick(() => {
            for (const field of Object.keys(errors)) {
                const input = this.$root.querySelector(`#${mode}-division-${field}`);
                if (input && !input.disabled) {
                    input.focus();
                    break;
                }
            }
        });
    },

    async save(request) {
        this.saving = true;
        this.errors = {};
        this.formError = '';

        try {
            return await request();
        } catch (error) {
            if (error.status === 422 && error.data?.errors) {
                this.errors = validationErrors(error);
                this.focusFirstError('edit', this.errors);
            } else {
                this.formError = errorMessage(error);
            }
            return null;
        } finally {
            this.saving = false;
        }
    },

    async submitCreate() {
        this.creating = true;
        this.draftErrors = {};
        this.draftError = '';

        try {
            const { data } = await http(ENDPOINT, { method: 'POST', body: this.payload(this.draft) });

            this.divisions.push(data);
            this.resetDraft();
            this.modal = null;
            notifyMasterDataChanged('divisions');
            showToast({ title: 'Divisi Ditambahkan', text: `${data.name} sudah ditambahkan.` });
        } catch (error) {
            if (error.status === 422 && error.data?.errors) {
                this.draftErrors = validationErrors(error);
                this.focusFirstError('create', this.draftErrors);
            } else {
                this.draftError = errorMessage(error);
            }
        } finally {
            this.creating = false;
        }
    },

    async submitEdit() {
        const id = this.editingId;
        const result = await this.save(() => http(`${ENDPOINT}/${id}`, { method: 'PUT', body: this.payload(this.form) }));
        if (!result) return;

        this.divisions = this.divisions.map((division) => (division.id === id ? result.data : division));
        this.closeModal();
        notifyMasterDataChanged('divisions');
        showToast({ title: 'Perubahan Tersimpan', text: `Divisi ${result.data.name} sudah diperbarui.` });
    },

    async confirmDelete() {
        const division = this.deletingDivision;
        if (!division) return this.closeModal();

        const result = await this.save(() => http(`${ENDPOINT}/${division.id}`, { method: 'DELETE' }));
        if (!result) return;

        this.divisions = this.divisions.filter((item) => item.id !== division.id);
        this.closeModal();
        notifyMasterDataChanged('divisions');
        this.$nextTick(() => this.$refs.divisionCreateButton?.focus());
        showToast({ title: 'Divisi Dihapus', text: `${division.name} sudah dihapus.` });
    },
}));
