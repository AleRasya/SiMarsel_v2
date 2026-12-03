{{--
    Kontribusi Platform (FIX-07-FE-01): Transaksi/Downloader modes, the Omzet comparison under its value and
    Tampilkan Rincian Status. Columns, values and status details come from performanceContribution
    (resources/js/pages/performance/contribution.js).
--}}
@php
    $group = 'inline-flex h-9 max-w-full shrink-0 items-center gap-0.5 overflow-x-auto rounded-lg border border-line bg-soft p-0.5';
    $pill = 'inline-flex h-8 shrink-0 items-center rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-primary';
    $button = 'inline-flex h-9 items-center gap-2 rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

<div
    x-data="performanceContribution"
    @performance-filter.window="applyContributionFilter($event.detail)"
    :aria-busy="contributionLoading.toString()"
>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <h2 id="performance-contribution-title" class="text-base font-semibold text-ink">Kontribusi Platform</h2>

        <div class="{{ $group }} self-start" role="radiogroup" aria-label="Mode Kontribusi Platform">
            <template x-for="mode in contributionModes" :key="mode.value">
                <label>
                    <input class="peer sr-only" type="radio" name="platform-contribution-mode"
                        :value="mode.value" :checked="isContributionMode(mode.value)"
                        @change="setContributionMode(mode.value)">
                    <span class="{{ $pill }} cursor-pointer text-muted peer-focus-visible:outline-2 peer-focus-visible:outline-primary"
                        :class="isContributionMode(mode.value) && 'bg-white text-ink shadow-sm'"
                        x-text="mode.label"></span>
                </label>
            </template>
        </div>
    </div>

    {{-- Loading --}}
    <div x-show="contributionState === 'loading'" class="relative mt-4 h-56 rounded-lg border border-line">
        @include('pages.performance.components.loading-spinner', ['show' => 'true'])
    </div>

    {{-- Error --}}
    <div x-show="contributionState === 'error'" x-cloak class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3" role="alert">
        <p class="text-sm text-red-700" x-text="contributionError"></p>
        <button type="button" class="{{ $button }} mt-3" @click="loadContribution()">Muat Ulang</button>
    </div>

    <p x-show="contributionState === 'empty'" x-cloak class="mt-4 text-sm text-muted" role="status">
        Tidak ada data kontribusi platform untuk filter yang dipilih.
    </p>

    {{-- Table --}}
    <div x-show="contributionState === 'ready'" x-cloak class="mt-4">
        <button
            type="button"
            x-show="canShowStatusDetails"
            class="{{ $button }}"
            aria-controls="platform-contribution-table"
            :aria-expanded="statusDetailsShown.toString()"
            @click="toggleStatusDetails()"
        >
            <span>Tampilkan Rincian Status</span>
            <svg class="size-4 transition-transform" :class="statusDetailsShown && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
            </svg>
        </button>

        {{-- The Platform column stays pinned while the other columns scroll on phones. --}}
        <div class="relative mt-3 rounded-lg border border-line">

            <div
                id="platform-contribution-table"
                class="overflow-x-auto rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                role="region"
                aria-labelledby="performance-contribution-title"
                tabindex="0"
            >
                <table class="w-full min-w-[760px] text-left text-sm">
                    <caption class="sr-only">Kontribusi platform, diurutkan dari Kontribusi Transaksi tertinggi</caption>
                    <thead class="bg-soft text-xs font-semibold text-label">
                        <tr>
                            <template x-for="column in contributionColumns" :key="column.key">
                                <th
                                    scope="col"
                                    class="px-4 py-3 align-bottom"
                                    :class="column.key === 'platform' ? 'sticky left-0 z-10 w-40 bg-soft' : 'text-right'"
                                >
                                    <span class="block" x-text="column.label"></span>
                                    <span x-show="column.basis" class="mt-0.5 block text-[11px] font-normal text-muted" x-text="column.basis"></span>
                                </th>
                            </template>
                        </tr>
                    </thead>
                    <template x-for="row in contributionRows" :key="row.key">
                        <tbody class="border-t border-line">
                            <tr>
                                <th scope="row" class="sticky left-0 z-10 w-40 bg-surface px-4 py-3 align-top font-semibold break-words text-ink" x-text="row.name"></th>
                                <template x-for="cell in row.cells" :key="cell.key">
                                    <td class="px-4 py-3 text-right align-top">
                                        <span class="performance-value block font-semibold text-ink" x-text="cell.value"></span>
                                        <span x-show="cell.note" class="mt-0.5 block text-xs text-muted" x-text="cell.note"></span>
                                    </td>
                                </template>
                            </tr>
                            <tr x-show="statusDetailsShown" x-cloak class="bg-soft/60">
                                <td colspan="6" class="px-4 py-3">
                                    <div class="sticky left-4 w-max max-w-[calc(100vw-5rem)]">
                                        <p class="text-xs font-semibold text-label">
                                            Rincian Status <span class="font-normal text-muted">· Kelompok tanggal dibuat</span>
                                        </p>
                                        <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm" :aria-label="`Rincian status ${row.name}`">
                                            <template x-for="status in row.statuses" :key="status.key">
                                                <div>
                                                    <dt class="text-xs text-muted" x-text="status.label"></dt>
                                                    <dd class="performance-value font-semibold text-ink" x-text="status.value"></dd>
                                                </div>
                                            </template>
                                        </dl>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </template>
                </table>
            </div>
        </div>

        <p x-show="ratioNote" x-cloak class="mt-3 text-xs text-muted" x-text="ratioNote"></p>
    </div>
</div>
