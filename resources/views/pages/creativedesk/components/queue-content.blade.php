{{--
    Production Queue & Progress (SAV-27): one row per workflow group from SAV-26.
    A row with contents links to the Worksheet (SAV-32) with its group key and the active filter (SAV-33).
--}}
<div class="p-4 sm:p-5">
    <ul class="space-y-1">
        <template x-for="group in groups" :key="group.key">
            <li :data-queue-group="group.key">
                <a
                    class="grid grid-cols-[4.5rem_minmax(0,1fr)_2.5rem] items-center gap-3 rounded-lg px-2 py-3 sm:grid-cols-[4.5rem_minmax(0,1fr)_5.5rem] sm:py-2.5 transition-colors"
                    :class="linkTo(group) ? (darkMode ? 'hover:ring-1 hover:ring-[#8FB0D6]/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8FB0D6]' : 'hover:ring-1 hover:ring-[#3D5A80]/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#3D5A80]') : ''"
                    :href="linkTo(group)"
                    :aria-label="linkTo(group) && `${group.label}, ${group.count} konten, buka di Worksheet`"
                >
                    <span
                        class="text-[13px] font-semibold"
                        :class="group.count === 0
                            ? (darkMode ? 'font-normal text-[#9AA6B2]' : 'font-normal text-[#556270]')
                            : (group.key === 'revision'
                                ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#B00D3C]')
                                : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'))"
                        x-text="group.label"
                    ></span>

                    <span
                        x-show="group.count === 0"
                        class="text-xs"
                        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
                    >
                        Tidak ada konten
                    </span>
                    <span
                        x-show="group.count > 0"
                        class="h-2.5 rounded-full"
                        :class="group.key === 'revision'
                            ? (darkMode ? 'bg-[#3A1220]' : 'bg-[#FFDEDE]')
                            : (darkMode ? 'bg-[#243041]' : 'bg-[#FBFDFF]')"
                        :title="`${group.label}: ${group.count} konten`"
                        aria-hidden="true"
                    >
                        <span
                            class="block h-2.5 rounded-full transition-all duration-300"
                            :class="group.key === 'revision'
                                ? (darkMode ? 'bg-[#FF6B8E]' : 'bg-[#CF0F47]')
                                : (darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]')"
                            :style="`width: ${barWidth(group, maxCount)}%`"
                        ></span>
                    </span>

                    <span
                        class="text-right text-[13px] font-semibold tabular-nums"
                        :class="group.key === 'revision' && group.count > 0
                            ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#B00D3C]')
                            : (group.count === 0
                                ? (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')
                                : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'))"
                        x-text="amount(group)"
                    ></span>
                </a>
            </li>
        </template>
    </ul>

    {{-- Unmapped contents still count as active, so "empty" needs total 0, not only five zero groups. --}}
    <p
        x-show="allZero(groups) && !total"
        class="mt-3 px-2 text-xs"
        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
    >
        Belum ada konten aktif dalam antrean produksi pada periode ini.
    </p>

    <p
        x-show="total > 0"
        class="mt-3 px-2 text-xs tabular-nums"
        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
        x-text="total === null
            ? ''
            : (unmappedCount > 0
                ? `${total.toLocaleString('id-ID')} konten aktif (${unmappedCount.toLocaleString('id-ID')} belum terpetakan)`
                : `${total.toLocaleString('id-ID')} konten aktif (tanpa arsip)`)"
    ></p>
</div>
