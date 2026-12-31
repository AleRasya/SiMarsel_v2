import Alpine from 'alpinejs';
import { showToast } from '../../components/toast';
import { notifyMasterDataChanged, syncMasterData } from '../../master-data-sync';
import { errorMessage, http, loadErrorMessage, validationErrors } from '../../http';

const ENDPOINT = '/api/accounts';
const DIVISIONS_ENDPOINT = '/api/divisions';

const emptyForm = () => ({ fullname: '', username: '', password: '', role_id: '', division_id: '' });

Alpine.data('accountSettings', (roles = [], divisions = [], canManage = false, initiallyActive = false) => ({
    roles,
    divisions,
    canManage,
    users: [],

    draft: emptyForm(),
    draftErrors: {},
    draftError: '',
    creating: false,
    showDraftPassword: false,

    loaded: false,
    loading: false,
    loadError: '',
    saving: false,
    togglingId: null,

    filterDivision: '',
    filterStatus: '',
    statusOptions: [
        { value: '', label: 'Semua Status' },
        { value: 'active', label: 'Aktif' },
        { value: 'inactive', label: 'Nonaktif' },
    ],
    search: '',

    modal: null,
    discardConfirmation: false,
    formBaseline: null,
    form: emptyForm(),
    errors: {},
    formError: '',
    editingId: null,
    deletingUser: null,
    showPassword: false,
    editDivisionUnresolved: false,
    editDivisionLabel: '',
    divisionNotice: '',

    init() {
        this.resetDraft();
        // Division options, names, and who belongs where change when a division is added, renamed, or deleted.
        this.stopSync = syncMasterData(this, ['divisions'], () => (this.loaded ? this.refreshShared() : null));
        if (initiallyActive) this.activate('accounts');
    },

    destroy() {
        this.stopSync?.();
    },

    async refreshShared() {
        await Promise.all([this.fetchUsers({ silent: true }), this.fetchDivisionOptions()]);
    },

    async fetchDivisionOptions() {
        try {
            const { data } = await http(DIVISIONS_ENDPOINT);
            this.divisions = data.map(({ id, code_division, name }) => ({ id, code_division, name }));
            this.keepValidDivisions();
        } catch (error) {
            this.loadError = loadErrorMessage(error);
        }
    },

    // A division chosen in a filter or open form that no longer exists is cleared; the rest of the input stays.
    keepValidDivisions() {
        const exists = (id) => this.divisions.some((division) => String(division.id) === String(id));
        if (this.filterDivision && this.filterDivision !== '__unassigned__'
            && !this.divisions.some((division) => division.code_division === this.filterDivision)) this.filterDivision = '';
        if (this.draft.division_id !== '' && !exists(this.draft.division_id)) this.draft.division_id = '';
        if (this.form.division_id !== '' && !exists(this.form.division_id)) this.form.division_id = '';
    },

    activate(tab) {
        if (tab === 'accounts' && !this.loaded && !this.loading) this.fetchUsers();
    },

    get currentUserId() {
        return this.$store.session.user?.id;
    },

    get isAdmin() {
        return this.$store.session.user?.role?.code_role === 'ADM';
    },

    get assignableRoles() {
        return this.isAdmin ? this.roles : this.roles.filter((role) => role.code_role !== 'ADM');
    },

    get filteredUsers() {
        const keyword = this.search.trim().toLowerCase();

        return this.users.filter((user) => {
            if (this.filterStatus && user.is_active !== (this.filterStatus === 'active')) return false;
            if (this.filterDivision === '__unassigned__') {
                if (user.division) return false;
            } else if (this.filterDivision && user.division?.code_division !== this.filterDivision) return false;
            if (!keyword) return true;

            return [user.fullname, user.username, user.division?.name ?? ''].some((value) => value.toLowerCase().includes(keyword));
        });
    },

    get accountSummary() {
        const roleCounts = Object.fromEntries(this.roles.map((role) => [role.code_role, 0]));

        this.users.forEach((user) => {
            const role = user.role?.code_role;
            if (role) roleCounts[role] = (roleCounts[role] ?? 0) + 1;
        });

        const active = this.users.filter((user) => user.is_active).length;

        return { total: this.users.length, active, inactive: this.users.length - active, roleCounts };
    },

    async fetchUsers({ silent = false } = {}) {
        if (!silent) this.loading = true;
        this.loadError = '';

        try {
            const { data } = await http(ENDPOINT);
            this.users = data;
            this.loaded = true;
        } catch (error) {
            this.loadError = loadErrorMessage(error);
        } finally {
            this.loading = false;
        }
    },

    roleIdByCode(code) {
        return this.roles.find((role) => role.code_role === code)?.id ?? '';
    },

    divisionIdByCode(code) {
        return this.divisions.find((division) => division.code_division === code)?.id ?? '';
    },

    isSelf(user) {
        return user.id === this.currentUserId;
    },

    canEdit(user) {
        return this.canManage && (this.isAdmin || user.role?.code_role !== 'ADM');
    },

    canDelete(user) {
        return this.canEdit(user) && !this.isSelf(user);
    },

    resetFilters() {
        this.filterStatus = '';
        this.filterDivision = '';
        this.search = '';
    },

    resetFormState() {
        this.errors = {};
        this.formError = '';
        this.showPassword = false;
        this.editDivisionUnresolved = false;
        this.editDivisionLabel = '';
        this.divisionNotice = '';
    },

    resetDraft() {
        this.draft = { ...emptyForm(), role_id: this.roleIdByCode('EMP') };
        this.draftErrors = {};
        this.draftError = '';
        this.showDraftPassword = false;
    },

    openCreate() {
        if (!this.canManage) return;

        this.resetDraft();
        this.formBaseline = { ...this.draft };
        this.modal = 'create';
    },

    async openEdit(user) {
        if (!this.canEdit(user)) return;

        const id = user.id;
        this.editingId = id;
        this.resetFormState();

        let options = this.divisions;
        let notice = '';

        try {
            const response = await http('/api/divisions');
            options = response.data;
            this.divisions = options;
        } catch (error) {
            notice = errorMessage(error, 'Daftar divisi terbaru belum bisa ditampilkan. Divisi saat ini dipertahankan.');
        }

        if (this.editingId !== id) return;

        const code = user.division?.code_division ?? null;
        const currentId = code === null ? '' : (options.find((division) => division.code_division === code)?.id ?? '');
        const unresolved = code !== null && currentId === '';

        this.form = {
            fullname: user.fullname,
            username: user.username,
            password: '',
            role_id: this.roleIdByCode(user.role.code_role),
            division_id: unresolved ? '__unresolved__' : currentId,
        };
        this.editDivisionUnresolved = unresolved;
        this.editDivisionLabel = user.division?.name ?? '';
        this.divisionNotice = unresolved
            ? `Divisi ${this.editDivisionLabel} belum tersedia di daftar terbaru. Divisi saat ini dipertahankan bila pilihan tidak diubah.`
            : notice;
        this.formBaseline = { ...this.form };
        this.modal = 'edit';
    },

    openDelete(user) {
        if (!this.canDelete(user)) return;

        this.deletingUser = user;
        this.formError = '';
        this.modal = 'delete';
    },

    get hasUnsavedChanges() {
        const form = this.modal === 'create' ? this.draft : this.modal === 'edit' ? this.form : null;
        return Boolean(form && this.formBaseline
            && Object.keys(this.formBaseline).some((key) => String(form[key] ?? '') !== String(this.formBaseline[key] ?? '')));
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
        this.deletingUser = null;
        this.resetFormState();
    },

    payload(form, { isEdit }) {
        const payload = {
            fullname: form.fullname.trim(),
            username: form.username.trim(),
        };

        if (!isEdit) {
            payload.division_id = form.division_id === '' ? null : Number(form.division_id);
        } else if (form.division_id !== this.formBaseline?.division_id && form.division_id !== '__unresolved__') {
            payload.division_id = form.division_id === '' ? null : Number(form.division_id);
        }

        if (!isEdit || form.password !== '') payload.password = form.password;
        if (!(isEdit && this.editingId === this.currentUserId)) payload.role_id = Number(form.role_id) || null;

        return payload;
    },

    focusFirstError(mode, errors) {
        this.$nextTick(() => {
            for (const field of Object.keys(errors)) {
                const input = this.$root.querySelector(`#${mode}-${field}`);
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
            const { data } = await http(ENDPOINT, { method: 'POST', body: this.payload(this.draft, { isEdit: false }) });

            this.users.push(data);
            this.resetDraft();
            this.modal = null;
            notifyMasterDataChanged('accounts');
            showToast({ title: 'Akun Ditambahkan', text: `${data.fullname} sudah ditambahkan.` });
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
        const result = await this.save(() => http(`${ENDPOINT}/${id}`, { method: 'PUT', body: this.payload(this.form, { isEdit: true }) }));
        if (!result) return;

        this.users = this.users.map((user) => (user.id === id ? result.data : user));
        this.closeModal();
        notifyMasterDataChanged('accounts');
        showToast({ title: 'Perubahan Tersimpan', text: `Data ${result.data.fullname} sudah diperbarui.` });

        if (id === this.currentUserId) {
            setTimeout(() => window.location.reload(), 800);
        }
    },

    /** Switch Status di tabel: aktifkan atau nonaktifkan akun tanpa membuka form edit. */
    async toggleActive(user) {
        if (this.togglingId !== null || !this.canEdit(user) || this.isSelf(user)) return;
        this.togglingId = user.id;

        try {
            const { data } = await http(`${ENDPOINT}/${user.id}`, { method: 'PUT', body: { is_active: !user.is_active } });
            this.users = this.users.map((item) => (item.id === user.id ? data : item));
            notifyMasterDataChanged('accounts');
            showToast({ title: 'Status Akun', text: `${data.fullname} sekarang ${data.is_active ? 'aktif' : 'nonaktif'}.` });
        } catch (error) {
            showToast({ type: 'error', title: 'Status Akun', text: errorMessage(error), duration: 5000 });
        } finally {
            this.togglingId = null;
        }
    },

    async confirmDelete() {
        const user = this.deletingUser;
        if (!user) return this.closeModal();

        const result = await this.save(() => http(`${ENDPOINT}/${user.id}`, { method: 'DELETE' }));
        if (!result) return;

        this.users = this.users.filter((item) => item.id !== user.id);
        this.closeModal();
        notifyMasterDataChanged('accounts');
        this.$nextTick(() => this.$refs.accountCreateButton?.focus());
        showToast({ title: 'Akun Dihapus', text: `${user.fullname} sudah dihapus.` });
    },
}));
