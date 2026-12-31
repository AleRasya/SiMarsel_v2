<div class="space-y-4">
    <x-failure-banner kind="session" />

    <div x-show="!$store.failures.sessionMerged($el)" class="space-y-4">

    <x-failure-notice id="options" error="optionsErrorMessage" retry="loadFilterOptions({ retry: true })" message="optionsErrorMessage" />

    {{-- Filter Bar --}}
    <section
        x-data="{ moreFilters: false }"
        x-effect="if (fromDashboard) moreFilters = true"
        aria-label="Filter Worksheet Manajemen Konten"
        class="flex flex-col gap-3 rounded-xl border p-3.5 border-tile-line bg-surface"
    >
        {{-- Row 1: Cakupan + Search + Period --}}
        <div class="flex flex-wrap items-center gap-2.5 max-sm:relative">
            <div
                class="inline-flex rounded-lg border border-tile-line bg-canvas p-1"
                role="group"
                aria-label="Cakupan daftar konten"
            >
                <template x-for="opt in [{ id: 'all', label: 'Semua konten' }, { id: 'mine', label: 'Tugas Saya' }]" :key="opt.id">
                    <button
                        type="button"
                        :aria-pressed="scope === opt.id"
                        @click="setScope(opt.id)"
                        class="rounded-md px-3 py-1 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-sm:px-2"
                        :class="scope === opt.id ? 'bg-primary text-white' : 'text-muted hover:text-ink'"
                        x-text="opt.label"
                    ></button>
                </template>
            </div>

            <div class="relative min-w-[200px] flex-1 max-sm:order-1">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 opacity-60" />
                <input
                    type="search"
                    x-model="filters.search"
                    @input.debounce.400ms="searchContents()"
                    placeholder="Cari judul konten"
                    aria-label="Cari judul konten"
                    class="h-9 w-full rounded-lg border pr-3 pl-9 text-xs transition-colors focus:outline-none border-field-line bg-canvas text-ink placeholder:text-muted focus:border-primary"
                />
            </div>

            <button
                type="button"
                @click="moreFilters = !moreFilters"
                :aria-expanded="moreFilters"
                aria-controls="worksheet-more-filters"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:hidden"
                :class="moreFilterCount > 0 ? 'border-primary bg-primary-soft text-primary' : 'border-field-line bg-canvas text-ink'"
            >
                <x-icon name="sliders" class="size-3.5 opacity-75" />
                <span x-text="moreFilterCount > 0 ? `Filter (${moreFilterCount})` : 'Filter'" aria-hidden="true"></span>
                <span class="sr-only">Filter lainnya</span>
                <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="moreFilters ? 'rotate-180' : ''" />
            </button>

            {{-- Custom Popover: Periode WIB (FigCraft Bar Filter Style) --}}
            <div class="sm:relative" :class="moreFilters ? '' : 'max-sm:hidden'" @click.outside="if (openMenu === 'period') openMenu = null">
                <button
                    type="button"
                    @click="toggleMenu('period')"
                    aria-label="Filter Periode WIB"
                    :aria-expanded="openMenu === 'period'"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-all duration-150 active:scale-[0.98]"
                    :class="openMenu === 'period'
                        ? ('border-primary bg-canvas text-ink ring-2 ring-primary/15')
                        : periodPreset !== 'this_month'
                            ? ('border-primary/30 bg-primary-soft text-primary')
                            : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                >
                    <x-icon name="calendar" class="size-3.5 opacity-75" />
                    <span x-text="activePeriod.badge"></span>
                    <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'period' ? 'rotate-180' : ''" />
                </button>

                <div
                    x-show="openMenu === 'period'"
                    x-cloak
                    x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-right"
                    x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 origin-top-right"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                    x-effect="if (openMenu === 'period') $nextTick(() => { $el.style.left = window.innerWidth < 640 ? '' : `${Math.min(0, window.innerWidth - 16 - $el.offsetParent.getBoundingClientRect().left - $el.offsetWidth)}px` })"
                    class="absolute left-0 z-40 mt-2 w-[360px] max-w-[92vw] overflow-hidden rounded-2xl border shadow-[0_16px_40px_rgba(23,33,43,0.16)] max-sm:left-0 max-sm:right-0 max-sm:w-full max-sm:max-w-none border-tile-line bg-canvas"
                >
                    <div class="grid grid-cols-1 sm:grid-cols-[136px_minmax(0,1fr)]">
                        {{-- Presets --}}
                        <div class="grid grid-cols-2 gap-1 border-b p-2.5 sm:block sm:space-y-1 sm:border-r sm:border-b-0 border-line">
                            <template x-for="preset in periodPresets" :key="preset.id">
                                <button
                                    type="button"
                                    @click="selectPeriodPreset(preset.id)"
                                    class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-xs font-medium transition-colors"
                                    :class="periodPreset === preset.id
                                        ? ('bg-primary-soft text-primary font-semibold')
                                        : ('text-ink hover:bg-soft')"
                                >
                                    <span x-text="preset.label"></span>
                                    <x-icon name="check" x-show="periodPreset === preset.id" class="size-3.5" />
                                </button>
                            </template>
                        </div>

                        {{-- Mini Calendar: klik dua tanggal untuk rentang custom --}}
                        <div class="p-3">
                            <div class="mb-2.5 flex items-center justify-between text-xs font-semibold">
                                <button type="button" @click="shiftPeriodCalendar(-1)" aria-label="Bulan sebelumnya" class="rounded px-1.5 hover:bg-black/5">&lsaquo;</button>
                                <span x-text="periodCalendarLabel"></span>
                                <button type="button" @click="shiftPeriodCalendar(1)" aria-label="Bulan berikutnya" class="rounded px-1.5 hover:bg-black/5">&rsaquo;</button>
                            </div>
                            <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-medium text-muted">
                                <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                            </div>
                            <div class="grid grid-cols-7 gap-y-1 text-center text-[11px] tabular-nums">
                                <template x-for="blank in periodCalendarBlanks" :key="`b-${blank}`"><span></span></template>
                                <template x-for="d in periodCalendarDays" :key="d.iso">
                                    <button
                                        type="button"
                                        @click="pickPeriodDay(d.iso)"
                                        class="inline-flex h-6 items-center justify-center font-medium transition-colors"
                                        :class="d.edge
                                            ? ('rounded-md bg-primary text-white font-bold')
                                            : d.inRange
                                                ? ('bg-primary-soft text-ink')
                                                : ('text-muted hover:bg-soft')"
                                        x-text="d.day"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between border-t px-3.5 py-2 text-[11px] border-line bg-surface text-muted"
                    >
                        <span class="font-medium tabular-nums" x-text="activePeriod.range"></span>
                        <span>Zona waktu WIB</span>
                    </div>
                </div>
            </div>

            {{-- Hidden on an empty result: that box has its own Reset Filter. --}}
            <button
                type="button"
                x-show="activeFilterCount > 0 && !(uiState === 'success' && filteredContents.length === 0)"
                x-cloak
                @click="resetFilters()"
                :aria-label="`Reset ${activeFilterCount} filter`"
                class="inline-flex h-9 shrink-0 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-urgent hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-sm:order-2"
            >
                <x-icon name="close" class="size-3.5" />
                <span x-text="`Reset (${activeFilterCount})`">Reset</span>
            </button>
        </div>

        {{-- Row 2: Apps and secondary filters in equal boxes --}}
        <div id="worksheet-more-filters" class="grid grid-cols-2 items-center gap-2 max-sm:relative sm:grid-cols-3 xl:grid-cols-6" :class="moreFilters ? '' : 'max-sm:hidden'">
            {{-- Custom Popover: Apps --}}
            <div class="sm:relative" @click.outside="if (openMenu === 'app') openMenu = null">
                <button
                    type="button"
                    @click="toggleMenu('app')"
                    aria-label="Filter Apps"
                    :aria-expanded="openMenu === 'app'"
                    class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-all duration-150 active:scale-[0.98]"
                    :class="openMenu === 'app'
                        ? ('border-primary bg-canvas text-ink ring-2 ring-primary/15')
                        : filters.app !== 'all'
                            ? ('border-primary/30 bg-primary-soft text-primary')
                            : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                >
                    <span class="min-w-0 truncate">Apps: <strong class="font-semibold" x-text="appFilterLabel"></strong></span>
                    <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'app' ? 'rotate-180' : ''" />
                </button>

                <div
                    x-show="openMenu === 'app'"
                    x-cloak
                    x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                    x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 origin-top"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                    class="absolute left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto border-tile-line bg-canvas"
                >
                    <button
                        type="button"
                        @click="selectFilter('app', 'all')"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors"
                        :class="filters.app === 'all'
                            ? ('bg-primary-soft text-primary font-semibold')
                            : ('text-ink hover:bg-soft')"
                    >
                        <span>Semua</span>
                        <x-icon name="check" x-show="filters.app === 'all'" class="size-3.5" />
                    </button>
                    <template x-for="app in options.apps" :key="app.id">
                        <button
                            type="button"
                            @click="selectFilter('app', app.id)"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors"
                            :class="filters.app === app.id
                                ? ('bg-primary-soft text-primary font-semibold')
                                : ('text-ink hover:bg-soft')"
                        >
                            <span x-text="app.label"></span>
                            <x-icon name="check" x-show="filters.app === app.id" class="size-3.5" />
                        </button>
                    </template>
                </div>
            </div>

                {{-- Tipe Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'type') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('type')"
                        aria-label="Filter Tipe"
                        :aria-expanded="openMenu === 'type'"
                        class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'type'
                            ? ('border-primary bg-canvas text-ink')
                            : filters.type !== 'all'
                                ? ('border-primary/30 bg-primary-soft text-primary')
                                : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                    >
                        <span class="min-w-0 truncate">Tipe: <strong class="font-semibold" x-text="typeFilterLabel"></strong></span>
                        <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'type' ? 'rotate-180' : ''" />
                    </button>

                    <div
                        x-show="openMenu === 'type'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto border-tile-line bg-canvas"
                    >
                        <template x-for="type in [{ id: 'all', label: 'Semua' }, { id: 'Video', label: 'Video' }, { id: 'Carousel', label: 'Carousel' }, { id: 'Singlepost', label: 'Singlepost' }]" :key="type.id">
                            <button
                                type="button"
                                @click="setTypeFilter(type.id); openMenu = null"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="filters.type === type.id ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                            >
                                <span x-text="type.label"></span>
                                <x-icon name="check" x-show="filters.type === type.id" class="size-3.5" />
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Status Produksi Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'status') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('status')"
                        aria-label="Filter Status Produksi"
                        class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'status'
                            ? ('border-primary bg-canvas text-ink')
                            : filters.productionStatus !== 'all'
                                ? ('border-primary/30 bg-primary-soft text-primary')
                                : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                    >
                        <span class="min-w-0 truncate">Status: <strong class="font-semibold" x-text="statusFilterLabel"></strong></span>
                        <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'status' ? 'rotate-180' : ''" />
                    </button>

                    <div
                        x-show="openMenu === 'status'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-52 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto border-tile-line bg-canvas"
                    >
                        <button
                            type="button"
                            @click="selectFilter('productionStatus', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.productionStatus === 'all' ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                        >
                            <span>Semua</span>
                            <x-icon name="check" x-show="filters.productionStatus === 'all'" class="size-3.5" />
                        </button>
                        <template x-for="st in options.productionStatuses" :key="st.id">
                            <button
                                type="button"
                                @click="selectFilter('productionStatus', st.id)"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="filters.productionStatus === st.id ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                            >
                                <span x-text="st.label"></span>
                                <x-icon name="check" x-show="filters.productionStatus === st.id" class="size-3.5" />
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Deadline Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'deadline') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('deadline')"
                        aria-label="Filter Deadline"
                        class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'deadline'
                            ? ('border-primary bg-canvas text-ink')
                            : filters.deadline !== 'all'
                                ? ('border-primary/30 bg-primary-soft text-primary')
                                : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                    >
                        <span class="min-w-0 truncate">Deadline: <strong class="font-semibold" x-text="deadlineFilterLabel"></strong></span>
                        <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'deadline' ? 'rotate-180' : ''" />
                    </button>

                    <div
                        x-show="openMenu === 'deadline'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-right"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-right"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute right-0 max-sm:left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto border-tile-line bg-canvas"
                    >
                        <template x-for="dl in deadlineOptions" :key="dl.id">
                            <button
                                type="button"
                                @click="selectFilter('deadline', dl.id)"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="filters.deadline === dl.id ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                            >
                                <span x-text="dl.label"></span>
                                <x-icon name="check" x-show="filters.deadline === dl.id" class="size-3.5" />
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Editor Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'editor') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('editor')"
                        aria-label="Filter PIC Produksi"
                        class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'editor'
                            ? ('border-primary bg-canvas text-ink')
                            : filters.editorId !== 'all'
                                ? ('border-primary/30 bg-primary-soft text-primary')
                                : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                    >
                        <span class="min-w-0 truncate">PIC: <strong class="font-semibold" x-text="editorFilterLabel"></strong></span>
                        <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'editor' ? 'rotate-180' : ''" />
                    </button>

                    <div
                        x-show="openMenu === 'editor'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-56 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto sm:max-xl:right-0 sm:max-xl:left-auto border-tile-line bg-canvas"
                    >
                        <button
                            type="button"
                            @click="selectFilter('editorId', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.editorId === 'all' ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                        >
                            <span>Semua</span>
                            <x-icon name="check" x-show="filters.editorId === 'all'" class="size-3.5" />
                        </button>
                        <template x-for="ed in options.editors" :key="ed.id">
                            <button
                                type="button"
                                @click="selectFilter('editorId', String(ed.id))"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="String(filters.editorId) === String(ed.id) ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                            >
                                <span x-text="ed.active ? (ed.fullname ?? ed.name) : `${ed.fullname ?? ed.name} · Nonaktif`"></span>
                                <x-icon name="check" x-show="String(filters.editorId) === String(ed.id)" class="size-3.5" />
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Divisi Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'division') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('division')"
                        aria-label="Filter Divisi"
                        class="inline-flex h-9 w-full items-center justify-between gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'division'
                            ? ('border-primary bg-canvas text-ink')
                            : filters.divisionId !== 'all'
                                ? ('border-primary/30 bg-primary-soft text-primary')
                                : ('border-field-line bg-canvas text-ink hover:bg-soft')"
                    >
                        <span class="min-w-0 truncate">Divisi: <strong class="font-semibold" x-text="divisionFilterLabel"></strong></span>
                        <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="openMenu === 'division' ? 'rotate-180' : ''" />
                    </button>

                    <div
                        x-show="openMenu === 'division'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto border-tile-line bg-canvas"
                    >
                        <button
                            type="button"
                            @click="selectFilter('divisionId', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.divisionId === 'all' ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                        >
                            <span>Semua</span>
                            <x-icon name="check" x-show="filters.divisionId === 'all'" class="size-3.5" />
                        </button>
                        <template x-for="div in options.divisions" :key="div.id">
                            <button
                                type="button"
                                @click="selectFilter('divisionId', String(div.id))"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="String(filters.divisionId) === String(div.id) ? ('bg-primary-soft text-primary font-semibold') : ('text-ink hover:bg-soft')"
                            >
                                <span x-text="div.name"></span>
                                <x-icon name="check" x-show="String(filters.divisionId) === String(div.id)" class="size-3.5" />
                            </button>
                        </template>
                    </div>
                </div>
        </div>

        {{-- Filter dari Dashboard tanpa kontrol sendiri (antrean produksi, metrik kontribusi) dan parameter URL yang diabaikan --}}
        <div x-show="deepLinkChips.length > 0 || deepLinkNotice" x-cloak data-deeplink class="flex flex-wrap items-center gap-2 text-xs">
            <template x-for="chip in deepLinkChips" :key="chip.key">
                <span
                    data-deeplink-chip
                    class="inline-flex items-center gap-1.5 font-semibold text-primary"
                >
                    <span>Dari Dashboard · <span x-text="chip.label"></span></span>
                    <button type="button" @click="clearDeepLinkChip(chip.key)" :aria-label="`Hapus filter ${chip.label}`" class="flex size-5 items-center justify-center rounded-full hover:bg-black/10">&times;</button>
                </span>
            </template>
            <p
                x-show="deepLinkNotice"
                data-deeplink-notice
                class="inline-flex items-center gap-2 rounded-lg border px-3 py-1 font-medium border-amber-200 bg-amber-50 text-amber-700"
            >
                <span x-text="deepLinkNotice"></span>
                <button type="button" @click="dismissDeepLinkNotice()" aria-label="Tutup pemberitahuan" class="flex size-5 items-center justify-center rounded-full hover:bg-black/10">&times;</button>
            </p>
        </div>
    </section>

        <div x-show="uiState === 'loading'" x-cloak aria-hidden="true" class="animate-pulse motion-reduce:animate-none grid grid-cols-2 gap-3 rounded-xl border border-tile-line p-3.5 sm:grid-cols-5">
            <template x-for="stat in 4" :key="stat">
                <div class="space-y-2">
                    <div class="h-3 w-20 rounded bg-soft"></div>
                    <div class="h-4 w-28 rounded bg-soft"></div>
                </div>
            </template>
        </div>

    <x-failure-notice id="summary" error="summaryError" retry="loadSummary()" message="$store.failures.isSession(summaryError) ? summaryError : 'Data belum bisa ditampilkan.'" />

    {{-- Resume Summary Strip --}}
    <section
        aria-label="Ringkasan konten"
        x-show="uiState !== 'loading' && uiState !== 'error' && filteredContents.length > 0"
        class="grid grid-cols-6 gap-x-3 gap-y-2 rounded-xl border border-tile-line bg-canvas p-3.5 xl:flex xl:flex-wrap xl:gap-x-12"
    >
        <div class="col-span-2">
            <p class="text-[11px] text-muted">Total</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums" x-text="`${summary.total} konten`"></p>
        </div>
        <div x-show="summary.ready" class="order-last col-span-6 sm:col-span-3 xl:order-none">
            <p class="text-[11px] text-muted">Komposisi tipe</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums" x-text="`${summary.byType.Video} Video · ${summary.byType.Carousel} Carousel · ${summary.byType.Singlepost} Singlepost`"></p>
        </div>
        <div x-show="summary.ready" class="order-last col-span-6 sm:col-span-3 xl:order-none">
            <p class="text-[11px] text-muted">Status produksi</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums" x-text="`${summary.inProgress} diproses · ${summary.revision} revisi · ${summary.published} tayang`"></p>
        </div>
        <div x-show="summary.ready" class="col-span-2">
            <p class="text-[11px] text-muted">Terlambat</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums text-urgent" x-text="`${summary.overdue} konten`"></p>
        </div>
        <div x-show="summary.ready" class="col-span-2">
            <p class="text-[11px] text-muted">Tanpa deadline</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums" x-text="`${summary.noDeadline} konten`"></p>
        </div>
    </section>

    {{-- Kegagalan beberapa bagian sekaligus: tepat di bawah filter. --}}
    <x-failure-banner kind="failure" ::class="darkMode ? 'bg-[#151B22]! border-[#5F6B78]! text-[#FF8FA9]!' : ''" />

    {{-- UI State: Loading --}}
    <div x-show="uiState === 'loading'" x-cloak data-state="loading" class="animate-pulse motion-reduce:animate-none" aria-busy="true" aria-label="Mengambil daftar konten">
        <div class="hidden overflow-hidden rounded-xl border border-tile-line xl:block">
            <template x-for="row in 6" :key="row">
                <div class="grid grid-cols-10 gap-6 border-b border-tile-line px-4 py-4 last:border-b-0">
                    <template x-for="cell in 10" :key="cell">
                        <div class="h-3 rounded bg-soft"></div>
                    </template>
                </div>
            </template>
        </div>
        <div class="space-y-3 xl:hidden">
            <template x-for="card in 3" :key="card">
                <div class="space-y-2.5 rounded-xl border border-tile-line p-4">
                    <div class="h-3 w-32 rounded bg-soft"></div>
                    <div class="h-4 w-3/4 rounded bg-soft"></div>
                    <div class="h-3 w-1/2 rounded bg-soft"></div>
                </div>
            </template>
        </div>
    </div>

    {{-- UI State: Error (bentuk sama dengan modul lain; tepat di bawah filter) --}}
    <x-failure-notice id="list" error="uiState === 'error' ? listError : ''" retry="retryLoad()" show="uiState === 'error'" data-state="error" ::class="darkMode ? 'bg-[#151B22]! border-[#5F6B78]! text-[#FF8FA9]!' : ''" />

    {{-- UI State: Not Found --}}
    <div
        x-show="uiState === 'not-found'"
        x-cloak
        data-state="not-found"
        class="rounded-xl border px-6 py-10 text-center border-tile-line bg-canvas"
    >
        <p class="text-sm font-semibold">Konten tidak ditemukan atau sudah dihapus</p>
        <button
            type="button"
            @click="openWorksheet(true)"
            class="mt-4 inline-flex h-9 items-center rounded-lg border px-4 text-xs font-semibold border-field-line text-ink hover:bg-soft"
        >
            Kembali ke Daftar Konten
        </button>
    </div>

    {{-- UI State: Success (Table + Mobile Cards + Empty States) --}}
    <div x-show="uiState === 'success'">
        {{-- Empty State: No Content at All --}}
        <div
            x-show="contents.length === 0 && !worksheetFiltered && scope === 'all'"
            x-cloak
            data-state="empty"
            class="rounded-xl border px-6 py-12 text-center border-tile-line bg-canvas"
        >
            <p class="text-sm font-semibold">Belum ada konten</p>
            <p class="mt-1 text-xs text-muted">
                Mulai buat konten Video, Carousel, atau Singlepost untuk periode ini
            </p>
            @can('manage', \App\Models\Content::class)
                <button
                    type="button"
                    x-show="canManage"
                    @click="openCreate('Video')"
                    class="mt-4 inline-flex h-9 items-center gap-1.5 rounded-lg px-4 text-xs font-semibold bg-primary text-white"
                >
                    <x-icon name="plus" class="size-3.5" />
                    Buat Konten
                </button>
            @endcan
        </div>

        {{-- Empty State: Tugas Saya without assigned contents --}}
        <div
            x-show="filteredContents.length === 0 && scope === 'mine' && !worksheetFiltered"
            x-cloak
            data-state="empty-mine"
            class="rounded-xl border px-6 py-10 text-center border-tile-line bg-canvas"
        >
            <p class="text-sm font-semibold">Belum ada konten yang ditugaskan ke akun ini</p>
            <p class="mt-1 text-xs text-muted">
                Hanya menampilkan konten yang kamu tangani.
            </p>
            <button
                type="button"
                @click="setScope('all')"
                class="mt-3 text-xs font-semibold text-primary hover:underline"
            >
                Lihat Semua Konten
            </button>
        </div>

        {{-- Empty State: Filtered Result Empty --}}
        <div
            x-show="filteredContents.length === 0 && (worksheetFiltered || (contents.length > 0 && scope === 'all'))"
            x-cloak
            data-state="empty-filter"
            class="rounded-xl border px-6 py-10 text-center border-tile-line bg-canvas"
        >
            <p class="text-sm font-semibold">Tidak ada konten yang cocok dengan filter aktif</p>
            <p class="mt-1 text-xs text-muted">
                Coba ubah filter tipe, Apps, periode, atau kata kunci pencarian
            </p>
            <button
                type="button"
                @click="resetFilters()"
                class="mt-3 text-xs font-semibold text-primary hover:underline"
            >
                Reset Filter
            </button>
        </div>

        {{-- Desktop Table --}}
        <div
            x-show="filteredContents.length > 0"
            class="hidden overflow-hidden rounded-xl border xl:block border-tile-line bg-canvas"
        >
            <div class="overflow-x-auto">
                <table class="grid w-full grid-cols-[minmax(160px,1.1fr)_auto_auto_auto_auto_minmax(130px,1fr)_minmax(150px,1fr)_auto_auto_auto] text-left text-xs">
                    <thead class="col-span-full grid grid-cols-subgrid">
                        <tr
                            class="col-span-full grid grid-cols-subgrid items-center border-b text-[11px] font-semibold border-line bg-soft text-muted"
                        >
                            <th class="py-3 pr-2 pl-4 whitespace-nowrap">Judul Konten</th>
                            <th class="px-2 py-3 whitespace-nowrap">Apps</th>
                            <th class="px-2 py-3 whitespace-nowrap">Tipe</th>
                            <th class="px-2 py-3 whitespace-nowrap">Status Produksi</th>
                            <th class="px-2 py-3 whitespace-nowrap">Deadline</th>
                            <th class="px-2 py-3 whitespace-nowrap">PIC Marketing</th>
                            <th class="px-2 py-3 whitespace-nowrap">PIC Produksi</th>
                            <th class="px-2 py-3 whitespace-nowrap">Talent</th>
                            <th class="px-2 py-3 text-center whitespace-nowrap">Link Hasil</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="col-span-full grid grid-cols-subgrid divide-y divide-line">
                        <template x-for="item in paginatedContents" :key="item.id">
                            <tr
                                @click="openDetail(item.id)"
                                class="col-span-full grid cursor-pointer grid-cols-subgrid items-center transition-colors hover:bg-soft"
                            >
                                <td class="min-w-0 py-3 pr-2 pl-4">
                                    <button type="button" @click.stop="openDetail(item.id)" :aria-label="`Detail ${item.title}`" class="rounded-sm text-left font-semibold underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" x-text="item.title"></button>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-muted">
                                        <template x-if="item.priority === 'priority:2'">
                                            <span>Trend</span>
                                        </template>
                                        <template x-if="item.archived">
                                            <span>Diarsipkan</span>
                                        </template>
                                    </div>
                                </td>

                                <td class="px-2 py-3 whitespace-nowrap" x-text="contentAppLabel(item)"></td>

                                <td class="px-2 py-3 whitespace-nowrap" x-text="item.type"></td>

                                <td
                                    class="px-2 py-3 whitespace-nowrap"
                                    @click.stop
                                >
                                    <template x-if="!item.archived && can(item, 'change_production_status')">
                                        <div>
                                            <button
                                                type="button"
                                                @click.stop="toggleTableStatusMenu(item.id, $el)"
                                                :aria-expanded="tableStatusMenu.open && tableStatusMenu.contentId === item.id"
                                                aria-haspopup="listbox"
                                                aria-label="Edit Status Produksi"
                                                class="group inline-flex flex-col items-start rounded-md px-1.5 py-1 -mx-1.5 -my-1 text-left transition-colors"
                                                :class="darkMode ? 'hover:bg-white/5' : 'hover:bg-black/5'"
                                            >
                                                <span class="inline-flex items-center gap-1 font-semibold">
                                                    <span
                                                        :class="{
                                                            'text-urgent': productionStatusObj(item.production_status).semantic === 'danger',
                                                            'text-emerald-700': productionStatusObj(item.production_status).semantic === 'success',
                                                        }"
                                                        x-text="productionStatusObj(item.production_status).label"
                                                    ></span>
                                                    <x-icon name="chevron-down" class="size-3 text-tile-sub transition-transform duration-150" ::class="tableStatusMenu.open && tableStatusMenu.contentId === item.id ? 'rotate-180' : ''" />
                                                </span>
                                                <span class="mt-1 flex items-center gap-1" aria-hidden="true">
                                                    <template x-for="dot in 7" :key="dot">
                                                        <span
                                                            class="size-1.5 rounded-full"
                                                            :class="dot <= productionStatusObj(item.production_status).stage
                                                                ? (productionStatusObj(item.production_status).semantic === 'danger'
                                                                    ? 'bg-urgent'
                                                                    : ('bg-primary'))
                                                                : ('bg-soft')"
                                                        ></span>
                                                    </template>
                                                </span>
                                            </button>
                                        </div>
                                    </template>

                                    <template x-if="item.archived || !can(item, 'change_production_status')">
                                        <div>
                                            <p
                                                class="font-semibold"
                                                :class="{
                                                    'text-urgent': productionStatusObj(item.production_status).semantic === 'danger',
                                                    'text-emerald-700': productionStatusObj(item.production_status).semantic === 'success',
                                                }"
                                                x-text="productionStatusObj(item.production_status).label"
                                            ></p>
                                            <div class="mt-1 flex items-center gap-1" aria-hidden="true">
                                                <template x-for="dot in 7" :key="dot">
                                                    <span
                                                        class="size-1.5 rounded-full"
                                                        :class="dot <= productionStatusObj(item.production_status).stage
                                                            ? (productionStatusObj(item.production_status).semantic === 'danger'
                                                                ? 'bg-urgent'
                                                                : ('bg-primary'))
                                                            : ('bg-soft')"
                                                    ></span>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </td>

                                <td class="px-2 py-3 whitespace-nowrap tabular-nums">
                                    <p class="font-medium" x-text="shortDate(item.upload_date)"></p>
                                    <p
                                        class="text-[11px]"
                                        :class="item.deadline_state === 'overdue'
                                            ? ('text-urgent')
                                            : ('text-muted')"
                                        x-text="item.upload_date && item.deadline_state !== 'done' ? item.deadline_note : ''"
                                    ></p>
                                </td>

                                <td class="min-w-0 px-2 py-3 font-medium" :class="item.marketing_user_id ? '' : 'text-tile-sub'">
                                    <span class="block truncate" :title="item.marketing_user_id ? item.marketing_label : null" x-text="item.marketing_user_id ? item.marketing_label : '-'"></span>
                                </td>

                                <td class="min-w-0 px-2 py-3 font-medium" :class="!editorObj(item.editor_account_id) || editorObj(item.editor_account_id)?.active === false ? 'text-tile-sub' : ''">
                                    <span
                                        class="block truncate"
                                        :title="editorObj(item.editor_account_id) ? `${editorObj(item.editor_account_id).fullname}${editorObj(item.editor_account_id).active === false ? ' (Nonaktif)' : ''}` : null"
                                        x-text="editorObj(item.editor_account_id)?.fullname ?? 'Belum ditugaskan'"
                                    ></span>
                                </td>

                                <td class="px-2 py-3 whitespace-nowrap" x-text="talentLabel(item.talent_name)"></td>

                                <td class="px-2 py-3 text-center whitespace-nowrap" @click.stop>
                                    <template x-if="item.link">
                                        <a
                                            :href="item.link"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 font-semibold hover:underline text-primary"
                                        >
                                            Buka
                                            <x-icon name="link" class="size-3" />
                                        </a>
                                    </template>
                                    <template x-if="!item.link">
                                        <span class="text-muted">-</span>
                                    </template>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap" @click.stop>
                                    <template x-if="!item.archived && canEditAny(item)">
                                        <button
                                            type="button"
                                            @click="openEdit(item)"
                                            class="font-semibold hover:underline text-primary"
                                        >
                                            Edit
                                        </button>
                                    </template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Footer Pagination --}}
            <div
                class="flex items-center justify-between border-t px-4 py-3 text-xs border-tile-line text-muted"
            >
                <span x-text="`Menampilkan ${paginatedContents.length} dari ${totalContents} konten`"></span>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        :disabled="page <= 1"
                        @click="goToPage(page - 1)"
                        class="rounded-md border px-2.5 py-1 text-xs font-medium disabled:opacity-40 border-field-line text-ink"
                    >
                        Sebelumnya
                    </button>
                    <span class="px-2 font-semibold tabular-nums" x-text="`${page} / ${totalPages}`"></span>
                    <button
                        type="button"
                        :disabled="page >= totalPages"
                        @click="goToPage(page + 1)"
                        class="rounded-md border px-2.5 py-1 text-xs font-medium disabled:opacity-40 border-field-line text-ink"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>

        {{-- Floating Status Produksi Popover for Desktop Table (rendered outside overflow container) --}}
        <template x-teleport="body">
            <div
                data-table-status-popover
                x-show="tableStatusMenu.open && activeTableStatusContent"
                x-cloak
                @click.stop
                @click.outside="closeTableStatusMenu()"
                @keydown.down.prevent="moveOption($event, 1)"
                @keydown.up.prevent="moveOption($event, -1)"
                @keydown.tab.prevent="escapeMenus()"
                :style="`top: ${tableStatusMenu.top}px; left: ${tableStatusMenu.left}px;`"
                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150"
                x-transition:enter-start="opacity-0 scale-[0.96]"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-[0.96]"
                class="fixed z-50 w-56 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)] bg-canvas text-ink"
                role="listbox"
                aria-label="Pilih Status Produksi"
            >
                <div class="space-y-0.5">
                    <template x-for="st in options.productionStatuses.filter((st) => canSetStatus(activeTableStatusContent, st.id))" :key="st.id">
                        <button
                            type="button"
                            role="option"
                            :aria-selected="activeTableStatusContent && activeTableStatusContent.production_status === st.id"
                            @click.stop="if (activeTableStatusContent) { updateContentProductionStatus(activeTableStatusContent.id, st.id); if (!postedInfo.open) menuTrigger?.focus({ preventScroll: true }) }"
                            class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                            :class="activeTableStatusContent && activeTableStatusContent.production_status === st.id
                                ? 'bg-tile font-medium'
                                : ('text-ink hover:bg-soft')"
                        >
                            <span class="flex size-4 items-center justify-center">
                                <x-icon name="check" x-show="activeTableStatusContent && activeTableStatusContent.production_status === st.id" class="size-3.5" aria-hidden="true" />
                            </span>
                            <span class="truncate text-[13px]" x-text="st.label"></span>
                            <span class="inline-flex items-center gap-0.5" aria-hidden="true">
                                <template x-for="dot in 7" :key="dot">
                                    <span
                                        class="size-1.5 rounded-full"
                                        :class="dot <= st.stage
                                            ? (st.semantic === 'danger' ? 'bg-red-600' : 'bg-primary')
                                            : ('bg-slate-300')"
                                    ></span>
                                </template>
                            </span>
                        </button>
                    </template>
                </div>
            </div>
        </template>

        {{-- Mobile Responsive Cards: phones stack, tablets use three columns. --}}
        <div x-show="filteredContents.length > 0" class="space-y-3 xl:hidden">
            <template x-for="item in paginatedContents" :key="`m-${item.id}`">
                <article
                    @click="openDetail(item.id)"
                    class="grid cursor-pointer grid-cols-[minmax(0,1fr)_auto] content-start gap-3 rounded-xl border p-4 transition-colors border-tile-line bg-canvas sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:gap-x-6"
                >
                    <div class="col-start-1 row-start-1 min-w-0 sm:row-span-2">
                        <h2 class="text-sm font-bold break-words"><button type="button" @click.stop="openDetail(item.id)" :aria-label="`Detail ${item.title}`" class="rounded-sm text-left font-bold underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" x-text="item.title"></button></h2>
                        <p class="mt-0.5 text-[11px] text-muted" x-text="`${item.code} · ${contentAppLabel(item)} · ${item.type}${item.archived ? ' · Diarsipkan' : ''}`"></p>
                        <p x-show="item.talent_name" class="mt-1 text-xs text-muted" x-text="`Talent: ${talentLabel(item.talent_name)}`"></p>
                    </div>

                        <div
                            class="relative col-start-2 row-start-1 self-start justify-self-end text-xs sm:col-start-3"
                            @click.stop
                            @click.outside="if (openMenu === 'ws-m-status-' + item.id) openMenu = null"
                        >
                            <template x-if="!item.archived && can(item, 'change_production_status')">
                                <div>
                                    <button
                                        type="button"
                                        @click.stop="toggleMenu('ws-m-status-' + item.id); if (openMenu) { const menu = $el.nextElementSibling; $nextTick(() => focusSelectedOption(menu)) }"
                                        :aria-expanded="openMenu === 'ws-m-status-' + item.id"
                                        aria-haspopup="listbox"
                                        aria-label="Edit Status Produksi"
                                        class="-mx-1.5 inline-flex min-h-9 items-center gap-1 rounded-md px-1.5 font-bold transition-colors"
                                        :class="[
                                            productionStatusObj(item.production_status).semantic === 'danger'
                                                ? 'text-urgent'
                                                : ('text-primary'),
                                            darkMode ? 'hover:bg-white/10' : 'hover:bg-black/5'
                                        ]"
                                    >
                                        <span x-text="productionStatusObj(item.production_status).label"></span>
                                        <x-icon name="chevron-down" class="size-3 transition-transform duration-150" ::class="openMenu === 'ws-m-status-' + item.id ? 'rotate-180' : ''" />
                                    </button>

                                    <div
                                        x-show="openMenu === 'ws-m-status-' + item.id"
                                        x-cloak
                                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-right"
                                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                        x-transition:leave="transition ease-in duration-100 origin-top-right"
                                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                        @keydown.down.prevent="moveOption($event, 1)"
                                        @keydown.up.prevent="moveOption($event, -1)"
                                        class="absolute right-0 z-40 mt-1.5 w-52 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)] bg-canvas"
                                        role="listbox"
                                        aria-label="Pilih Status Produksi"
                                    >
                                        <div class="space-y-0.5">
                                            <template x-for="st in options.productionStatuses.filter((st) => canSetStatus(item, st.id))" :key="st.id">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    :aria-selected="item.production_status === st.id"
                                                    @click.stop="updateContentProductionStatus(item.id, st.id); if (!postedInfo.open) menuTrigger?.focus({ preventScroll: true })"
                                                    class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                                    :class="item.production_status === st.id
                                                        ? 'bg-tile font-medium'
                                                        : ('text-ink hover:bg-soft')"
                                                >
                                                    <span class="flex size-4 items-center justify-center">
                                                        <x-icon name="check" x-show="item.production_status === st.id" class="size-3.5" aria-hidden="true" />
                                                    </span>
                                                    <span class="truncate text-[13px]" x-text="st.label"></span>
                                                    <span class="inline-flex items-center gap-0.5" aria-hidden="true">
                                                        <template x-for="dot in 7" :key="dot">
                                                            <span
                                                                class="size-1.5 rounded-full"
                                                                :class="dot <= st.stage
                                                                    ? (st.semantic === 'danger' ? 'bg-red-600' : 'bg-primary')
                                                                    : ('bg-slate-300')"
                                                            ></span>
                                                        </template>
                                                    </span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <template x-if="item.archived || !can(item, 'change_production_status')">
                                <span
                                    class="font-bold"
                                    :class="productionStatusObj(item.production_status).semantic === 'danger'
                                        ? 'text-urgent'
                                        : ('text-primary')"
                                    x-text="productionStatusObj(item.production_status).label"
                                ></span>
                            </template>
                        </div>

                    <dl class="col-span-2 grid grid-cols-[auto_minmax(0,1fr)] content-start gap-x-3 gap-y-1 text-xs sm:col-span-1 sm:col-start-2 sm:row-span-2 sm:row-start-1">
                        <dt class="text-muted">Deadline</dt>
                        <dd class="font-semibold tabular-nums">
                            <span x-text="shortDate(item.upload_date)"></span>
                            <span
                                x-show="item.upload_date && item.deadline_note && item.deadline_state !== 'done'"
                                :class="item.deadline_state === 'overdue' ? 'text-urgent' : 'text-muted'"
                                x-text="`· ${item.deadline_note}`"
                            ></span>
                        </dd>
                        <dt x-show="item.marketing_user_id" class="text-muted">PIC Marketing</dt>
                        <dd x-show="item.marketing_user_id" class="font-semibold break-words" x-text="item.marketing_label"></dd>
                        <dt class="text-muted">PIC Produksi</dt>
                        <dd class="font-semibold break-words" :title="editorObj(item.editor_account_id)?.active === false ? 'Nonaktif' : null" x-text="editorObj(item.editor_account_id)?.fullname ?? 'Belum ditugaskan'"></dd>
                    </dl>

                    <div
                        x-show="item.link || (!item.archived && canEditAny(item))"
                        class="col-span-2 flex items-center justify-between gap-3 border-t border-tile-line pt-3 text-xs sm:col-span-1 sm:col-start-3 sm:row-start-2 sm:justify-end sm:self-end sm:border-t-0 sm:pt-0"
                        @click.stop
                    >
                        <template x-if="item.link">
                            <a :href="item.link" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center gap-1 font-semibold text-primary">
                                Link Hasil
                                <x-icon name="link" class="size-3" />
                            </a>
                        </template>
                        <template x-if="!item.archived && canEditAny(item)">
                            <button type="button" @click="openEdit(item)" class="ml-auto inline-flex min-h-11 items-center rounded-lg border border-field-line px-5 font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                Edit
                            </button>
                        </template>
                    </div>
                </article>
            </template>
        </div>
    </div>
    </div>
</div>
