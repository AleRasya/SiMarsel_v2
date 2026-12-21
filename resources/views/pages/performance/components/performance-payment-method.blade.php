{{--
    Metode Pembayaran (FIX-10-FE-01): seven columns in a fixed order, the comparison and its change under each of the
    six metric values, and a Rincian control per method (Rincian Total and Rincian Tidak Berhasil). Columns, values
    and details come from performancePaymentMethod (resources/js/pages/performance/payment-method.js).
--}}
@php
    $detailToggle = 'mt-1.5 inline-flex items-center gap-1 rounded-md text-xs font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

<div
    x-data="performancePaymentMethod"
    @performance-filter.window="applyPaymentFilter($event.detail)"
    :aria-busy="paymentLoading.toString()"
    class="min-w-0"
>
    <h2 id="performance-payment-method-title" class="text-base font-semibold text-ink">Metode Pembayaran</h2>
    <p x-show="paymentComparisonNote" x-cloak class="mt-1 text-xs text-muted" x-text="paymentComparisonNote"></p>

    {{-- Loading --}}
    <div x-show="paymentState === 'loading'" class="relative mt-4 h-56 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'true'])
    </div>

    {{-- Error --}}
    <div x-show="paymentState === 'error'" x-cloak class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3" role="alert">
        <p class="text-sm text-red-700" x-text="paymentError"></p>
    </div>

    {{-- Table (also holds the empty state). The Metode Pembayaran column stays pinned while the others scroll on phones. --}}
    <div x-show="paymentState === 'ready' || paymentState === 'empty'" x-cloak class="relative mt-4 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'paymentLoading'])

        <div
            id="payment-method-table"
            class="overflow-x-auto rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            role="region"
            aria-labelledby="performance-payment-method-title"
            tabindex="0"
        >
            <table class="w-full min-w-[960px] text-left text-sm">
                <caption class="sr-only">Metode pembayaran dengan nilai pembanding di bawah setiap nilai metrik</caption>
                <thead class="bg-soft text-xs font-semibold text-label">
                    <tr>
                        <template x-for="column in paymentColumns" :key="column.key">
                            <th
                                scope="col"
                                class="px-4 py-3 align-bottom"
                                :class="column.key === 'payment_method' ? 'sticky left-0 z-10 w-44 bg-soft' : 'text-right'"
                            >
                                <span class="block" x-text="column.label"></span>
                                <span x-show="column.basis" class="mt-0.5 block text-[11px] font-normal text-muted" x-text="column.basis"></span>
                            </th>
                        </template>
                    </tr>
                </thead>

                {{-- Empty filter result --}}
                <tbody x-show="paymentState === 'empty'" class="border-t border-line">
                    <tr>
                        <td colspan="7" class="px-4 py-10">
                            <p class="sticky left-4 w-max max-w-[calc(100vw-5rem)] text-sm text-muted" role="status" x-text="paymentEmptyMessage"></p>
                        </td>
                    </tr>
                </tbody>

                <template x-for="row in paymentRows" :key="row.key">
                    <tbody data-payment-method-row class="border-t border-line">
                        <tr>
                            <th scope="row" class="sticky left-0 z-10 w-44 bg-surface px-4 py-3 align-top text-ink">
                                <span class="block font-semibold break-words" x-text="row.name"></span>
                                <button
                                    type="button"
                                    class="{{ $detailToggle }}"
                                    :aria-expanded="isPaymentDetailOpen(row.key).toString()"
                                    :aria-controls="`payment-method-detail-${row.key}`"
                                    :aria-label="`Rincian ${row.name}`"
                                    @click="togglePaymentDetail(row.key)"
                                >
                                    <span>Rincian</span>
                                    <svg class="size-3.5 transition-transform" :class="isPaymentDetailOpen(row.key) && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </th>
                            <template x-for="cell in row.cells" :key="cell.key">
                                <td :data-payment-method-cell="cell.key" class="px-4 py-3 text-right align-top">
                                    <span class="performance-value block font-semibold text-ink" x-text="cell.value"></span>
                                    <span x-show="cell.note" class="mt-1 inline-flex rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800" x-text="cell.note"></span>
                                    <span class="mt-1 block text-xs text-muted">
                                        <template x-if="cell.hasComparison">
                                            <span>Pembanding: <span class="performance-value font-semibold text-ink" x-text="cell.comparison"></span></span>
                                        </template>
                                        <template x-if="!cell.hasComparison">
                                            <span x-text="cell.comparison"></span>
                                        </template>
                                    </span>
                                    <span x-show="cell.changeBasis || cell.change.text" class="mt-1 block text-xs">
                                        <span x-show="cell.changeBasis" class="block text-muted">
                                            Periode setara: <span class="performance-value" x-text="cell.changeBasis"></span>
                                        </span>
                                        <span x-show="cell.change.text" class="performance-value block font-semibold text-ink">
                                            <span x-show="cell.change.symbol" aria-hidden="true" x-text="cell.change.symbol"></span>
                                            <span x-show="cell.change.label" class="sr-only" x-text="cell.change.label"></span>
                                            <span x-text="cell.change.text"></span>
                                        </span>
                                    </span>
                                </td>
                            </template>
                        </tr>
                        <tr x-show="isPaymentDetailOpen(row.key)" x-cloak class="bg-soft/60">
                            <td colspan="7" class="px-4 py-3">
                                <div :id="`payment-method-detail-${row.key}`" class="sticky left-4 w-max max-w-[calc(100vw-5rem)]">
                                    <div class="flex flex-wrap gap-x-8 gap-y-3">
                                        <template x-for="group in row.details" :key="group.key">
                                            <div :data-payment-method-detail="group.key">
                                                <p class="text-xs font-semibold text-ink" x-text="group.title"></p>
                                                <dl class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-sm" :aria-label="`${group.title} ${row.name}`">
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
</div>
