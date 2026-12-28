{{--
    Perdana vs Perpanjangan (FIX-09-FE-02): horizontal bars of Transaksi Berhasil or Omzet, a detail on focus or tap,
    Konversi per type under the chart and Tampilkan Pembanding. Values come from performanceProductType
    (resources/js/pages/performance/product-type.js).
--}}
@php
    $group = 'inline-flex h-9 max-w-full shrink-0 items-center gap-0.5 overflow-x-auto rounded-lg border border-line bg-soft p-0.5';
    $pill = 'inline-flex h-8 shrink-0 items-center rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-primary';
    $detail = 'mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 rounded-lg border border-line bg-soft px-3 py-2.5 text-xs';
@endphp

<div
    x-data="performanceProductType"
    @performance-filter.window="applyProductTypeFilter($event.detail)"
    :aria-busy="productTypeLoading.toString()"
    class="min-w-0"
>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <h2 id="dashboard-product-type-title" class="text-base font-semibold text-ink">Perdana vs Perpanjangan</h2>

        @include('pages.performance.components.composition-comparison-toggle', [
            'shown' => 'productTypeComparisonShown',
            'toggle' => 'toggleProductTypeComparison()',
            'controls' => 'product-type-chart',
            'chart' => 'Perdana vs Perpanjangan',
        ])
    </div>

    <p
        x-show="productTypeComparisonVisible && productTypeComparisonNote"
        x-cloak
        class="mt-2 text-xs text-muted"
        x-text="productTypeComparisonNote"
    ></p>

    <div class="{{ $group }} mt-3" role="radiogroup" aria-label="Metrik Perdana vs Perpanjangan">
        <template x-for="metric in productTypeMetrics" :key="metric.value">
            <button
                type="button"
                role="radio"
                class="{{ $pill }}"
                :class="isProductTypeMetric(metric.value) ? 'bg-white text-ink shadow-sm' : 'text-muted hover:text-ink'"
                :aria-checked="isProductTypeMetric(metric.value).toString()"
                @click="setProductTypeMetric(metric.value)"
                x-text="metric.label"
            ></button>
        </template>
    </div>

    {{-- Loading --}}
    <div x-show="productTypeState === 'loading'" class="relative mt-4 h-64 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'true'])
    </div>

    {{-- Error --}}
    <div x-failure="{ id: 'product-type', error: productTypeState === 'error' ? productTypeError : '', retry: () => loadProductType() }" x-show="productTypeState === 'error' && $store.failures.visible(productTypeError, $el)" x-cloak class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3" role="alert">
        <p class="text-sm text-red-700" x-text="productTypeError"></p>
        <x-retry-button class="mt-3" @click="loadProductType()" />
    </div>

    {{-- Chart --}}
    <div x-show="productTypeState === 'ready'" x-cloak class="relative mt-4">
        @include('pages.performance.components.loading-spinner', ['show' => 'productTypeLoading'])

        @include('pages.performance.components.composition-legend', [
            'visible' => 'productTypeComparisonVisible',
            'message' => 'productTypeComparisonMessage',
        ])

        <ul id="product-type-chart" class="mt-3 space-y-3" aria-label="Grafik Perdana vs Perpanjangan">
            <template x-for="bar in productTypeBars" :key="bar.id">
                <li>
                    <button
                        type="button"
                        class="block w-full rounded-lg px-1 py-1 text-left hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :aria-expanded="isProductTypeDetailOpen(bar.id).toString()"
                        :aria-controls="`product-type-detail-${bar.id}`"
                        @focus="openProductTypeDetail(bar.id)"
                        @click="openProductTypeDetail(bar.id)"
                    >
                        <span class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                            <span class="font-semibold text-ink" x-text="bar.name"></span>
                            <span class="performance-value text-ink">
                                <span class="font-semibold" x-text="bar.value"></span>
                                <span x-show="bar.share && bar.value !== '—'" class="text-muted" aria-hidden="true">·</span>
                                <span class="text-muted" x-show="bar.value !== '—'" x-text="bar.share"></span>
                            </span>
                        </span>
                        <span class="mt-1.5 block h-3 overflow-hidden rounded-full bg-soft" aria-hidden="true">
                            <span class="block h-full rounded-full bg-primary" :style="{ width: bar.width }"></span>
                        </span>
                        <span x-show="productTypeComparisonVisible" x-cloak class="mt-1 block h-1.5 overflow-hidden rounded-full bg-soft" aria-hidden="true">
                            <span class="block h-full rounded-full bg-slate-400" :style="{ width: bar.comparison.width }"></span>
                        </span>
                    </button>

                    <dl
                        x-show="isProductTypeDetailOpen(bar.id)"
                        x-cloak
                        :id="`product-type-detail-${bar.id}`"
                        class="{{ $detail }}"
                        :aria-label="`Detail ${bar.name}`"
                    >
                        <div>
                            <dt class="text-muted" x-text="bar.metric"></dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.value"></dd>
                        </div>
                        <div>
                            <dt class="text-muted">Porsi</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.share"></dd>
                        </div>
                        <div x-show="productTypeComparisonVisible">
                            <dt class="text-muted">Porsi Pembanding</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.comparison.share"></dd>
                        </div>
                        <div x-show="productTypeComparisonVisible" class="col-span-2">
                            <dt class="text-muted">Perubahan Porsi</dt>
                            <dd class="performance-value font-semibold text-ink" x-text="bar.comparison.change"></dd>
                        </div>
                    </dl>
                </li>
            </template>
        </ul>

        {{-- Konversi per type: created-date group, independent of the bar metric. --}}
        <div data-product-type-conversion class="mt-4 border-t border-line pt-3">
            <h3 class="text-sm font-semibold text-ink">Konversi per Tipe</h3>

            <dl class="mt-2 space-y-2 text-sm">
                <template x-for="conversion in productTypeConversions" :key="conversion.id">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                        <dt class="text-label" x-text="conversion.name"></dt>
                        <dd class="performance-value text-right">
                            <span class="font-semibold text-ink" x-text="conversion.value"></span>
                            <span x-show="conversion.detail" class="block text-xs text-muted" x-text="conversion.detail"></span>
                            <span x-show="conversion.note" x-cloak class="mt-0.5 inline-flex rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800" x-text="conversion.note"></span>
                        </dd>
                    </div>
                </template>
            </dl>
        </div>
    </div>
</div>
