{{-- Target & capaian content (SAV-21). Values come as-is from SAV-20; targets have no Worksheet drilldown (SAV-9). --}}

{{-- Target kalender (calendar_plans) --}}
<div id="target-tabpanel-calendar" role="tabpanel" aria-labelledby="target-tab-calendar" x-show="tab === 'calendar'" class="p-4 sm:p-5">
    <template x-if="calendar">
        <div>
            <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                <div>
                    <p class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Capaian tepat waktu</p>
                    <p
                        class="mt-1 text-3xl font-bold tabular-nums"
                        :class="reached(onTime(calendar).achievement)
                            ? (darkMode ? 'text-emerald-400' : 'text-emerald-600')
                            : (typeof onTime(calendar).achievement === 'number'
                                ? (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')
                                : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'))"
                        x-text="headline(onTime(calendar))"
                    ></p>
                    <p class="text-xs tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-show="lateNote(calendar)" x-text="lateNote(calendar)"></p>
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-3 sm:flex sm:gap-x-0 sm:divide-x sm:divide-tile-line">
                    @foreach ([
                        ['Target', "formatCount(calendar.target) ?? 'Belum diatur'"],
                        ['Realisasi produksi', "formatCount(calendar.realization) ?? 'Belum tersedia'"],
                        ['Selisih', "formatSigned(calendar.difference) ? `\${formatSigned(calendar.difference)} konten` : 'Belum tersedia'"],
                        ['Sisa', "formatCount(calendar.remaining) ?? 'Belum tersedia'"],
                    ] as [$label, $expr])
                        <div class="sm:px-5 first:sm:pl-0 last:sm:pr-0">
                            <dt class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">{{ $label }}</dt>
                            <dd class="mt-0.5 text-base font-bold tabular-nums" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="{{ $expr }}"></dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            {{-- Progress bar 0-125% with 100% target line --}}
            <div class="mt-5">
                <div class="relative h-2.5 overflow-hidden rounded-full" :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'" aria-hidden="true">
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="reached(onTime(calendar).achievement)
                            ? (darkMode ? 'bg-emerald-400' : 'bg-emerald-600')
                            : (darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]')"
                        :style="`width: ${meterWidth(onTime(calendar).achievement)}%`"
                    ></div>
                    <span
                        class="absolute inset-y-0 w-0.5"
                        :class="darkMode ? 'bg-[#E8EDF2]/40' : 'bg-[#17212B]/35'"
                        :style="`left: ${TARGET_LINE}%`"
                    ></span>
                </div>
                <p class="mt-2.5 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-text="caption(onTime(calendar))"></p>
            </div>
        </div>
    </template>

    <p x-show="!calendar" class="py-8 text-center text-sm" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        Target kalender belum diatur untuk filter ini.
    </p>
</div>

{{-- Target KPI individu (kpis) --}}
<div id="target-tabpanel-individual" role="tabpanel" aria-labelledby="target-tab-individual" x-show="tab === 'individual'" x-cloak>
    <template x-if="individual.length > 0">
        <div>
            {{-- Desktop table --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead class="border-b border-tile-line text-xs" :class="darkMode ? 'bg-[#243041] text-[#9AA6B2]' : 'bg-[#FBFDFF] text-[#556270]'">
                        <tr>
                            <th scope="col" class="px-3 py-3 lg:px-5 text-left font-semibold">Staff</th>
                            <th scope="col" class="px-2 py-3 lg:px-3 text-left font-semibold">Divisi &amp; Jenis KPI</th>
                            <th scope="col" class="px-2 py-3 lg:px-3 text-right font-semibold">Target</th>
                            <th scope="col" class="px-2 py-3 lg:px-3 text-right font-semibold">Realisasi produksi</th>
                            <th scope="col" class="px-2 py-3 lg:px-3 text-left font-semibold">Capaian tepat waktu</th>
                            <th scope="col" class="px-2 py-3 lg:px-3 text-right font-semibold">Selisih</th>
                            <th scope="col" class="px-3 py-3 lg:px-5 text-right font-semibold">Sisa</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tile-line">
                        <template x-for="row in individual" :key="row.key">
                            <tr :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                                <th scope="row" class="px-3 py-3 lg:px-5 text-left font-bold" :class="!row.is_active && (darkMode ? 'font-semibold text-[#9AA6B2]' : 'font-semibold text-[#556270]')">
                                    <span x-text="row.fullname"></span>
                                    <span x-show="!row.is_active" class="font-normal"> · Nonaktif</span>
                                </th>
                                <td class="px-2 py-3 lg:px-3">
                                    <span :class="!row.division && (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')" x-text="row.division?.name ?? 'Tanpa divisi'"></span>
                                    <span
                                        x-show="row.kpi_type"
                                        class="ml-1.5 inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold capitalize"
                                        :class="darkMode ? 'bg-[#1E2A38] text-[#8FB0D6]' : 'bg-[#E8EEF5] text-[#3D5A80]'"
                                        x-text="row.kpi_type"
                                    ></span>
                                </td>
                                <td class="px-2 py-3 lg:px-3 text-right tabular-nums" :class="row.target === null && (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')" x-text="row.target ?? 'Belum diatur'"></td>
                                <td class="px-2 py-3 lg:px-3 text-right font-bold tabular-nums" :class="row.realization === null && (darkMode ? 'font-normal text-[#9AA6B2]' : 'font-normal text-[#556270]')" x-text="row.realization ?? 'Belum tersedia'"></td>
                                <td class="px-2 py-3 lg:px-3">
                                    <div class="flex items-center gap-3">
                                        <span
                                            x-show="typeof row.on_time_achievement === 'number' && !reached(row.on_time_achievement)"
                                            class="h-1.5 w-12 rounded-full lg:w-24"
                                            :class="darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]'"
                                            aria-hidden="true"
                                        >
                                            <span
                                                class="block h-1.5 rounded-full"
                                                :class="darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]'"
                                                :style="`width: ${Math.min(row.on_time_achievement, 100)}%`"
                                            ></span>
                                        </span>
                                        <span
                                            class="tabular-nums"
                                            :class="reached(row.on_time_achievement)
                                                ? (darkMode ? 'rounded-md bg-emerald-500/15 px-2 py-0.5 font-bold text-emerald-400' : 'rounded-md bg-emerald-50 px-2 py-0.5 font-bold text-emerald-700')
                                                : (typeof row.on_time_achievement === 'number'
                                                    ? 'font-bold'
                                                    : (darkMode ? 'rounded-md bg-[#243041] px-2 py-0.5 text-[#9AA6B2]' : 'rounded-md bg-[#FBFDFF] px-2 py-0.5 text-[#556270]'))"
                                            :title="row.target === 0 || row.target_status === 'zero' ? 'Target 0: capaian tidak dapat dihitung' : null"
                                            x-text="row.target === 0 || row.target_status === 'zero' ? (formatPercent(row.on_time_achievement) ?? 'N/A') : (formatPercent(row.on_time_achievement) ?? 'Belum tersedia')"
                                        ></span>
                                        <span class="whitespace-nowrap text-xs tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-show="lateNote(row)" x-text="lateNote(row)"></span>
                                    </div>
                                </td>
                                <td
                                    class="px-2 py-3 lg:px-3 text-right tabular-nums"
                                    :class="(row.difference ?? 0) > 0
                                        ? (darkMode ? 'font-bold text-emerald-400' : 'font-bold text-emerald-600')
                                        : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')"
                                    x-text="formatSigned(row.difference) ?? '—'"
                                ></td>
                                <td class="px-3 py-3 lg:px-5 text-right tabular-nums" x-text="row.remaining ?? '—'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Mobile compact list --}}
            <ul class="divide-y divide-tile-line md:hidden">
                <template x-for="row in individual" :key="row.key">
                    <li class="px-4 py-3">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-bold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                                <span x-text="row.fullname"></span>
                                <span
                                    class="font-normal"
                                    :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
                                    x-text="` · ${row.division?.name ?? 'Tanpa divisi'}${row.kpi_type ? ` · KPI ${row.kpi_type.charAt(0).toUpperCase()}${row.kpi_type.slice(1)}` : ''}${row.is_active ? '' : ' · Nonaktif'}`"
                                ></span>
                            </p>
                            <p
                                class="shrink-0 whitespace-nowrap text-sm font-bold tabular-nums"
                                :class="reached(row.on_time_achievement)
                                    ? (darkMode ? 'text-emerald-400' : 'text-emerald-600')
                                    : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')"
                                x-text="row.target === 0 || row.target_status === 'zero' ? (formatPercent(row.on_time_achievement) ?? 'N/A') : (formatPercent(row.on_time_achievement) ?? 'Belum tersedia')"
                            ></p>
                        </div>
                        <p
                            class="mt-1 text-xs tabular-nums"
                            :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
                            x-text="`Target ${row.target ?? 'belum diatur'} · Realisasi produksi ${row.realization ?? 'belum tersedia'} · Selisih ${formatSigned(row.difference) ?? '—'} · Sisa ${row.remaining ?? '—'}${lateNote(row) ? ` · ${lateNote(row)}` : ''}`"
                        ></p>
                    </li>
                </template>
            </ul>
        </div>
    </template>

    <p x-show="individual.length === 0" class="px-4 py-8 text-center text-sm" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        Belum ada target KPI individu pada filter ini.
    </p>
</div>
