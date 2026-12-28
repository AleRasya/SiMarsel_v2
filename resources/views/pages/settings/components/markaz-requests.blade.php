<section class="{{ $card }} min-w-0" aria-labelledby="markaz-requests-title" :aria-busy="requestsLoading">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div><h2 id="markaz-requests-title" class="text-lg font-semibold text-ink">Daftar permintaan manual resync</h2><p class="mt-1 text-sm text-muted">Satu baris mewakili satu pengajuan. Progres dihitung dari pekerjaan, bukan jumlah percobaan retry. Refresh otomatis saat tab aktif.</p></div>
        <button type="button" class="{{ $button }}" @click="loadRequests()" :disabled="requestsLoading">Refresh permintaan</button>
    </div>
    <div class="mt-4 rounded-lg border border-line bg-soft p-4 [&>label]:block [&>select]:max-w-sm"><label for="markaz-request-platform" class="text-sm text-muted">Platform permintaan</label><select id="markaz-request-platform" x-model="requestsPlatform" @change="filterRequests()" class="{{ $input }}"><option value="">Semua platform</option><template x-for="platform in platforms" :key="platform.id"><option :value="platform.id" x-text="platform.name"></option></template></select></div>
    <div x-failure="{ id: 'requests', error: requestsError, retry: () => loadRequests() }" x-show="$store.failures.visible(requestsError, $el)" x-cloak class="mt-4 flex flex-wrap items-center gap-3" role="alert">
        <p class="text-sm text-red-700" x-text="requestsError"></p>
        <x-retry-button @click="loadRequests()" />
    </div>
    <p role="status" class="mt-4 text-sm text-muted" x-show="requestsLoading">Mengambil daftar permintaan…</p>
    <p class="mt-4 text-sm text-muted" x-show="requestsLoaded && !requestsLoading && !requestsError && !requests.length">Belum ada permintaan yang sesuai filter. Ajukan melalui form Tarik Ulang Data.</p>
    <div class="mt-4 overflow-x-auto focus-visible:outline-2 focus-visible:outline-primary" tabindex="0" role="region" aria-label="Tabel permintaan manual resync" x-show="requests.length">
        <table class="w-full min-w-[900px] text-left text-sm">
            <thead class="border-b border-line text-muted"><tr><th scope="col" class="py-3 pr-4">Permintaan / Platform</th><th scope="col" class="py-3 pr-4">Data / Periode</th><th scope="col" class="py-3 pr-4">Diajukan oleh / Waktu</th><th scope="col" class="py-3 pr-4">Status / Progres</th><th scope="col" class="py-3">Aksi</th></tr></thead>
            <tbody><template x-for="request in requests" :key="request.id"><tr class="border-b border-line align-top"><td class="py-4 pr-4"><p class="font-medium text-ink" x-text="'#' + request.id"></p><p class="mt-1" x-text="request.platform"></p></td><td class="py-4 pr-4"><p x-text="datasetName(request.dataset)"></p><p class="mt-1 text-muted" x-text="request.date_from + ' — ' + request.date_to"></p></td><td class="py-4 pr-4"><p x-text="request.requested_by"></p><p class="mt-1 text-muted" x-text="date(request.created_at)"></p></td><td class="py-4 pr-4"><p class="font-semibold" x-text="requestLabel(request)"></p><p class="mt-1 max-w-xs text-amber-800" x-show="request.expired" x-text="expiredMessage"></p><p class="mt-1 tabular-nums" x-text="request.succeeded + ' dari ' + request.total + ' pekerjaan berhasil'"></p><p class="mt-1 text-red-700" x-show="request.failed" x-text="request.failed + ' pekerjaan gagal'"></p></td><td class="py-4"><button type="button" :id="'markaz-request-' + request.id" class="min-h-11 rounded-lg px-2 font-semibold text-primary-hover underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-primary" @click="openRequest(request.id)" :aria-expanded="selectedRequest === request.id" aria-controls="markaz-request-detail">Lihat Rincian<span class="sr-only" x-text="' permintaan ' + request.id"></span></button></td></tr></template></tbody>
        </table>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3" x-show="requestsMeta">
        <p class="text-sm text-muted" x-text="requestsMeta ? 'Halaman ' + requestsMeta.current_page + ' dari ' + requestsMeta.last_page + ' · ' + requestsMeta.total + ' permintaan' : ''"></p>
        <div class="flex gap-2"><button type="button" class="{{ $button }}" @click="pageRequests(-1)" :disabled="requestsLoading || !!requestsError || requestsPage <= 1">Sebelumnya</button><button type="button" class="{{ $button }}" @click="pageRequests(1)" :disabled="requestsLoading || !!requestsError || !requestsMeta || requestsPage >= requestsMeta.last_page">Berikutnya</button></div>
    </div>

    <section id="markaz-request-detail" x-ref="requestDetail" tabindex="-1" x-show="selectedRequest !== null" class="mt-6 border-t border-line pt-5 focus-visible:outline-2 focus-visible:outline-primary" aria-labelledby="markaz-request-detail-title" :aria-busy="detailLoading">
        <div class="flex flex-wrap items-center justify-between gap-3"><h3 id="markaz-request-detail-title" class="text-base font-semibold text-ink" x-text="'Rincian permintaan #' + selectedRequest"></h3><button type="button" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-primary-hover focus-visible:outline-2 focus-visible:outline-primary" @click="closeRequest()">Tutup Rincian</button></div>
        <p role="status" class="mt-3 text-sm text-muted" x-show="detailLoading">Mengambil rincian…</p>
        <p role="alert" class="mt-3 text-sm text-red-700" x-show="detailError" x-text="detailError"></p>
        <button type="button" class="{{ $button }} mt-3" x-show="detailError" @click="openRequest(selectedRequest)">Coba Lagi</button>
        <template x-if="detail"><div>
            <p class="mt-3 text-sm text-muted" x-text="detail.platform + ' · ' + requestLabel(detail) + ' · Cycle ' + date(detail.cycle_at)"></p>
            <p class="mt-2 text-sm font-medium text-amber-800" x-show="detail.expired" x-text="expiredMessage"></p>
            <p class="mt-1 text-sm text-muted" x-text="'Mulai: ' + date(detail.started_at) + ' · Selesai: ' + date(detail.finished_at)"></p>
            <p class="mt-2 text-sm text-muted" x-show="detail.status === 'partial' || detail.status === 'failed'">Periksa pekerjaan gagal di bawah. Setelah penyebabnya diperbaiki, ajukan kembali tanggal yang gagal melalui form. Pekerjaan yang berhasil tidak perlu diulang.</p>
            <ul class="mt-4 divide-y divide-line"><template x-for="unit in detail.units" :key="unit.id"><li class="py-4">
                <div class="flex flex-wrap justify-between gap-2"><p class="text-sm font-medium text-ink" x-text="datasetName(unit.dataset) + ' · ' + unit.date_from + ' — ' + unit.date_to"></p><p class="text-sm font-semibold text-ink" x-text="unitStatus(unit)"></p></div>
                <p class="mt-1 text-xs text-muted" x-text="'Mulai: ' + date(unit.started_at) + ' · Selesai: ' + date(unit.finished_at)"></p>
                <p class="mt-2 text-sm text-muted" x-show="!unit.logs.length" x-text="unit.status === 'failed' ? 'Pekerjaan berakhir sebelum menghasilkan log lengkap. Periksa worker atau antrean sebelum mengajukan ulang.' : 'Pekerjaan belum dimulai. Menunggu antrean setelah sync rutin.'"></p>
                <ol class="mt-2 space-y-2"><template x-for="(log, index) in unit.logs" :key="log.id"><li class="rounded-lg bg-soft p-3 text-sm text-ink"><p x-text="'Percobaan ' + (index + 1) + ' · ' + status(log.status) + ' · ' + date(log.started_at)"></p><p class="mt-1 tabular-nums" x-text="'Diterima ' + log.records_fetched + ' · Baru ' + log.records_created + ' · Diubah ' + log.records_updated"></p><p class="mt-1 text-muted" x-show="log.error" x-text="log.error"></p></li></template></ol>
            </li></template></ul>
        </div></template>
    </section>
</section>
