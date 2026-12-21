{{-- Global filter controls (SAV-18) with API wiring, URL validation, and reset (SAV-19). --}}
@php
    $triggerBase = 'inline-flex h-11 items-center gap-1.5 rounded-lg border px-2 text-sm leading-none whitespace-nowrap sm:px-3 font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:h-9';
    $optionBase = 'flex h-10 w-full items-center justify-between gap-3 rounded-lg px-3 text-left text-sm transition-colors focus-visible:outline-2';
@endphp

<div
    class="relative space-y-2.5 rounded-xl border border-tile-line p-3 sm:px-4"
    :class="darkMode ? 'bg-[#18212B]' : 'bg-[#F0F4F8]'"
>
    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div
            role="radiogroup"
            aria-label="Tipe konten"
            class="flex overflow-x-auto rounded-full border border-tile-line p-1 sm:inline-flex sm:self-start"
            :class="darkMode ? 'bg-[#151B22]' : 'bg-white'"
            @keydown.right.prevent="moveType(1, $event)"
            @keydown.left.prevent="moveType(-1, $event)"
        >
            <template x-for="item in contentTypes" :key="item.value">
                <button
                    type="button"
                    role="radio"
                    :data-type="item.value"
                    :aria-checked="type === item.value"
                    :tabindex="type === item.value ? 0 : -1"
                    class="h-11 flex-auto shrink-0 rounded-full px-2 text-sm sm:px-4 font-semibold max-[359px]:px-1 max-[359px]:text-xs whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:h-9 sm:flex-none"
                    :class="type === item.value
                        ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22] focus-visible:outline-[#8FB0D6]' : 'bg-[#3D5A80] text-white focus-visible:outline-[#3D5A80]')
                        : (darkMode ? 'text-[#9AA6B2] hover:text-[#E8EDF2] focus-visible:outline-[#8FB0D6]' : 'text-[#556270] hover:text-[#17212B] focus-visible:outline-[#3D5A80]')"
                    @click="selectType(item.value)"
                    x-text="item.label"
                ></button>
            </template>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2" @keydown.escape="close(true)">
            {{-- Apps --}}
            <div
                class="relative"
                @click.outside="open === 'apps' && close()"
                @focusout="$event.relatedTarget && !$el.contains($event.relatedTarget) && open === 'apps' && close()"
                @keydown.down.prevent="moveOption(1)"
                @keydown.up.prevent="moveOption(-1)"
            >
                <button
                    type="button"
                    x-ref="appsTrigger"
                    class="{{ $triggerBase }}"
                    :class="appError
                        ? (darkMode ? 'border-[#FF6B8E] bg-[#151B22] text-[#FF6B8E] hover:bg-[#1E2A38] focus-visible:outline-[#FF6B8E]' : 'border-[#CF0F47] bg-white text-[#CF0F47] hover:bg-[#F8FAFB] focus-visible:outline-[#CF0F47]')
                        : (darkMode ? 'border-tile-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'border-tile-line bg-white text-[#17212B] hover:bg-[#F8FAFB] focus-visible:outline-[#3D5A80]')"
                    aria-haspopup="listbox"
                    :aria-expanded="open === 'apps'"
                    aria-controls="filter-apps-list"
                    @click="toggle('apps')"
                >
                    <span x-text="appLabel">Semua Apps</span>
                    <x-icon name="chevron-down" class="size-3.5" ::class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" />
                </button>

                <div
                    id="filter-apps-list"
                    x-ref="appsList"
                    x-show="open === 'apps'"
                    x-cloak
                    role="listbox"
                    aria-label="Apps"
                    class="absolute left-0 z-20 mt-2 max-h-80 w-56 overflow-y-auto rounded-xl border border-tile-line p-1.5 shadow-lg xl:right-0 xl:left-auto"
                    :class="darkMode ? 'bg-[#151B22]' : 'bg-white'"
                >
                    <div x-show="optionsError" class="px-3 py-2 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" role="status">
                        <span x-text="optionsError"></span>
                        <button
                            type="button"
                            class="mt-1 block font-semibold hover:underline"
                            :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'"
                            @click="loadOptions()"
                        >
                            Muat ulang opsi
                        </button>
                    </div>
                    <button
                        type="button"
                        role="option"
                        :aria-selected="app === null"
                        class="{{ $optionBase }}"
                        :class="darkMode ? 'text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                        @click="selectApp(null)"
                    >
                        Semua Apps
                        <x-icon name="check" class="size-4" ::class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'" x-show="app === null" />
                    </button>
                    <template x-for="item in apps" :key="item.value">
                        <button
                            type="button"
                            role="option"
                            :aria-selected="String(app) === String(item.value)"
                            class="{{ $optionBase }}"
                            :class="darkMode ? 'text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                            @click="selectApp(item.value)"
                        >
                            <span x-text="item.label"></span>
                            <x-icon name="check" class="size-4" ::class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'" x-show="String(app) === String(item.value)" />
                        </button>
                    </template>
                </div>
            </div>

            <span class="hidden h-6 w-px bg-tile-line sm:block" aria-hidden="true"></span>

            {{-- Periode --}}
            {{-- Below xl the panel is positioned against the filter card, so it cannot leave the screen. --}}
            <div
                class="xl:relative"
                @click.outside="open === 'period' && close()"
                @focusout="$event.relatedTarget && !$el.contains($event.relatedTarget) && open === 'period' && close()"
            >
                <button
                    type="button"
                    x-ref="periodTrigger"
                    class="{{ $triggerBase }}"
                    :class="periodError
                        ? (darkMode ? 'border-[#FF6B8E] bg-[#151B22] text-[#FF6B8E] hover:bg-[#1E2A38] focus-visible:outline-[#FF6B8E]' : 'border-[#CF0F47] bg-white text-[#CF0F47] hover:bg-[#F8FAFB] focus-visible:outline-[#CF0F47]')
                        : (darkMode ? 'border-tile-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'border-tile-line bg-white text-[#17212B] hover:bg-[#F8FAFB] focus-visible:outline-[#3D5A80]')"
                    aria-haspopup="dialog"
                    :aria-expanded="open === 'period'"
                    aria-controls="filter-period-panel"
                    @click="toggle('period')"
                >
                    <x-icon name="calendar" class="size-4" ::class="periodError ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]') : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')" />
                    <span class="inline-flex items-center gap-1.5 leading-none">
                        <span x-text="periodLabel"></span>
                        <span
                            x-show="!periodError"
                            class="inline-flex items-center rounded px-1 py-0.5 text-[11px] leading-none font-semibold"
                            :class="darkMode ? 'bg-[#1E2A38] text-[#9AA6B2]' : 'bg-[#F0F4F8] text-[#556270]'"
                        >WIB</span>
                    </span>
                    <x-icon name="chevron-down" class="size-3.5" ::class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" />
                </button>

                <div
                    id="filter-period-panel"
                    x-show="open === 'period'"
                    x-cloak
                    role="dialog"
                    aria-label="Pilih periode"
                    class="absolute inset-x-0 z-20 mt-2 rounded-xl border border-tile-line shadow-lg sm:left-auto sm:w-[27rem]"
                    :class="darkMode ? 'bg-[#151B22]' : 'bg-white'"
                >
                    <div class="grid sm:grid-cols-[9rem_1fr]">
                        <div class="flex gap-1 overflow-x-auto border-b border-tile-line p-2 sm:flex-col sm:border-r sm:border-b-0">
                            <template x-for="item in presets" :key="item.value">
                                <button
                                    type="button"
                                    :aria-pressed="preset === item.value"
                                    class="flex h-10 shrink-0 items-center justify-between gap-2 rounded-lg px-3 text-left text-sm whitespace-nowrap focus-visible:outline-2"
                                    :class="preset === item.value
                                        ? (darkMode ? 'bg-[#1E2A38] font-bold text-[#8FB0D6] focus-visible:outline-[#8FB0D6]' : 'bg-[#E8EEF5] font-bold text-[#3D5A80] focus-visible:outline-[#3D5A80]')
                                        : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]')"
                                    @click="selectPreset(item.value)"
                                >
                                    <span x-text="item.label"></span>
                                    <x-icon name="check" class="hidden size-4 sm:block" x-show="preset === item.value" />
                                </button>
                            </template>
                        </div>

                        <div class="p-3">
                            <div class="flex items-center justify-between">
                                <button
                                    type="button"
                                    class="grid size-9 place-items-center rounded-lg focus-visible:outline-2"
                                    :class="darkMode ? 'text-[#9AA6B2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'text-[#556270] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                                    aria-label="Bulan sebelumnya"
                                    @click="shiftMonth(-1)"
                                >
                                    <x-icon name="chevron-left" />
                                </button>
                                <p class="text-sm font-bold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="monthName" aria-live="polite"></p>
                                <button
                                    type="button"
                                    class="grid size-9 place-items-center rounded-lg focus-visible:outline-2"
                                    :class="darkMode ? 'text-[#9AA6B2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'text-[#556270] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                                    aria-label="Bulan berikutnya"
                                    @click="shiftMonth(1)"
                                >
                                    <x-icon name="chevron-right" />
                                </button>
                            </div>

                            <div class="mt-2 grid grid-cols-7 text-center text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" aria-hidden="true">
                                @foreach (['Sn', 'Sl', 'Rb', 'Km', 'Jm', 'Sb', 'Mg'] as $weekday)
                                    <span class="py-1">{{ $weekday }}</span>
                                @endforeach
                            </div>

                            <div class="grid grid-cols-7 gap-y-1 text-center">
                                <template x-for="(date, index) in days" :key="date ?? `pad-${index}`">
                                    <div>
                                        <button
                                            type="button"
                                            x-show="date"
                                            class="h-9 w-full text-sm tabular-nums focus-visible:outline-2"
                                            :class="date === from || date === to
                                                ? (darkMode ? 'rounded-md bg-[#8FB0D6] font-bold text-[#151B22] focus-visible:outline-[#8FB0D6]' : 'rounded-md bg-[#3D5A80] font-bold text-white focus-visible:outline-[#3D5A80]')
                                                : (inRange(date)
                                                    ? (darkMode ? 'bg-[#1E2A38] text-[#E8EDF2] focus-visible:outline-[#8FB0D6]' : 'bg-[#E8EEF5] text-[#17212B] focus-visible:outline-[#3D5A80]')
                                                    : (darkMode ? 'rounded-md text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]' : 'rounded-md text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'))"
                                            :aria-pressed="date === from || date === to"
                                            :aria-label="date"
                                            @click="pick(date)"
                                            x-text="date && Number(date.slice(8))"
                                        ></button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-tile-line px-4 py-3 text-[13px]">
                        <span class="font-semibold tabular-nums" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="`${from} s/d ${to}`"></span>
                        <span :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Zona waktu WIB</span>
                    </div>
                </div>
            </div>

            {{-- Reset: counts only Tipe, Apps, Periode (and active URL validation errors) --}}
            <button
                type="button"
                x-show="activeFilters > 0"
                x-cloak
                class="ml-auto inline-flex h-11 items-center rounded-lg px-2 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:ml-0 sm:h-9"
                :class="darkMode
                    ? 'text-[#8FB0D6] hover:bg-[#151B22] focus-visible:outline-[#8FB0D6]'
                    : 'text-[#3D5A80] hover:bg-white focus-visible:outline-[#3D5A80]'"
                @click="reset()"
            >
                <span class="hidden sm:inline">Reset filter</span><span class="sm:hidden">Reset</span>&nbsp;(<span x-text="activeFilters"></span>)
            </button>
        </div>
    </div>

    {{-- URL validation feedback (invalid date or unavailable App); does not auto-rewrite URL --}}
    <div
        x-show="hasFilterError"
        x-cloak
        role="alert"
        data-filter-errors
        class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border px-3 py-2 text-xs font-medium"
        :class="darkMode
            ? 'border-[#FF6B8E]/40 bg-[#3A1220]/60 text-[#FF6B8E]'
            : 'border-[#CF0F47]/30 bg-[#FFDEDE]/60 text-[#CF0F47]'"
    >
        <x-icon name="alert" class="size-4 shrink-0" />
        <span x-text="filterErrors.join(' ')"></span>
    </div>
</div>
