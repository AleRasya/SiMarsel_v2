import { http, errorMessage, validationErrors } from '../../http';

export const markazIntegration = (initiallyActive = false, today = '') => ({
    active: initiallyActive, loaded: false, loading: false, loadError: '',
    integration: null, queue: null, platforms: [], records: [], meta: null,
    filters: { platform_id: '', dataset: '', status: '' }, page: 1,
    token: { token: '', expires_at: '', platform_id: '' },
    resync: { platform_id: '', dataset: 'both', date_from: '', date_to: '' },
    savingToken: false, savingResync: false, tokenErrors: {}, resyncErrors: {},
    tokenMessage: '', resyncMessage: '', requestId: 0, timer: null, inflight: null, onVisible: null,
    requests: [], activeRequests: [], requestsMeta: null, requestsPage: 1, requestsPlatform: '',
    requestsLoading: false, requestsLoaded: false, requestsError: '', requestsVersion: 0,
    selectedRequest: null, detail: null, detailLoading: false, detailError: '', detailVersion: 0,
    init() {
        if (this.active) this.load();
        this.timer = setInterval(() => {
            if (this.active && !document.hidden && !this.loading) this.load();
        }, 30000);
        // A request may finish while the tab is hidden; show its status as soon as the page is visible again.
        this.onVisible = () => { if (this.active && !document.hidden) this.load(); };
        document.addEventListener('visibilitychange', this.onVisible);
    },
    destroy() {
        clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.onVisible);
        this.token.token = '';
    },
    activate(tab) { this.active = tab === 'markaz'; if (this.active && !this.loaded) this.load(); },
    // The same monitoring and request-list query already in flight is shared instead of fetched twice.
    load() {
        const key = JSON.stringify([this.page, this.filters, this.requestsPage, this.requestsPlatform]);
        if (this.inflight?.key === key) return this.inflight.promise;
        const promise = this.fetchAll().finally(() => { if (this.inflight?.promise === promise) this.inflight = null; });
        this.inflight = { key, promise };
        return promise;
    },
    async fetchAll() {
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
            if (id === this.requestId) this.loadError = errorMessage(error, 'Monitoring belum bisa ditampilkan. Coba refresh.');
        } finally {
            if (id === this.requestId) {
                this.loading = false;
                await this.loadRequests();
                if (this.selectedRequest !== null) await this.openRequest(this.selectedRequest, false);
            }
        }
    },
    filter() { this.page = 1; this.load(); },
    changePage(step) { this.page += step; this.load(); },
    date(value) {
        return value ? new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) + ' WIB' : '—';
    },
    status(value) { return ({ running: 'Berjalan', success: 'Selesai', partial: 'Sebagian', failed: 'Gagal' })[value] ?? value; },
    requestLabel(request) { return request.expired ? 'Kedaluwarsa' : this.requestStatus(request.status); },
    get expiredMessage() { return 'Permintaan tarik ulang kedaluwarsa karena melewati batas waktu. Ajukan ulang setelah sinkronisasi kembali berjalan.'; },
    // The scheduler and the worker report liveness separately, so each stopped process gets its own warning.
    get processWarnings() {
        if (!this.queue?.scheduler) return [];
        return [
            ...(this.queue.scheduler.alive ? [] : ['Penjadwalan sinkronisasi sedang tidak berjalan. Permintaan baru mungkin tertunda.']),
            ...(this.queue.worker.alive ? [] : ['Pemrosesan sinkronisasi sedang tidak berjalan. Permintaan yang sudah masuk mungkin tertunda.']),
        ];
    },
    requestStatus(value) { return ({ queued: 'Menunggu', running: 'Diproses', success: 'Selesai', partial: 'Selesai Sebagian', failed: 'Gagal' })[value] ?? value; },
    unitStatus(unit) { return unit.status === 'queued' ? (unit.started_at ? 'Menunggu retry' : (unit.dispatched_at ? 'Menunggu' : 'Menunggu pengantrean')) : this.status(unit.status); },
    datasetName(value) { return ({ transaction: 'Transaksi', downloader: 'Downloader', both: 'Transaksi + Downloader' })[value] ?? value; },
    get activeRequest() { return this.activeRequests.find((request) => String(request.platform_id) === String(this.resync.platform_id)) ?? null; },
    get resyncMaxDate() {
        if (!this.resync.date_from) return today;
        const end = new Date(`${this.resync.date_from}T00:00:00Z`);
        if (Number.isNaN(end.getTime())) return today;
        end.setUTCDate(end.getUTCDate() + 6);
        const maximum = end.toISOString().slice(0, 10);
        return today && today < maximum ? today : maximum;
    },
    async loadRequests(page = this.requestsPage) {
        const version = ++this.requestsVersion;
        this.requestsLoading = true; this.requestsError = '';
        const params = new URLSearchParams({ page });
        if (this.requestsPlatform) params.set('platform_id', this.requestsPlatform);
        try {
            const response = await http(`/api/markaz/requests?${params}`);
            if (version !== this.requestsVersion) return;
            this.requests = response.data ?? []; this.activeRequests = response.active_requests ?? [];
            this.requestsMeta = response.meta; this.requestsLoaded = true;
            this.requestsPage = response.meta?.current_page ?? page;
        } catch (error) {
            if (version === this.requestsVersion) this.requestsError = errorMessage(error, 'Daftar permintaan belum bisa ditampilkan. Coba lagi.');
        } finally { if (version === this.requestsVersion) this.requestsLoading = false; }
    },
    filterRequests() { this.requestsPage = 1; this.loadRequests(); },
    pageRequests(step) { return this.loadRequests(this.requestsPage + step); },
    async openRequest(id, focus = true) {
        const version = ++this.detailVersion;
        if (this.selectedRequest !== id) this.detail = null;
        this.selectedRequest = id; this.detailLoading = true; this.detailError = '';
        try {
            const response = await http(`/api/markaz/requests/${id}`);
            if (version !== this.detailVersion) return;
            this.detail = response.data;
            if (focus) this.$nextTick(() => this.$refs.requestDetail?.focus());
        } catch (error) {
            if (version === this.detailVersion) this.detailError = errorMessage(error, 'Rincian pekerjaan belum bisa ditampilkan. Coba lagi.');
        } finally { if (version === this.detailVersion) this.detailLoading = false; }
    },
    closeRequest() {
        const id = this.selectedRequest;
        this.detailVersion++; this.selectedRequest = null; this.detail = null; this.detailError = '';
        this.$nextTick(() => this.$root.querySelector(`#markaz-request-${id}`)?.focus());
    },
    get tokenState() { return ({ missing: 'Belum ada token', expired: 'Token kedaluwarsa', expiring: 'Token segera kedaluwarsa', active: 'Token tersimpan' })[this.integration?.state] ?? 'Mengambil status token…'; },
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
            this.tokenMessage = error.data?.code === 'markaz_connection_error' ? error.data.message : errorMessage(error, 'Token belum bisa disimpan. Refresh status sebelum mencoba lagi.');
            await this.load();
        } finally {
            this.savingToken = false;
            this.focusError('markaz-token', this.tokenErrors);
        }
    },
    async submitResync() {
        if (this.savingResync) return;
        if (this.activeRequest) {
            this.resyncMessage = `Platform ini masih memiliki permintaan aktif #${this.activeRequest.id}. Lihat daftar permintaan.`;
            return;
        }
        this.savingResync = true; this.resyncErrors = {}; this.resyncMessage = '';
        try {
            const response = await http('/api/markaz/resync', { method: 'POST', body: this.resync });
            this.resyncMessage = `Permintaan #${response.request_id} tersimpan dengan ${response.queued} pekerjaan. Pantau hasilnya di daftar permintaan.`;
            this.requestsPage = 1;
            await this.load();
            await this.openRequest(response.request_id);
        } catch (error) {
            this.resyncErrors = error.status === 422 ? validationErrors(error) : {};
            this.resyncMessage = ['markaz_connection_error', 'markaz_manual_dispatch_error'].includes(error.data?.code) ? error.data.message : errorMessage(error, 'Request belum bisa diselesaikan. Periksa daftar permintaan sebelum mencoba lagi.');
            await this.loadRequests();
        } finally {
            this.savingResync = false;
            this.focusError('markaz-resync', this.resyncErrors);
        }
    },
});
