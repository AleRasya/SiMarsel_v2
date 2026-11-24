import { http, errorMessage, validationErrors } from '../../http';

export const markazIntegration = (initiallyActive = false) => ({
    active: initiallyActive, loaded: false, loading: false, loadError: '',
    integration: null, queue: null, platforms: [], records: [], meta: null,
    filters: { platform_id: '', dataset: '', status: '' }, page: 1,
    token: { token: '', expires_at: '', platform_id: '' },
    resync: { platform_id: '', dataset: 'both', date_from: '', date_to: '' },
    savingToken: false, savingResync: false, tokenErrors: {}, resyncErrors: {},
    tokenMessage: '', resyncMessage: '', requestId: 0, timer: null,
    init() {
        if (this.active) this.load();
        this.timer = setInterval(() => {
            if (this.active && !document.hidden && !this.loading) this.load();
        }, 30000);
    },
    destroy() { clearInterval(this.timer); this.token.token = ''; },
    activate(tab) { this.active = tab === 'markaz'; if (this.active && !this.loaded) this.load(); },
    async load() {
        const id = ++this.requestId;
        this.loading = true;
        this.loadError = '';
        const params = new URLSearchParams({ page: this.page });
        for (const [key, value] of Object.entries(this.filters)) if (value) params.set(key, value);
        try {
            const response = await http(`/api/markaz?${params}`);
            if (id !== this.requestId) return;
            this.records = response.data; this.meta = response.meta;
            this.integration = response.integration; this.queue = response.queue;
            this.platforms = response.platforms; this.loaded = true;
        } catch (error) {
            if (id === this.requestId) this.loadError = errorMessage(error, 'Monitoring belum dapat dimuat. Coba refresh.');
        } finally { if (id === this.requestId) this.loading = false; }
    },
    filter() { this.page = 1; this.load(); },
    changePage(step) { this.page += step; this.load(); },
    date(value) {
        return value ? new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) + ' WIB' : '—';
    },
    status(value) { return ({ running: 'Berjalan', success: 'Selesai', partial: 'Sebagian', failed: 'Gagal' })[value] ?? value; },
    get tokenState() { return ({ missing: 'Belum ada token', expired: 'Token kedaluwarsa', expiring: 'Token segera kedaluwarsa', active: 'Token tersimpan' })[this.integration?.state] ?? 'Memuat status token…'; },
    focusError(prefix, errors) {
        this.$nextTick(() => this.$root.querySelector(`#${prefix}-${Object.keys(errors)[0]}`)?.focus());
    },
    async saveToken() {
        if (this.savingToken) return;
        this.savingToken = true; this.tokenErrors = {}; this.tokenMessage = '';
        try {
            const response = await http('/api/markaz/token', { method: 'POST', body: this.token });
            this.integration = response.integration;
            this.token.token = ''; this.token.expires_at = '';
            this.tokenMessage = response.message;
        } catch (error) {
            this.tokenErrors = error.status === 422 ? validationErrors(error) : {};
            this.tokenMessage = error.data?.code === 'markaz_connection_error' ? error.data.message : errorMessage(error, 'Token belum dapat disimpan. Refresh status sebelum mencoba lagi.');
            await this.load();
        } finally {
            this.savingToken = false;
            this.focusError('markaz-token', this.tokenErrors);
        }
    },
    async submitResync() {
        if (this.savingResync) return;
        this.savingResync = true; this.resyncErrors = {}; this.resyncMessage = '';
        try {
            const response = await http('/api/markaz/resync', { method: 'POST', body: this.resync });
            this.resyncMessage = `${response.message} ${response.queued} pekerjaan ditambahkan; ${response.already_queued} sudah dalam antrean.`;
            await this.load();
        } catch (error) {
            this.resyncErrors = error.status === 422 ? validationErrors(error) : {};
            this.resyncMessage = error.data?.code === 'markaz_connection_error' ? error.data.message : errorMessage(error, 'Request belum dapat diselesaikan. Periksa antrean sebelum mencoba lagi.');
        } finally {
            this.savingResync = false;
            this.focusError('markaz-resync', this.resyncErrors);
        }
    },
});
