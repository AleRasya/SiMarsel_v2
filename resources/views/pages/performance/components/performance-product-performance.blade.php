{{--
    Performa Produk (FIX-11-FE-01): search and sort above the table, eight columns in a fixed order with the platform
    under each product, a Rincian control per product (Rincian Total and Rincian Tidak Berhasil) and pagination under
    the table. The search, sort and page only reload this table. Columns, values, details and pages come from
    performanceProductPerformance (resources/js/pages/performance/product-performance.js).
--}}
@php
    $label = 'mb-1.5 block text-xs font-semibold text-label';
    $control = 'h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none';
    $chevron = 'pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-label';
    $button = 'inline-flex h-9 shrink-0 items-center justify-center rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $detailToggle = 'mt-1.5 inline-flex items-center gap-1 rounded-md text-xs font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

<div
    x-data="performanceProductPerformance"
    @performance-filter.window="applyProductFilter($event.detail)"
    :aria-busy="productLoading.toString()"
    class="min-w-0"
>
    <h2 id="dashboard-product-performance-title" class="text-base font-semibold text-ink">Performa Produk</h2>

    {{-- Search and sort: local to this table. --}}
    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="w-full sm:max-w-xs">
            <label for="product-performance-search" class="{{ $label }}">Cari produk</label>
            <input
                id="product-performance-search"
                x-ref="productSearch"
                type="search"
                maxlength="100"
                autocomplete="off"
                class="{{ $control }}"
                aria-controls="product-performance-table"
                x-model="productSearch"
                @input.debounce.400ms="searchProducts()"
            >
        </div>

        <div class="w-full sm:w-56">
            <label for="product-performance-sort" class="{{ $label }}">Urutkan</label>
            <div class="relative">
                <select id="product-performance-sort" class="{{ $control }} appearance-none pr-9" aria-controls="product-performance-table" @change="sortProducts($event.target.value)">
                    <template x-for="option in productSorts" :key="option.value">
                        <option :value="option.value" x-text="option.label" :selected="option.value === productSort"></option>
                    </template>
                </select>
                <x-icon name="chevron-down" class="{{ $chevron }}" />
            </div>
        </div>
    </div>

    {{-- Loading --}}
    <div x-show="productState === 'loading'" class="relative mt-4 h-56 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'true'])
    </div>

    {{-- Error: Coba Lagi reloads with the same filter, search, sort and page. --}}
    <div x-show="productState === 'error'" x-cloak class="mt-4 flex flex-col gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between" role="alert">
        <p class="text-sm text-red-700" x-text="productError"></p>
        <button type="button" class="{{ $button }} self-start sm:self-auto" @click="retryProducts()">Coba Lagi</button>
    </div>

    {{-- Table (also holds the empty and no-match states). The Produk column stays pinned while the others scroll on phones. --}}
    <div x-show="productState === 'ready' || productState === 'empty' || productState === 'no-match'" x-cloak class="relative mt-4 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'productLoading'])

        <div
            id="product-performance-table"
            class="overflow-x-auto rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            role="region"
            aria-labelledby="dashboard-product-performance-title"
            tabindex="0"
        >
            <table class="w-full min-w-[1080px] text-left text-sm">
                <caption class="sr-only">Performa produk per platform</caption>
                <thead class="bg-soft text-xs font-semibold text-label">
                    <tr>
                        <template x-for="column in productColumns" :key="column.key">
                            <th
                                scope="col"
                                class="px-4 py-3 align-bottom"
                                :class="column.key === 'product' ? 'sticky left-0 z-10 w-52 bg-soft' : 'text-right'"
                                x-text="column.label"
                            ></th>
                        </template>
                    </tr>
                </thead>

                {{-- Empty filter result or active period data not available yet: the backend message. --}}
                <tbody x-show="productState === 'empty'" class="border-t border-line">
                    <tr>
                        <td colspan="8" class="px-4 py-10">
                            <p class="sticky left-4 w-max max-w-[calc(100vw-5rem)] text-sm text-muted" role="status" x-text="productEmptyMessage"></p>
                        </td>
                    </tr>
                </tbody>

                {{-- The search matches no product: the search stays and can be cleared. --}}
                <tbody x-show="productState === 'no-match'" class="border-t border-line">
                    <tr>
                        <td colspan="8" class="px-4 py-10">
                            <div class="sticky left-4 flex w-max max-w-[calc(100vw-5rem)] flex-col items-start gap-3">
                                <p class="text-sm text-muted" role="status" x-text="productNoMatchMessage"></p>
                                <button type="button" class="{{ $button }}" @click="clearProductSearch(); $refs.productSearch.focus()">Hapus Pencarian</button>
                            </div>
                        </td>
                    </tr>
                </tbody>

                <template x-for="row in productRows" :key="row.key">
                    <tbody data-product-performance-row class="border-t border-line">
                        <tr>
                            <th scope="row" class="sticky left-0 z-10 w-52 bg-surface px-4 py-3 align-top text-ink">
                                <span class="block font-semibold break-words" x-text="row.name"></span>
                                <span class="mt-0.5 block text-xs font-normal text-muted" x-text="row.platform"></span>
                                <button
                                    type="button"
                                    class="{{ $detailToggle }}"
                                    :aria-expanded="isProductDetailOpen(row.key).toString()"
                                    :aria-controls="row.detailId"
                                    :aria-label="`Rincian ${row.name} ${row.platform}`"
                                    @click="toggleProductDetail(row.key)"
                                >
                                    <span>Rincian</span>
                                    <svg class="size-3.5 transition-transform" :class="isProductDetailOpen(row.key) && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </th>
                            <template x-for="cell in row.cells" :key="cell.key">
                                <td :data-product-performance-cell="cell.key" class="px-4 py-3 text-right align-top">
                                    <span class="performance-value block font-semibold text-ink" x-text="cell.value"></span>
                                </td>
                            </template>
                        </tr>
                        <tr x-show="isProductDetailOpen(row.key)" x-cloak class="bg-soft/60">
                            <td colspan="8" class="px-4 py-3">
                                <div :id="row.detailId" class="sticky left-4 w-max max-w-[calc(100vw-5rem)]">
                                    <div class="flex flex-wrap gap-x-8 gap-y-3">
                                        <template x-for="group in row.details" :key="group.key">
                                            <div :data-product-performance-detail="group.key">
                                                <p class="text-xs font-semibold text-ink" x-text="group.title"></p>
                                                <dl class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-sm" :aria-label="`${group.title} ${row.name} ${row.platform}`">
                                                    <template x-for="entry in group.items" :key="entry.key">
                                                        <div>
                                                            <dt class="text-xs text-muted" x-text="entry.label"></dt>
                                                            <dd class="performance-value font-semibold text-ink" x-text="entry.value"></dd>
                                                        </div>
                                                    </template>
                                                </dl>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </template>
            </table>
        </div>
    </div>

    {{-- Pagination: under the table, only for this table. --}}
    <nav
        x-show="productState === 'ready' && productPagination.visible"
        x-cloak
        class="mt-3 flex items-center justify-end gap-2"
        aria-label="Halaman Performa Produk"
    >
        <button type="button" class="{{ $button }}" :disabled="!productPagination.hasPrevious" aria-controls="product-performance-table" @click="goToProductPage(productPagination.current - 1)">Sebelumnya</button>
        <span class="px-1 text-sm text-ink" aria-live="polite" x-text="productPagination.page"></span>
        <button type="button" class="{{ $button }}" :disabled="!productPagination.hasNext" aria-controls="product-performance-table" @click="goToProductPage(productPagination.current + 1)">Berikutnya</button>
    </nav>
</div>
