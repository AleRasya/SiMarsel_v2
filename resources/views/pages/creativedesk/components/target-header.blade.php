{{-- Target & capaian header (SAV-21): two separate target sources (calendar_plans vs kpis) and active filter. --}}
<div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-2.5 sm:w-auto sm:flex-1 sm:gap-3">
    <div
        role="tablist"
        aria-label="Sumber target"
        class="flex w-full overflow-x-auto rounded-full border border-tile-line p-1 sm:inline-flex sm:w-auto"
        :class="darkMode ? 'bg-[#151B22]' : 'bg-white'"
    >
        @foreach (['calendar' => ['Target Kalender (agregat)', 'Kalender (agregat)'], 'individual' => ['Target KPI per Staff', 'KPI per Staff']] as $tabKey => [$label, $short])
            <button
                type="button"
                role="tab"
                id="target-tab-{{ $tabKey }}"
                aria-controls="target-tabpanel-{{ $tabKey }}"
                :aria-selected="tab === @js($tabKey)"
                :tabindex="tab === @js($tabKey) ? 0 : -1"
                class="h-11 flex-1 rounded-full sm:h-9 px-3 text-center text-xs font-bold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:flex-none"
                :class="tab === @js($tabKey)
                    ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22] focus-visible:outline-[#8FB0D6]' : 'bg-[#3D5A80] text-white focus-visible:outline-[#3D5A80]')
                    : (darkMode ? 'text-[#9AA6B2] hover:text-[#E8EDF2] focus-visible:outline-[#8FB0D6]' : 'text-[#556270] hover:text-[#17212B] focus-visible:outline-[#3D5A80]')"
                @click="tab = @js($tabKey)"
                @keydown.right.prevent="tab = tab === 'calendar' ? 'individual' : 'calendar'; $nextTick(() => document.getElementById(`target-tab-${tab}`).focus())"
                @keydown.left.prevent="tab = tab === 'calendar' ? 'individual' : 'calendar'; $nextTick(() => document.getElementById(`target-tab-${tab}`).focus())"
            ><span class="hidden sm:inline">{{ $label }}</span><span class="sm:hidden">{{ $short }}</span></button>
        @endforeach
    </div>

    <p class="text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        <span x-text="`${periodLabel} · ${appLabel} · ${type === 'all' ? 'Semua tipe' : type}`"></span>
        <span class="hidden sm:inline">· Dua sumber terpisah (tidak dijumlahkan)</span>
    </p>
</div>
