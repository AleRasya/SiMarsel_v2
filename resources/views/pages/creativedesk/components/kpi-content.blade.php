{{--
    KPI Summary cards (SAV-21): top-level snapshot of calendar aggregate metrics from SAV-20
    (calendar_plans), kept strictly separate from per-staff individual KPIs.
    Values are formatted as returned by the backend without recalculation.
--}}
<div class="p-4 sm:p-5">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        <span x-text="`${periodLabel} · ${appLabel} · ${type === 'all' ? 'Semua tipe' : type}`"></span>
        <span x-show="individual.length > 0" x-text="`KPI individu tercatat: ${individual.length} baris (terpisah dari target kalender)`"></span>
    </div>

    <template x-if="calendar">
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-tile-line px-4 py-3" :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'">
                <dt class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Target kalender</dt>
                <dd
                    class="mt-1 text-xl font-bold tabular-nums"
                    :class="calendar.target === null
                        ? (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')
                        : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')"
                    x-text="formatCount(calendar.target) ?? 'Belum diatur'"
                ></dd>
            </div>

            <div class="rounded-xl border border-tile-line px-4 py-3" :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'">
                <dt class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Realisasi produksi</dt>
                <dd
                    class="mt-1 text-xl font-bold tabular-nums"
                    :class="calendar.realization === null
                        ? (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')
                        : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')"
                    x-text="formatCount(calendar.realization) ?? 'Belum tersedia'"
                ></dd>
            </div>

            <div class="rounded-xl border border-tile-line px-4 py-3" :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'">
                <dt class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Capaian tepat waktu</dt>
                <dd
                    class="mt-1 text-xl font-bold tabular-nums"
                    :class="reached(onTime(calendar).achievement)
                        ? (darkMode ? 'text-emerald-400' : 'text-emerald-600')
                        : (typeof onTime(calendar).achievement === 'number'
                            ? (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')
                            : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'))"
                    x-text="headline(onTime(calendar))"
                ></dd>
                <dd class="text-xs tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-show="lateNote(calendar)" x-text="lateNote(calendar)"></dd>
            </div>

            <div class="rounded-xl border border-tile-line px-4 py-3" :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'">
                <dt class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Selisih / Sisa</dt>
                <dd class="mt-1 text-base font-bold tabular-nums" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                    {{-- Same wording as the Target & capaian panel when neither value exists. --}}
                    <template x-if="calendar.difference === null && calendar.remaining === null">
                        <span :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Belum tersedia</span>
                    </template>
                    <template x-if="calendar.difference !== null || calendar.remaining !== null">
                        <span>
                            <span
                                :class="(calendar.difference ?? 0) > 0 ? (darkMode ? 'text-emerald-400' : 'text-emerald-600') : ''"
                                x-text="formatSigned(calendar.difference) ?? '—'"
                            ></span>
                            <span class="mx-1 font-normal" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">/</span>
                            <span x-text="formatCount(calendar.remaining) ?? '—'"></span>
                        </span>
                    </template>
                </dd>
            </div>
        </dl>
    </template>

    <p x-show="!calendar" class="py-4 text-center text-sm" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        Ringkasan target kalender belum tersedia untuk filter ini.
    </p>
</div>
