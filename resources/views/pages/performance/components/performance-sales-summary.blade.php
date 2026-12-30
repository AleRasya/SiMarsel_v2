{{--
    Ringkasan Sales (FIX-05-FE-01): Hasil Penjualan and Aktivitas Transaksi side by side when there is room, stacked
    on phones, then the supporting row. Values, comparisons and changes come from performanceSalesSummary
    (resources/js/pages/performance/sales-summary.js), which reads the page summary it is nested in; this file only
    holds the order, titles and date basis.
--}}
@php
    $blocks = [
        [
            'key' => 'sales-result',
            'title' => 'Hasil Penjualan',
            'basis' => 'Berdasarkan tanggal pembayaran',
            'metrics' => [
                ['key' => 'revenue', 'label' => 'Omzet'],
                ['key' => 'success_payments', 'label' => 'Transaksi Berhasil'],
            ],
        ],
        [
            'key' => 'transaction-activity',
            'title' => 'Aktivitas Transaksi',
            'basis' => 'Berdasarkan tanggal transaksi dibuat',
            'metrics' => [
                ['key' => 'total_checkouts', 'label' => 'Total Transaksi'],
                ['key' => 'conversion', 'label' => 'Konversi Transaksi'],
            ],
        ],
    ];

    $supporting = [
        ['key' => 'average_order_value', 'label' => 'Rata-rata Nilai Order'],
        ['key' => 'unique_buyers', 'label' => 'Pembeli Unik'],
        ['key' => 'downloaders', 'label' => 'Downloader'],
    ];
@endphp

<div x-data="performanceSalesSummary" :aria-busy="salesSummaryLoading.toString()">
    <h2 id="dashboard-sales-summary-title" class="text-base font-semibold text-ink">Ringkasan Sales</h2>
    {{-- Panel filter (header ringkas) punya salinan periode sendiri; yang ini disembunyikan selama panel terbuka. --}}
    <div x-show="!filterPanelOpen">
        @include('pages.performance.components.performance-period', ['prefix' => 'summary', 'class' => 'mt-1'])
    </div>
    <p x-show="salesComparisonNote" x-cloak class="mt-1 text-xs text-muted" x-text="salesComparisonNote"></p>

    {{-- Data kosong untuk filter ini: pesannya milik Ringkasan Sales, bukan banner di bawah filter. --}}
    <x-state-notice tone="empty" show="emptyMessage" message="emptyMessage" class="mt-3" />

    <x-failure-notice class="mt-3" id="summary" error="salesSummaryError" retry="retrySalesSummary()" show="!salesSummaryLoading" />

    <div x-show="salesSummaryLoading || !salesSummaryError">
        <div class="mt-3 grid gap-4 lg:grid-cols-2">
            @foreach ($blocks as $block)
                <section
                    data-sales-summary-block="{{ $block['key'] }}"
                    class="min-w-0 rounded-panel border border-line bg-surface p-4 shadow-sm"
                    aria-labelledby="sales-summary-{{ $block['key'] }}-title"
                >
                    <h3 id="sales-summary-{{ $block['key'] }}-title" class="text-sm font-semibold text-ink">{{ $block['title'] }}</h3>
                    <p class="mt-0.5 text-xs text-muted">{{ $block['basis'] }}</p>

                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach ($block['metrics'] as $metric)
                            @include('pages.performance.components.sales-summary-card', ['metric' => $metric])
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div data-sales-summary-block="supporting" class="mt-4 grid gap-3 sm:grid-cols-3">
            @foreach ($supporting as $metric)
                @include('pages.performance.components.sales-summary-card', ['metric' => $metric, 'framed' => true])
            @endforeach
        </div>
    </div>
</div>
