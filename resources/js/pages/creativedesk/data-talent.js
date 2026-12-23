import { showToast } from '../../components/toast';
import { errorMessage, http, validationErrors } from '../../http';

const ENDPOINT = '/api/creative-desk/talents';

/**
 * Data Talent page: the names Create Konten offers as Nama Talent. Hapus archives a talent on the backend, so contents
 * that already use it keep showing its name. Tambah, Edit, and Hapus follow meta.can_manage from the list.
 */
export function dataTalent() {
    return {
        items: [],
        canManage: false,
        loading: true,
        loadError: '',
        search: '',

        modal: null,
        editing: null,
        deleting: null,
        label: '',
        errors: {},
        formError: '',
        saving: false,

        init() {
            this.fetchItems();
        },

        get filteredItems() {
            const keyword = this.search.trim().toLowerCase();
            if (!keyword) return this.items;

            return this.items.filter((item) => item.label.toLowerCase().includes(keyword));
        },

        async fetchItems() {
            this.loading = true;
            this.loadError = '';

            try {
                const response = await http(ENDPOINT);
                this.items = response.data;
                this.canManage = response.meta?.can_manage === true;
            } catch (error) {
                this.loadError = errorMessage(error, 'Data Talent belum bisa ditampilkan.');
            } finally {
                this.loading = false;
            }
        },

        resetErrors() {
            this.errors = {};
            this.formError = '';
        },

        openCreate() {
            this.editing = null;
            this.label = '';
            this.resetErrors();
            this.modal = 'form';
        },

        openEdit(item) {
            this.editing = item;
            this.label = item.label;
            this.resetErrors();
            this.modal = 'form';
        },

        openDelete(item) {
            this.deleting = item;
            this.resetErrors();
            this.modal = 'delete';
        },

        closeModal() {
            if (this.saving) return;

            this.modal = null;
            this.editing = null;
            this.deleting = null;
            this.resetErrors();
        },

        /**
         * Runs the request and maps failures onto the open modal; returns null when it failed.
         */
        async send(request) {
            this.saving = true;
            this.resetErrors();

            try {
                return await request();
            } catch (error) {
                if (error.status === 422 && error.data?.errors) {
                    this.errors = validationErrors(error);
                } else {
                    this.formError = errorMessage(error, 'Data Talent gagal disimpan. Coba lagi.');
                }

                return null;
            } finally {
                this.saving = false;
            }
        },

        async submit() {
            const editing = this.editing;
            const label = this.label.trim();

            const result = await this.send(() => (editing
                ? http(`${ENDPOINT}/${encodeURIComponent(editing.id)}`, { method: 'PATCH', body: { label } })
                : http(ENDPOINT, { method: 'POST', body: { label } })));
            if (!result) return;

            if (editing) {
                this.items = this.items.map((item) => (item.id === editing.id ? result.data : item));
                showToast({ title: 'Perubahan Tersimpan', text: `Nama talent diubah menjadi ${result.data.label}.` });
            } else {
                this.items.push(result.data);
                showToast({ title: 'Data Talent Ditambahkan', text: `${result.data.label} sudah ditambahkan.` });
            }

            this.closeModal();
        },

        async confirmDelete() {
            const deleting = this.deleting;
            if (!deleting) return this.closeModal();

            const result = await this.send(() => http(`${ENDPOINT}/${encodeURIComponent(deleting.id)}`, { method: 'DELETE' }));
            if (!result) return;

            this.items = this.items.filter((item) => item.id !== deleting.id);
            this.closeModal();
            showToast({ title: 'Data Talent Dihapus', text: `${deleting.label} sudah dihapus.` });
        },
    };
}

if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('dataTalent', dataTalent);
    });
}

export default dataTalent;
