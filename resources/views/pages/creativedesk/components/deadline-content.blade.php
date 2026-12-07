{{--
    Deadline Monitoring (SAV-24): one card per category with its count from SAV-23.
    Each card carries its category, its own deadline range from SAV-23 and the active type/Apps filter
    (data-deadline-context) for the Worksheet drilldown; no context when the range is empty.
    The click and routing belong to SAV-32/SAV-9.
--}}
<div class="p-4 sm:p-5">
    <ul class="grid gap-3 sm:grid-cols-3">
        <template x-for="category in categories" :key="category.key">
            <li
                class="rounded-xl border border-tile-line px-4 py-3 transition-colors"
                :class="darkMode ? 'bg-[#18212B]' : 'bg-[#F0F4F8]'"
                :data-deadline-category="category.key"
                :data-deadline-context="contextOf(category) && JSON.stringify({ ...contextOf(category), type, app })"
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
