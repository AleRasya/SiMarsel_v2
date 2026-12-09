{{--
    Deadline Monitoring (SAV-24): one card per category with its count from SAV-23.
    A card with contents links to the Worksheet (SAV-32) with its deadline range and the active filter (SAV-33);
    a card without contents or without a range is not a link.
--}}
<div class="p-4 sm:p-5">
    <ul class="grid gap-3 sm:grid-cols-3">
        <template x-for="category in categories" :key="category.key">
            <li :data-deadline-category="category.key">
                <a
                    class="block rounded-xl border border-tile-line px-4 py-3 transition-colors"
                    :class="(darkMode ? 'bg-[#18212B]' : 'bg-[#F0F4F8]') + (linkTo(category) ? (darkMode ? ' hover:border-[#8FB0D6] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8FB0D6]' : ' hover:border-[#3D5A80] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#3D5A80]') : '')"
                    :href="linkTo(category)"
                    :aria-label="linkTo(category) && `${labelOf(category)}: ${category.count} konten, buka di Worksheet`"
                >
                    <p
                        class="text-2xl font-bold tabular-nums"
                        :class="category.key === 'overdue' && category.count > 0
                            ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]')
                            : (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')"
                        x-text="category.count.toLocaleString('id-ID')"
                    ></p>
                    <p
                        class="mt-0.5 text-[13px]"
                        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
                        x-text="labelOf(category)"
                    ></p>
                </a>
            </li>
        </template>
    </ul>

    <p
        x-show="allZero(categories)"
        class="mt-4 flex items-center gap-2 text-[13px]"
        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
    >
        <x-icon name="check" class="size-4" ::class="darkMode ? 'text-emerald-400' : 'text-emerald-600'" />
        Semua jadwal aman di periode ini.
    </p>
</div>
