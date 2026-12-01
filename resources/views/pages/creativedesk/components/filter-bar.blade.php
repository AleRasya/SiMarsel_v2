{{-- Global filter controls (SAV-18). State, options, reset and API wiring: SAV-19. --}}
@php
    $trigger = 'inline-flex h-11 items-center gap-1.5 rounded-lg px-2 text-sm whitespace-nowrap sm:px-3 font-semibold text-cd-ink hover:bg-cd-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cd-accent sm:h-9';
    $option = 'flex h-10 w-full items-center justify-between gap-3 rounded-lg px-3 text-left text-sm text-cd-ink hover:bg-cd-surface-2 focus-visible:outline-2 focus-visible:outline-cd-accent';
@endphp

<div class="flex flex-col gap-3 rounded-2xl bg-cd-section p-3 sm:flex-row sm:items-center sm:justify-between sm:px-4">
    <div
        role="radiogroup"
        aria-label="Tipe konten"
        class="flex overflow-x-auto rounded-full border border-cd-line bg-cd-surface p-1 sm:inline-flex"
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
                class="h-11 flex-auto shrink-0 rounded-full px-2 text-sm sm:px-4 font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cd-accent sm:h-9 sm:flex-none"
                :class="type === item.value ? 'bg-cd-accent text-cd-on-accent' : 'text-cd-muted hover:text-cd-ink'"
                @click="selectType(item.value)"
                x-text="item.label"
            ></button>
        </template>
    </div>

    <div class="flex items-center gap-1 sm:gap-2" @keydown.escape="close(true)">
        {{-- Apps --}}
        <div class="relative" @click.outside="open === 'apps' && close()">
            <button
                type="button"
                x-ref="appsTrigger"
                class="{{ $trigger }}"
                aria-haspopup="listbox"
                :aria-expanded="open === 'apps'"
                aria-controls="filter-apps-list"
                @click="toggle('apps')"
            >
                Apps: <span x-text="appLabel">Semua</span>
                <x-icon name="chevron-down" class="size-3.5 text-cd-muted" />
            </button>

            <div
                id="filter-apps-list"
                x-show="open === 'apps'"
                x-cloak
                role="listbox"
                aria-label="Apps"
                class="absolute left-0 z-20 mt-2 w-56 rounded-xl border border-cd-line bg-cd-surface p-1.5 shadow-lg sm:right-0 sm:left-auto"
            >
                <button type="button" role="option" :aria-selected="app === null" class="{{ $option }}" @click="selectApp(null)">
                    Semua
                    <x-icon name="check" class="size-4 text-cd-accent" x-show="app === null" />
                </button>
                <template x-for="item in apps" :key="item.value">
                    <button type="button" role="option" :aria-selected="app === item.value" class="{{ $option }}" @click="selectApp(item.value)">
                        <span x-text="item.label"></span>
                        <x-icon name="check" class="size-4 text-cd-accent" x-show="app === item.value" />
                    </button>
                </template>
            </div>
        </div>

        <span class="h-6 w-px bg-cd-line" aria-hidden="true"></span>

        {{-- Periode --}}
        <div class="relative" @click.outside="open === 'period' && close()">
            <button
                type="button"
                x-ref="periodTrigger"
                class="{{ $trigger }}"
                aria-haspopup="dialog"
                :aria-expanded="open === 'period'"
                aria-controls="filter-period-panel"
                @click="toggle('period')"
            >
                <x-icon name="calendar" class="size-4 text-cd-muted" />
                <span x-text="periodLabel"></span>
                <span class="text-xs font-normal text-cd-muted">WIB</span>
                <x-icon name="chevron-down" class="size-3.5 text-cd-muted" />
            </button>

            <div
                id="filter-period-panel"
                x-show="open === 'period'"
                x-cloak
                role="dialog"
                aria-label="Pilih periode"
                class="absolute right-0 z-20 mt-2 w-[min(calc(100vw-2rem),27rem)] rounded-xl border border-cd-line bg-cd-surface shadow-lg"
            >
                <div class="grid sm:grid-cols-[9rem_1fr]">
                    <div class="flex gap-1 overflow-x-auto border-b border-cd-line p-2 sm:flex-col sm:border-r sm:border-b-0">
                        <template x-for="item in presets" :key="item.value">
                            <button
                                type="button"
                                :aria-pressed="preset === item.value"
                                class="flex h-10 shrink-0 items-center justify-between gap-2 rounded-lg px-3 text-left text-sm whitespace-nowrap focus-visible:outline-2 focus-visible:outline-cd-accent"
                                :class="preset === item.value ? 'bg-cd-accent-tint font-bold text-cd-accent' : 'text-cd-ink hover:bg-cd-surface-2'"
                                @click="selectPreset(item.value)"
                            >
                                <span x-text="item.label"></span>
                                <x-icon name="check" class="hidden size-4 sm:block" x-show="preset === item.value" />
                            </button>
                        </template>
                    </div>

                    <div class="p-3">
                        <div class="flex items-center justify-between">
                            <button type="button" class="grid size-9 place-items-center rounded-lg text-cd-muted hover:bg-cd-surface-2 focus-visible:outline-2 focus-visible:outline-cd-accent" aria-label="Bulan sebelumnya" @click="shiftMonth(-1)">
                                <x-icon name="chevron-left" />
                            </button>
                            <p class="text-sm font-bold text-cd-ink" x-text="monthName" aria-live="polite"></p>
                            <button type="button" class="grid size-9 place-items-center rounded-lg text-cd-muted hover:bg-cd-surface-2 focus-visible:outline-2 focus-visible:outline-cd-accent" aria-label="Bulan berikutnya" @click="shiftMonth(1)">
                                <x-icon name="chevron-right" />
                            </button>
                        </div>

                        <div class="mt-2 grid grid-cols-7 text-center text-xs text-cd-muted" aria-hidden="true">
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
                                        class="h-9 w-full text-sm tabular-nums focus-visible:outline-2 focus-visible:outline-cd-accent"
                                        :class="date === from || date === to
                                            ? 'rounded-md bg-cd-accent font-bold text-cd-on-accent'
                                            : (inRange(date) ? 'bg-cd-accent-tint text-cd-ink' : 'rounded-md text-cd-ink hover:bg-cd-surface-2')"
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

                <div class="flex items-center justify-between gap-3 border-t border-cd-line px-4 py-3 text-[13px]">
                    <span class="font-semibold text-cd-ink tabular-nums" x-text="`${from} s/d ${to}`"></span>
                    <span class="text-cd-muted">Zona waktu WIB</span>
                </div>
            </div>
        </div>
    </div>
</div>
