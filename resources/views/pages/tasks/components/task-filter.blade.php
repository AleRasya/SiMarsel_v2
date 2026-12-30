@php
    $periodControlClass = 'h-9 w-full rounded-lg border border-line bg-white pr-8 pl-3 text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none';
@endphp

{{-- Baris 1: navigasi (tampilan dan cakupan, segmented). Baris 2: pencarian dan filter. Filter berlaku di semua tampilan. --}}
@php
    $seg = 'inline-flex rounded-lg border border-line bg-soft p-1';
    $segItem = 'h-7 rounded-md px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-primary';
@endphp
<div class="flex flex-wrap items-center gap-x-3 gap-y-2">
    <div class="{{ $seg }}" role="group" aria-label="Pilih tampilan" id="task-view">
        <template x-for="item in views" :key="item.key">
            <button type="button" class="{{ $segItem }}" :class="view === item.key ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(view === item.key).toString()" @click="view = item.key" x-text="item.label"></button>
        </template>
    </div>

    {{-- Rentang Linimasa: 1 atau 2 minggu. --}}
    <div x-show="view === 'timeline'" x-cloak class="animate-none {{ $seg }}" role="group" aria-label="Rentang linimasa">
        @foreach (['week' => '1 Minggu', 'biweek' => '2 Minggu'] as $key => $label)
            <button type="button" class="{{ $segItem }}" :class="mode === '{{ $key }}' ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(mode === '{{ $key }}').toString()" @click="mode = '{{ $key }}'">{{ $label }}</button>
        @endforeach
    </div>

    {{-- Cakupan Papan dan Tabel: seluruh tugas lintas divisi, atau tugas dengan akun ini sebagai PIC aktif. --}}
    <div x-show="view === 'board' || view === 'table'" class="animate-none {{ $seg }}" role="group" aria-label="Cakupan tugas" data-task-scope id="task-scope">
        <template x-for="item in scopes" :key="item.key">
            <button type="button" class="{{ $segItem }}" :class="taskScope === item.key ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(taskScope === item.key).toString()" @click="taskScope = item.key" x-text="item.label"></button>
        </template>
    </div>

    {{-- Daftar aktif atau Arsip (tugas Done yang diarsipkan). Arsip hanya tersedia sebagai Tabel. --}}
    <div x-show="view === 'board' || view === 'table'" class="animate-none {{ $seg }}" role="group" aria-label="Daftar tugas" data-archive-toggle>
        <button type="button" class="{{ $segItem }}" :class="!showArchived ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(!showArchived).toString()" @click="showArchived = false">Aktif</button>
        <button type="button" class="{{ $segItem }}" :class="showArchived ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="showArchived.toString()" @click="showArchived = true">Arsip</button>
    </div>

    {{-- Filter Periode: tertutup secara default; saat aktif tampil sebagai satu chip dengan tombol hapus. --}}
    <div x-show="view === 'board' || view === 'table'" x-data="{ periodOpen: false }" class="animate-none relative ml-auto flex items-center gap-2" @click.outside="periodOpen = false" @keydown.escape="if (periodOpen) { $event.stopPropagation(); periodOpen = false }">
        <span x-show="appliedPeriod" x-cloak class="inline-flex h-9 items-center gap-1 rounded-lg border border-line bg-soft pr-1 pl-3 text-sm text-ink">
            <span data-applied-period x-text="appliedPeriodLabel"></span>
            <button type="button" class="inline-grid size-7 place-items-center rounded-md text-muted hover:bg-white hover:text-ink focus-visible:outline-2 focus-visible:outline-primary" aria-label="Hapus filter periode" @click="clearPeriod(); page = 1; load()">
                <x-icon name="close" class="size-3.5" />
            </button>
        </span>
        <button type="button" class="{{ $button }}" aria-haspopup="dialog" aria-controls="task-period-popover" :aria-expanded="periodOpen.toString()" @click="periodOpen = !periodOpen">
            <x-icon name="calendar" class="size-4" />
            Filter Periode
        </button>

        <div id="task-period-popover" x-show="periodOpen" x-cloak x-transition.opacity.duration.150ms class="absolute top-full right-0 z-30 mt-2 w-[min(44rem,calc(100vw-2rem))] rounded-panel border border-line bg-surface p-4 shadow-lg">
            {{-- Validasi periode ada di confirmPeriodFilter; validasi bawaan browser akan memblokir submit karena input mode lain yang tersembunyi. --}}
            <form x-show="view === 'board' || view === 'table'" x-cloak novalidate @submit.prevent="confirmPeriodFilter(); periodOpen = false" aria-labelledby="task-period-filter-title">
                <div class="mb-3">
                    <h2 id="task-period-filter-title" class="text-sm font-semibold text-ink">Filter Periode</h2>
                    <p class="mt-0.5 text-xs text-muted">Pilih tanggal mulai atau deadline. Rentang mencakup tanggal awal dan akhir. Tugas tanpa tanggal tersebut tidak ditampilkan.</p>
                </div>

                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="block min-w-0">
                        <span class="mb-1 block text-xs font-medium text-label">Dasar Tanggal</span>
                        <x-dropdown id="task-period-basis" model="periodFilter.basis" label="Dasar Tanggal"
                            options="[{ value: 'start_date', label: 'Tanggal Mulai' }, { value: 'deadline', label: 'Deadline' }]" />
                    </div>

                    <div class="block min-w-0">
                        <span class="mb-1 block text-xs font-medium text-label">Jenis Periode</span>
                        <x-dropdown id="task-period-mode" model="periodFilter.mode" label="Jenis Periode"
                            options="[{ value: '', label: 'Tanpa filter periode' }, { value: 'date', label: 'Tanggal tertentu' }, { value: 'month', label: 'Bulan tertentu' }, { value: 'year', label: 'Tahun tertentu' }, { value: 'range', label: 'Rentang tanggal' }]" />
                    </div>

                    <label x-show="periodFilter.mode === 'date'" x-cloak class="block min-w-0">
                        <span class="mb-1 block text-xs font-medium text-label">Tanggal</span>
                        <input id="task-period-date" type="date" max="9999-12-31" x-model="periodFilter.date" class="{{ $periodControlClass }}">
                    </label>

                    <label x-show="periodFilter.mode === 'month'" x-cloak class="block min-w-0">
                        <span class="mb-1 block text-xs font-medium text-label">Bulan dan Tahun</span>
                        <input id="task-period-month" type="month" min="1000-01" max="9999-12" x-model="periodFilter.month"
                            :aria-invalid="Boolean(periodYearError)" aria-describedby="task-period-month-error" class="{{ $periodControlClass }}">
                        <p id="task-period-month-error" x-show="periodYearError" x-cloak class="mt-1 text-xs text-red-600" role="alert" x-text="periodYearError"></p>
                    </label>

                    <label x-show="periodFilter.mode === 'year'" x-cloak class="block min-w-0">
                        <span class="mb-1 block text-xs font-medium text-label">Tahun</span>
                        <input id="task-period-year" type="number" inputmode="numeric" min="1000" max="9999" step="1" placeholder="Contoh: 2009"
                            x-model="periodFilter.year" :aria-invalid="Boolean(periodYearError)" aria-describedby="task-period-year-error" class="{{ $periodControlClass }}">
                        <p id="task-period-year-error" x-show="periodYearError" x-cloak class="mt-1 text-xs text-red-600" role="alert" x-text="periodYearError"></p>
                    </label>

                    <template x-if="periodFilter.mode === 'range'">
                        <div class="grid min-w-0 grid-cols-2 gap-2 sm:col-span-2">
                            <label class="block min-w-0">
                                <span class="mb-1 block text-xs font-medium text-label">Dari Tanggal</span>
                                <input id="task-period-start" type="date" max="9999-12-31" x-model="periodFilter.startDate" class="{{ $periodControlClass }}">
                            </label>
                            <label class="block min-w-0">
                                <span class="mb-1 block text-xs font-medium text-label">Sampai Tanggal</span>
                                <input id="task-period-end" type="date" max="9999-12-31" x-model="periodFilter.endDate" class="{{ $periodControlClass }}">
                            </label>
                        </div>
                    </template>

                    <div class="flex flex-col justify-end gap-1">
                        <button type="submit" class="{{ $button }} w-full" :disabled="!canConfirmPeriodFilter">Terapkan Periode</button>
                        <p x-show="periodRangeError || periodError" x-cloak class="text-xs text-red-600" role="alert" x-text="periodRangeError || periodError"></p>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="mt-3 flex flex-wrap items-center gap-2">
    <label class="relative block min-w-0 basis-full sm:min-w-48 sm:max-w-sm sm:flex-1 sm:basis-48">
        <span class="sr-only">Cari judul tugas</span>
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-label" />
        <input id="task-search" type="search" x-model.debounce.200ms="filters.search" maxlength="150" placeholder="Cari judul tugas…"
            class="h-9 w-full rounded-lg border border-line bg-white pr-3 pl-9 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none">
    </label>

    <div class="contents">
        {{-- Linimasa punya divisi sendiri (lihat jadwal lintas divisi), tapi tetap di bar filter yang sama. --}}
        <div x-show="view === 'timeline'" x-cloak class="animate-none min-w-0 basis-full sm:flex-none sm:basis-auto">
            <x-dropdown id="timeline-division" model="timelineDivision" label="Divisi linimasa" class="sm:w-40"
                options="[{ value: '', label: 'Semua Divisi' }, ...timelineDivisionOptions.map((item) => ({ value: item.code_division, label: item.name }))]" />
        </div>

        <div x-show="view !== 'timeline'" class="animate-none min-w-0 basis-full sm:flex-none sm:basis-auto">
            <x-dropdown id="task-division" model="filters.division" label="Divisi" class="sm:w-40"
                options="[{ value: '', label: 'Semua Divisi' }, ...divisionOptions.map((item) => ({ value: item.code_division, label: item.name }))]" />
        </div>

        {{-- PIC aktif dari tugas yang boleh dilihat akun ini; berlaku untuk Papan, Tabel, dan KPI. --}}
        <div x-show="view === 'board' || view === 'table'" class="animate-none min-w-0 basis-full sm:flex-none sm:basis-auto">
            <x-dropdown id="task-pic" model="filters.pic" label="PIC" class="sm:w-40"
                options="[{ value: '', label: 'Semua PIC' }, ...picOptions.map((item) => ({ value: String(item.id), label: item.fullname }))]" />
        </div>

        <x-dropdown id="task-priority" model="filters.priority" label="Prioritas" class="min-w-36 flex-1 sm:w-40 sm:min-w-0 sm:flex-none"
            options="[{ value: '', label: 'Semua Prioritas' }, ...priorities.map((item) => ({ value: item.key, label: item.label }))]" />

        <x-dropdown id="task-status" model="filters.status" label="Status" class="min-w-36 flex-1 sm:w-40 sm:min-w-0 sm:flex-none"
            options="[{ value: '', label: 'Semua Status' }, ...statuses.map((item) => ({ value: item.key, label: item.label }))]" />

        <button type="button" class="h-9 shrink-0 rounded-lg px-2 text-sm font-semibold text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-40" :disabled="!hasActiveFilter && !hasPeriodConfiguration" @click="resetFilters()">Atur Ulang Filter</button>
    </div>
</div>
