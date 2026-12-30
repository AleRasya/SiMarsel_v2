@extends('layouts.dashboard')

@section('title', 'Dashboard')
@push('scripts')
    @vite('resources/js/pages/performance/index.js')
@endpush

@php
    $card = 'rounded-panel border border-line bg-surface shadow-sm';
    $exportButton = 'inline-flex h-9 items-center justify-center rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

    $failureLabels = [
        'summary' => 'Ringkasan Sales',
        'trend' => 'Analisis Tren & Performa',
        'contribution' => 'Kontribusi Platform',
        'downloader' => 'Downloader',
        'status' => 'Status Transaksi',
        'product-type' => 'Perdana vs Perpanjangan',
        'payment' => 'Metode Pembayaran',
        'products' => 'Performa Produk',
        'hourly' => 'Jam Ramai Pembelian',
        'transactions' => 'Daftar Transaksi',
        'transaction-options' => 'Pilihan filter transaksi',
    ];

    $failureLabelsJs = \Illuminate\Support\Js::from($failureLabels);
    $failureMessage = "'Gagal mengambil data: ' + \$store.failures.failedLabels(\$el, {$failureLabelsJs}).join(', ') + '.'";

    $platformOptions = $platforms->map(fn ($platform) => ['value' => $platform->slug, 'label' => $platform->name])->values();
@endphp

@section('page')
    {{-- dashboardFilter owns the global filter; performanceSummary and every section listen to performance-filter,
         and performanceSummary hands the resolved period of its response back through performance-period. --}}
    <div x-data="dashboardFilter(@js($platformOptions))" @performance-period="receivePeriod($event.detail)" class="min-w-0">
        <div x-data="performanceSummary" @performance-filter.window="loadSummary($event.detail)" class="min-w-0">
            <div x-data="dashboardShell" class="min-w-0">
                @include('pages.performance.components.dashboard-compact-header')

                {{-- 1. Header & Filter --}}
                <header x-ref="pageHeader" class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-ink">Dashboard</h1>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted">
                            <span>Pantau penjualan dan transaksi per platform.</span>
                        </p>
                    </div>
                </header>

                {{-- Export Data (FIX-14 / Item 11): follows the filter, the trend grouping and the Jam Ramai day. --}}
                <section
                    x-data="dashboardReportExport"
                    @performance-filter.window="resetReportChoices()"
                    @performance-trend-granularity.window="rememberGranularity($event.detail)"
                    @performance-purchase-day.window="rememberDay($event.detail)"
                    data-dashboard-section="filter"
                    class="{{ $card }} relative mt-5 p-4"
                    aria-labelledby="filter-title"
                >
                    <h2 id="filter-title" class="sr-only">Filter</h2>

                    <div>
                        @include('pages.performance.components.performance-filter', [
                            'prefix' => 'filter',
                            'statusShown' => '!filterPanelOpen',
                            'bar' => true,
                            'actions' => view('pages.performance.components.filter-actions', ['exportButton' => $exportButton]),
                        ])
                    </div>

                    <p x-show="exportMessage" x-cloak class="mt-2 text-xs sm:text-right" :class="exportFailed ? 'font-semibold text-red-600' : 'text-muted'" :role="exportFailed ? 'alert' : 'status'" x-text="exportMessage"></p>
                </section>

                {{-- Kegagalan beberapa bagian sekaligus: tepat di bawah filter, di atas data yang terdampak. --}}
                <x-failure-banner
                    class="mt-4"
                    :failure-message="$failureMessage"
                />

                {{-- 2. Ringkasan Sales: Hasil Penjualan, Aktivitas Transaksi and the supporting row (FIX-05-FE-01). --}}
                <section data-dashboard-section="sales-summary" class="mt-6 min-w-0" aria-labelledby="dashboard-sales-summary-title">
                    @include('pages.performance.components.performance-sales-summary')
                </section>

                {{-- 3. Tren dan Performa: combined Omzet and transaction chart (FIX-06-FE-01). --}}
                <section data-dashboard-section="trend" class="{{ $card }} mt-4 p-5" aria-labelledby="performance-trend-title">
                    @include('pages.performance.components.performance-trend')
                </section>

                {{-- 4. Kontribusi Platform --}}
                <section data-dashboard-section="platform-contribution" class="{{ $card }} mt-4 p-5" aria-labelledby="performance-contribution-title">
                    @include('pages.performance.components.performance-contribution')
                </section>

                {{-- 5. Downloader: line chart and Lihat Rincian table (FIX-08-FE-01). --}}
                <section data-dashboard-section="downloader" class="{{ $card }} mt-4 min-w-0 p-5" aria-labelledby="dashboard-downloader-title">
                    @include('pages.performance.components.performance-downloader')
                </section>

                {{-- 6. Status Transaksi & Perdana vs Perpanjangan (FIX-09): side by side when there is room, stacked on phones. --}}
                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <section data-dashboard-section="transaction-status" class="{{ $card }} min-w-0 p-5" aria-labelledby="dashboard-transaction-status-title">
                        @include('pages.performance.components.performance-transaction-status')
                    </section>

                    <section data-dashboard-section="product-type" class="{{ $card }} min-w-0 p-5" aria-labelledby="dashboard-product-type-title">
                        @include('pages.performance.components.performance-product-type')
                    </section>
                </div>

                {{-- 7. Metode Pembayaran --}}
                <section data-dashboard-section="payment-method" class="{{ $card }} mt-4 p-5" aria-labelledby="performance-payment-method-title">
                    @include('pages.performance.components.performance-payment-method')
                </section>

                {{-- 8. Performa Produk: eight columns with search, sort, pagination and status details (FIX-11-FE-01). --}}
                <section data-dashboard-section="product-performance" class="{{ $card }} mt-4 min-w-0 p-5" aria-labelledby="dashboard-product-performance-title">
                    @include('pages.performance.components.performance-product-performance')
                </section>

                {{-- 9. Jam Ramai Pembelian --}}
                <section data-dashboard-section="purchase-time" class="{{ $card }} mt-4 p-5" aria-labelledby="performance-purchase-time-title">
                    @include('pages.performance.components.performance-purchase-time')
                </section>

                {{-- 10. Daftar Transaksi: Export Daftar Transaksi lives in this section (FIX-14-FE-01). --}}
                <section data-dashboard-section="transactions" class="{{ $card }} mt-4 min-w-0 p-5" aria-labelledby="dashboard-transactions-title">
                    @include('pages.performance.components.performance-transactions')
                </section>
            </div>
        </div>
    </div>
@endsection
