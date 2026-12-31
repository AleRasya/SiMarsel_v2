import Alpine from 'alpinejs';
import { showToast } from '../../components/toast';
import { errorMessage, loadErrorMessage, http, validationErrors } from '../../http';

const URL_BASE = '/api/task-categories';
const DATE = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });

/** Tab Kategori. Tombol mengikuti flag can_* dari backend; backend tetap menegakkan hak aksesnya. */
Alpine.data('taskCategories', () => ({
    categories: [],
    state: 'idle',
    message: '',
    // null: modal tertutup; {} : kategori baru; kategori: ubah.
    editing: null,
    form: { name: '', description: '' },
    errors: {},
    deleting: null,
    busy: false,
    // Kategori yang peringatan tombol terkunci-nya sedang tampil di bawah namanya.
    lockedId: null,

    init() {
        this.$watch('section', (section) => {
            if (section === 'categories') this.load();
        });
    },

    async load() {
        if (!this.categories.length) this.state = 'loading';

        try {
            const { data } = await http(URL_BASE);
            this.categories = data;
            this.state = 'ready';
        } catch (error) {
            this.state = 'error';
            this.message = loadErrorMessage(error);
        }
    },

    /** Tanggal pembaruan terakhir, mis. "10 Des 2026". */
    updatedLabel(category) {
        const day = category.updated_at?.slice(0, 10);
        return day ? DATE.format(new Date(`${day}T00:00:00`)) : '';
    },

    /** Kenapa Edit, Hapus, atau toggle tidak tersedia; kosong bila semuanya boleh. */
    lockReason(category) {
        if (!category.can_edit) return 'Hanya Admin yang bisa mengelola kategori ini.';
        if (category.is_used && category.is_active && !category.can_deactivate) return 'Dipakai tugas, tidak bisa dihapus. Hanya Admin yang bisa menonaktifkan.';
        if (category.is_used) return 'Dipakai tugas, tidak bisa dihapus. Nonaktifkan saja.';

        return '';
    },

    /** Tombol terkunci memakai aria-disabled agar tetap bisa difokus, disentuh, dan ditekan Enter/Spasi; peringatannya tampil di bawah nama. */
    explain(category) {
        this.lockedId = this.lockedId === category.id ? null : category.id;
    },

    openForm(category = {}) {
        this.editing = category;
        this.form = { name: category.name ?? '', description: category.description ?? '' };
        this.errors = {};
    },

    async save() {
        const id = this.editing.id;
        await this.run(
            () => http(id ? `${URL_BASE}/${id}` : URL_BASE, { method: id ? 'PATCH' : 'POST', body: this.form }),
            () => (this.editing = null),
            { fieldErrors: true },
        );
    },

    async toggle(category) {
        await this.run(() => http(`${URL_BASE}/${category.id}/status`, { method: 'PATCH', body: { is_active: !category.is_active } }));
    },

    async remove() {
        await this.run(() => http(`${URL_BASE}/${this.deleting.id}`, { method: 'DELETE' }), () => (this.deleting = null));
        // Baris beserta tombol Hapus pembukanya sudah hilang, jadi dialog tidak bisa mengembalikan fokus ke sana.
        this.$nextTick(() => {
            if (document.activeElement === document.body) this.$refs?.addCategory?.focus();
        });
    },

    async run(request, done = () => {}, { fieldErrors = false } = {}) {
        if (this.busy) return;
        this.busy = true;
        this.errors = {};

        try {
            const { message } = await request();
            done();
            showToast({ title: 'Kategori Pekerjaan', text: message });
            await this.load();
        } catch (error) {
            const fields = error?.status === 422 ? validationErrors(error) : {};
            if (fieldErrors && error?.status === 422 && (fields.name || fields.description)) {
                this.errors = fields;
            } else {
                if (error?.status === 403 || error?.status === 404 || (error?.status === 422 && !fieldErrors)) {
                    done();
                }
                const firstValidation = Object.values(fields)[0];
                showToast({ type: 'error', title: 'Tindakan gagal', text: firstValidation || errorMessage(error, 'Kategori gagal disimpan.'), duration: 5000 });
                // Hak akses atau data sudah berubah: tampilkan keadaan terbaru.
                await this.load();
            }
        } finally {
            this.busy = false;
        }
    },
}));
