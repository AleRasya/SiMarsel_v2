{{--
    Status Transaksi (FIX-09-FE-01): five horizontal bars in the order Success, Pending, Expired, Canceled, Failed,
    the purchases and claims next to each bar, a detail with Nilai Pesanan (Nominal Bersih) on focus or tap, the Tidak
    Berhasil subtotal and Tampilkan Pembanding. Values come from performanceTransactionStatus
    (resources/js/pages/performance/transaction-status.js).
--}}
@php
    $detail = 'mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 rounded-lg border border-line bg-soft px-3 py-2.5 text-xs sm:grid-cols-3';
@endphp

<div
    x-data="performanceTransactionStatus"
    @performance-filter.window="applyStatusFilter($event.detail)"
    :aria-busy="statusLoading.toString()"
    class="min-w-0"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <h2 id="dashboard-transaction-status-title" class="text-base font-semibold text-ink">Status Transaksi</h2>

        @include('pages.performance.components.composition-comparison-toggle', [
            'shown' => 'statusComparisonShown',
            'toggle' => 'toggleStatusComparison()',
            'controls' => 'transaction-status-chart',
            'chart' => 'Status Transaksi',
        ])
    </div>

    <p
        x-show="statusComparisonVisible && statusComparisonNote"
        x-cloak
        class="mt-2 text-xs text-muted"
        x-text="statusComparisonNote"
    ></p>

    {{-- Loading --}}
    <div x-show="statusState === 'loading'" class="relative mt-4 h-64 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'true'])
    </div>

    {{-- Error --}}
    <div x-failure="{ id: 'status', error: statusState === 'error' ? statusError : '', retry: () => loadStatus() }" x-show="statusState === 'error' && $store.failures.visible(statusError, $el)" x-cloak class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3" role="alert">
        <p class="text-sm text-red-700" x-text="statusError"></p>
        <x-retry-button class="mt-3" @click="loadStatus()" />
    </div>

    {{-- Chart --}}
    <div x-show="statusState === 'ready'" x-cloak class="relative mt-4">
        @include('pages.performance.components.loading-spinner', ['show' => 'statusLoading'])

        @include('pages.performance.components.composition-legend', [
            'visible' => 'statusComparisonVisible',
            'message' => 'statusComparisonMessage',
        ])

        <ul id="transaction-status-chart" class="mt-3 space-y-3" aria-label="Grafik Status Transaksi">
            <template x-for="bar in statusBars" :key="bar.key">
                <li>
                    <button
                        type="button"
                        class="block w-full rounded-lg px-1 py-1 text-left hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :aria-expanded="isStatusDetailOpen(bar.key).toString()"
                        :aria-controls="`transaction-status-detail-${bar.key}`"
                        @focus="openStatusDetail(bar.key)"
                        @click="openStatusDetail(bar.key)"
                    >
                        <span class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                            <span class="font-semibold text-ink" x-text="bar.label"></span>
                            <span class="performance-value text-ink">
                                <span class="font-semibold" x-text="bar.value"></span>
                                <span x-show="bar.share && bar.value !== '—'" class="text-muted" aria-hidden="true">·</span>
                                <span class="text-muted" x-show="bar.value !== '—'" x-text="bar.share"></span>
                            </span>
                        </span>
                        <span class="mt-1.5 block h-3 overflow-hidden rounded-full bg-soft" aria-hidden="true">
                            <span class="block h-full rounded-full bg-primary" :style="{ width: bar.width }"></span>
                        </span>
                        <span x-show="statusComparisonVisible" x-cloak class="mt-1 block h-1.5 overflow-hidden rounded-full bg-soft" aria-hidden="true">
                            <span class="block h-full rounded-full bg-slate-400" :style="{ width: bar.comparison.width }"></span>
                        </span>
                        <span x-show="bar.breakdown" class="performance-value mt-1 block text-xs text-muted" x-text="bar.breakdown"></span>
                    </button>

                    <dl
                        x-show="isStatusDetailOpen(bar.key)"
                        x-cloak
                        :id="`transaction-status-detail-${bar.key}`"
                        class="{{ $detail }}"
                        :aria-label="`Detail ${bar.label}`"
                    >
                        <div>
                            <dt class="text-muted">Jumlah</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.value"></dd>
                        </div>
                        <div>
                            <dt class="text-muted">Porsi</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.share"></dd>
                        </div>
                        <div>
                            <dt class="text-muted">Pembelian</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.purchases"></dd>
                        </div>
                        <div>
                            <dt class="text-muted">Klaim</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.claims"></dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-muted" x-text="statusNominalLabel"></dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.nominal"></dd>
                        </div>
                        <div x-show="statusComparisonVisible">
                            <dt class="text-muted">Porsi Pembanding</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.comparison.share"></dd>
                        </div>
                        <div x-show="statusComparisonVisible" class="col-span-2">
                            <dt class="text-muted">Perubahan Porsi</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.comparison.change"></dd>
                        </div>
                    </dl>
                </li>
            </template>
        </ul>

        {{-- Tidak Berhasil: Expired + Canceled + Failed, claims included. --}}
        <div data-transaction-status-subtotal class="mt-4 rounded-lg border border-line px-3 py-2.5">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                <span class="font-semibold text-ink" x-text="statusSubtotal.label"></span>
                <span class="performance-value text-ink">
                    <span class="font-semibold" x-text="statusSubtotal.value"></span>
                    <span x-show="statusSubtotal.share && statusSubtotal.value !== '—'" class="text-muted" aria-hidden="true">·</span>
                    <span class="text-muted" x-show="statusSubtotal.value !== '—'" x-text="statusSubtotal.share"></span>
                </span>
            </div>
            <dl x-show="statusComparisonVisible" x-cloak class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                <div class="flex gap-1">
                    <dt class="text-muted">Porsi Pembanding:</dt>
                    <dd class="performance-value font-semibold text-ink" x-text="statusSubtotal.comparison.share"></dd>
                </div>
                <div class="flex gap-1">
                    <dt class="text-muted">Perubahan Porsi:</dt>
                    <dd class="performance-value font-semibold text-ink" x-text="statusSubtotal.comparison.change"></dd>
                </div>
            </dl>
        </div>

        <p x-show="statusUnknownNote" x-cloak class="mt-3 text-xs text-muted" x-text="statusUnknownNote"></p>
    </div>
</div>
