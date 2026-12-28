@php
    $card = 'rounded-panel border border-line bg-surface p-5 shadow-sm sm:p-6';
    $input = 'mt-2 min-h-11 w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-primary disabled:opacity-50';
    $button = 'min-h-11 rounded-lg bg-primary-hover px-4 py-2 text-sm font-semibold text-white hover:bg-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $today = now('Asia/Jakarta')->toDateString();
@endphp
<div x-data="markazIntegration(true, @js($today))" class="mt-6 space-y-5 min-w-0">
    <x-failure-banner />
    <section class="{{ $card }}" aria-label="Status integrasi Markaz" :aria-busy="loading">
        <div class="flex flex-wrap items-start justify-end gap-4">
            <button type="button" class="{{ $button }}" @click="load()" :disabled="loading" x-text="loading ? 'Mengambil data…' : 'Refresh status'">Refresh status</button>
        </div>
        <div x-failure="{ id: 'monitoring', error: loadError, retry: () => load() }" x-show="$store.failures.visible(loadError, $el)" x-cloak class="mt-3 flex flex-wrap items-center gap-3" role="alert">
            <p class="text-sm text-red-700" x-text="loadError"></p>
            <x-retry-button @click="load()" />
        </div>
        <div role="alert" class="mt-4 space-y-2" x-show="processWarnings.length">
            <template x-for="warning in processWarnings" :key="warning"><p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800" x-text="warning"></p></template>
            <p class="text-sm text-muted">Hubungi tim teknis bila berlangsung lama.</p>
        </div>
        <template x-if="integration">
            <div class="mt-5 grid gap-5 rounded-lg border border-line bg-soft p-4 sm:grid-cols-3">
                <div><h3 class="text-sm text-muted">Token</h3><p class="mt-1 font-semibold text-ink" x-text="tokenState"></p><p class="mt-1 text-sm text-muted" x-text="'Berlaku sampai: ' + date(integration.expires_at)"></p><p class="mt-1 text-sm font-medium text-red-700" x-show="integration.state === 'expired'">Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.</p></div>
                <div><h3 class="text-sm text-muted">Sinkronisasi rutin</h3><p class="mt-1 font-semibold text-ink" x-text="integration.scheduler_enabled ? 'Diaktifkan' : 'Belum diaktifkan'"></p><p class="mt-1 text-sm text-muted" x-show="!integration.configured">Alamat API belum dikonfigurasi.</p></div>
                <div><h3 class="text-sm text-muted">Antrean Markaz · semua platform</h3><p class="mt-1 font-semibold text-ink" x-text="queue ? queue.pending + ' menunggu · ' + queue.processing + ' diproses' : '—'"></p><p class="mt-1 text-sm text-muted" x-text="'Terakhir selesai: ' + date(queue?.last_success_at)"></p></div>
            </div>
        </template>
        <p class="mt-4 text-sm text-muted" x-show="integration?.last_check" x-text="integration?.last_check ? 'Cek koneksi terakhir: ' + (integration.last_check.status === 'success' ? 'berhasil' : 'gagal') + ' · ' + date(integration.last_check.checked_at) + (integration.last_check.applies_to_active_token ? ' · token tersimpan' : ' · token yang dicoba') : ''"></p>
        <p class="mt-3 text-sm text-muted" x-show="loaded && !platforms.length">Belum ada platform. Tambahkan master platform sebelum mengatur koneksi atau menarik ulang data.</p>
    </section>

    <div class="grid gap-5 xl:grid-cols-2">
        <section class="{{ $card }}" aria-labelledby="markaz-token-title">
            <h2 id="markaz-token-title" class="text-lg font-semibold text-ink">Token koneksi</h2>
            <p class="mt-1 text-sm text-muted">Token baru disimpan setelah cek koneksi berhasil. Token tersimpan tidak ditampilkan kembali. Pengingat muncul 3 hari sebelum kedaluwarsa.</p>
            <form class="mt-5 space-y-4 rounded-lg border border-line bg-soft p-4" @submit.prevent="saveToken()">
                <fieldset :disabled="savingToken || !loaded || !platforms.length" class="space-y-4">
                    <div><label for="markaz-token-token" class="text-sm font-medium text-ink">Token baru</label><input id="markaz-token-token" type="password" autocomplete="new-password" required maxlength="8192" x-model="token.token" class="{{ $input }}" :aria-invalid="!!tokenErrors.token" aria-describedby="markaz-token-token-error"><p id="markaz-token-token-error" class="mt-1 text-sm text-red-700" x-text="tokenErrors.token"></p></div>
                    <div><label for="markaz-token-expires_at" class="text-sm font-medium text-ink">Tanggal kedaluwarsa (WIB)</label><input id="markaz-token-expires_at" type="date" required min="{{ $today }}" x-model="token.expires_at" class="{{ $input }}" :aria-invalid="!!tokenErrors.expires_at" aria-describedby="markaz-token-expires_at-error"><p id="markaz-token-expires_at-error" class="mt-1 text-sm text-red-700" x-text="tokenErrors.expires_at"></p></div>
                    <div><label for="markaz-token-platform_id" class="text-sm font-medium text-ink">Platform untuk cek koneksi</label><select id="markaz-token-platform_id" required x-model="token.platform_id" class="{{ $input }}" :aria-invalid="!!tokenErrors.platform_id" aria-describedby="markaz-token-platform_id-error"><option value="">Pilih platform</option><template x-for="platform in platforms" :key="platform.id"><option :value="platform.id" x-text="platform.name"></option></template></select><p id="markaz-token-platform_id-error" class="mt-1 text-sm text-red-700" x-text="tokenErrors.platform_id"></p><p class="mt-1 text-xs text-muted">Platform ini hanya digunakan untuk cek koneksi; token berlaku untuk integrasi.</p></div>
                    <button class="{{ $button }}" type="submit" x-text="savingToken ? 'Mengecek koneksi…' : 'Simpan dan Cek Koneksi'">Simpan dan Cek Koneksi</button>
                </fieldset>
                <p role="status" class="text-sm text-ink" x-text="tokenMessage"></p>
            </form>
        </section>
        <section class="{{ $card }}" aria-labelledby="markaz-resync-title">
            <h2 id="markaz-resync-title" class="text-lg font-semibold text-ink">Tarik ulang data</h2>
            <p class="mt-1 text-sm text-muted">Maksimal 7 hari kalender dan satu permintaan aktif per platform, berlaku untuk semua akun. Sync rutin tetap prioritas. Backfill besar melalui command developer pada 01.00–04.00 WIB.</p>
            <div x-show="activeRequest" class="mt-4 rounded-lg bg-soft p-3 text-sm text-ink" role="status">
                <p x-text="activeRequest ? 'Permintaan #' + activeRequest.id + ' masih aktif, diajukan oleh ' + activeRequest.requested_by + ' untuk ' + activeRequest.date_from + ' — ' + activeRequest.date_to + '.' : ''"></p>
                <button type="button" class="mt-2 min-h-11 font-semibold text-primary-hover underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-primary" @click="openRequest(activeRequest.id)">Lihat Permintaan</button>
            </div>
            <form class="mt-5 space-y-4 rounded-lg border border-line bg-soft p-4" @submit.prevent="submitResync()">
                <fieldset :disabled="savingResync || !loaded || !platforms.length" class="space-y-4">
                    <div><label for="markaz-resync-platform_id" class="text-sm font-medium text-ink">Platform</label><select id="markaz-resync-platform_id" required x-model="resync.platform_id" class="{{ $input }}" :aria-invalid="!!resyncErrors.platform_id" aria-describedby="markaz-resync-platform_id-error"><option value="">Pilih platform</option><template x-for="platform in platforms" :key="platform.id"><option :value="platform.id" x-text="platform.name"></option></template></select><p id="markaz-resync-platform_id-error" class="mt-1 text-sm text-red-700" x-text="resyncErrors.platform_id"></p></div>
                    <div><label for="markaz-resync-dataset" class="text-sm font-medium text-ink">Data</label><select id="markaz-resync-dataset" x-model="resync.dataset" class="{{ $input }}" :aria-invalid="!!resyncErrors.dataset" aria-describedby="markaz-resync-dataset-error"><option value="both">Transaksi dan Downloader</option><option value="transaction">Transaksi</option><option value="downloader">Downloader</option></select><p id="markaz-resync-dataset-error" class="mt-1 text-sm text-red-700" x-text="resyncErrors.dataset"></p></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['date_from' => 'Tanggal mulai', 'date_to' => 'Tanggal akhir'] as $field => $label)
                            <div><label for="markaz-resync-{{ $field }}" class="text-sm font-medium text-ink">{{ $label }}</label><input id="markaz-resync-{{ $field }}" type="date" required min="2024-01-01" max="{{ $today }}" @if($field === 'date_to') :max="resyncMaxDate" @endif x-model="resync.{{ $field }}" class="{{ $input }}" :aria-invalid="!!resyncErrors.{{ $field }}" aria-describedby="markaz-resync-{{ $field }}-error"><p id="markaz-resync-{{ $field }}-error" class="mt-1 text-sm text-red-700" x-text="resyncErrors.{{ $field }}"></p></div>
                        @endforeach
                    </div>
                    <button class="{{ $button }}" type="submit" :disabled="!!activeRequest || !requestsLoaded || !!requestsError" x-text="savingResync ? 'Menyimpan permintaan…' : 'Tarik Ulang Data'">Tarik Ulang Data</button>
                </fieldset>
                <p role="status" class="text-sm text-ink" x-text="resyncMessage"></p>
                <p role="alert" class="text-sm text-red-700" x-text="resyncErrors.integration"></p>
            </form>
        </section>
    </div>

    @include('pages.settings.components.markaz-requests')

    <section class="{{ $card }} min-w-0" aria-labelledby="markaz-history-title">
        <h2 id="markaz-history-title" class="text-lg font-semibold text-ink">Riwayat teknis sinkronisasi</h2>
        <p class="mt-1 text-sm text-muted">Refresh otomatis setiap 30 detik saat tab ini aktif. Riwayat muncul setelah worker memulai pekerjaan. Waktu ditampilkan dalam WIB.</p>
        <div class="mt-4 grid gap-3 rounded-lg border border-line bg-soft p-4 sm:grid-cols-3">
            <div><label for="markaz-filter-platform" class="text-sm text-muted">Platform</label><select id="markaz-filter-platform" x-model="filters.platform_id" @change="filter()" class="{{ $input }}"><option value="">Semua platform</option><template x-for="platform in platforms" :key="platform.id"><option :value="platform.id" x-text="platform.name"></option></template></select></div>
            <div><label for="markaz-filter-dataset" class="text-sm text-muted">Data</label><select id="markaz-filter-dataset" x-model="filters.dataset" @change="filter()" class="{{ $input }}"><option value="">Semua data</option><option value="transaction">Transaksi</option><option value="downloader">Downloader</option></select></div>
            <div><label for="markaz-filter-status" class="text-sm text-muted">Status</label><select id="markaz-filter-status" x-model="filters.status" @change="filter()" class="{{ $input }}"><option value="">Semua status</option><option value="running">Berjalan</option><option value="success">Selesai</option><option value="partial">Sebagian</option><option value="failed">Gagal</option></select></div>
        </div>
        <p class="mt-5 text-sm text-muted" role="status" x-show="loading">Mengambil riwayat…</p>
        <p class="mt-5 text-sm text-muted" x-show="loaded && !loading && !records.length && !loadError">Belum ada riwayat yang sesuai filter.</p>
        <div class="mt-5 overflow-x-auto focus-visible:outline-2 focus-visible:outline-primary" tabindex="0" role="region" aria-label="Tabel riwayat sinkronisasi" x-show="records.length">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-line text-muted"><tr><th scope="col" class="py-3 pr-4">Platform / Data</th><th scope="col" class="py-3 pr-4">Periode</th><th scope="col" class="py-3 pr-4">Status</th><th scope="col" class="py-3 pr-4">Mulai / Selesai</th><th scope="col" class="py-3">Diterima / Baru / Diubah</th></tr></thead>
                <tbody><template x-for="record in records" :key="record.id"><tr class="border-b border-line align-top"><td class="py-4 pr-4"><p class="font-medium text-ink" x-text="record.platform"></p><p class="mt-1 text-muted" x-text="(record.dataset === 'transaction' ? 'Transaksi' : 'Downloader') + ' · ' + record.trigger"></p></td><td class="py-4 pr-4" x-text="record.date_from + ' — ' + record.date_to"></td><td class="max-w-64 py-4 pr-4"><p class="font-semibold" x-text="status(record.status)"></p><p class="mt-1 text-muted" x-text="record.error"></p></td><td class="py-4 pr-4"><p x-text="date(record.started_at)"></p><p class="mt-1 text-muted" x-text="date(record.finished_at)"></p></td><td class="py-4 tabular-nums" x-text="record.records_fetched + ' / ' + record.records_created + ' / ' + record.records_updated"></td></tr></template></tbody>
            </table>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3" x-show="meta">
            <p class="text-sm text-muted" x-text="meta ? 'Halaman ' + meta.current_page + ' dari ' + meta.last_page + ' · ' + meta.total + ' riwayat' : ''"></p>
            <div class="flex gap-2"><button type="button" class="{{ $button }}" @click="changePage(-1)" :disabled="loading || !meta || page <= 1">Sebelumnya</button><button type="button" class="{{ $button }}" @click="changePage(1)" :disabled="loading || !meta || page >= meta.last_page">Berikutnya</button></div>
        </div>
    </section>
</div>
