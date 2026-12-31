{{-- Baris 1: navigasi (tampilan dan cakupan, segmented). Baris 2: pencarian dan filter. Filter berlaku di semua tampilan. --}}
@php
    $seg = 'inline-flex rounded-lg border border-line bg-soft p-1';
    $segItem = 'h-7 max-sm:h-11 rounded-md px-3 xl:max-[1439px]:px-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-primary';
@endphp
<div class="flex flex-wrap items-center gap-x-3 gap-y-2 xl:max-[1439px]:gap-x-2">
    <div class="{{ $seg }} order-1 max-sm:w-full max-sm:*:flex-1" role="group" aria-label="Pilih tampilan" id="task-view">
        <template x-for="item in views" :key="item.key">
            <button type="button" class="{{ $segItem }}" :class="view === item.key ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(view === item.key).toString()" @click="view = item.key" x-text="item.label"></button>
        </template>
    </div>

    <div class="-my-1 hidden basis-full sm:order-3 sm:block xl:hidden" aria-hidden="true"></div>

    {{-- Rentang Linimasa: 1 atau 2 minggu. --}}
    <div x-show="view === 'timeline'" x-cloak class="animate-none {{ $seg }} order-2 xl:order-1" role="group" aria-label="Rentang linimasa">
        @foreach (['week' => '1 Minggu', 'biweek' => '2 Minggu'] as $key => $label)
            <button type="button" class="{{ $segItem }}" :class="mode === '{{ $key }}' ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(mode === '{{ $key }}').toString()" @click="mode = '{{ $key }}'">{{ $label }}</button>
        @endforeach
    </div>

    {{-- Cakupan Papan dan Tabel: seluruh tugas lintas divisi, atau tugas dengan akun ini sebagai PIC aktif. --}}
    <div x-show="view === 'board' || view === 'table'" class="animate-none {{ $seg }} max-sm:order-2 max-sm:w-full max-sm:*:flex-1 sm:order-4 xl:order-2" role="group" aria-label="Cakupan tugas" data-task-scope id="task-scope">
        <template x-for="item in scopes" :key="item.key">
            <button type="button" class="{{ $segItem }}" :class="taskScope === item.key ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(taskScope === item.key).toString()" @click="taskScope = item.key" x-text="item.label"></button>
        </template>
    </div>

    {{-- Daftar aktif atau Arsip (tugas Done yang diarsipkan). Arsip hanya tersedia sebagai Tabel. --}}
    <div x-show="view === 'board' || view === 'table'" class="animate-none {{ $seg }} max-sm:order-3 sm:order-5 xl:order-3" role="group" aria-label="Daftar tugas" data-archive-toggle>
        <button type="button" class="{{ $segItem }}" :class="!showArchived ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="(!showArchived).toString()" @click="showArchived = false">Aktif</button>
        <button type="button" class="{{ $segItem }}" :class="showArchived ? 'bg-primary font-semibold text-white' : 'text-label hover:text-ink'" :aria-pressed="showArchived.toString()" @click="showArchived = true">Arsip</button>
    </div>

    {{-- Periode aktif: chip tersendiri supaya label panjang tidak memecah pilihan tampilan, cakupan, dan Aktif/Arsip.
         Dari 1280 px chip dan tombol tetap sebaris dengan pilihan tampilan (chip menyusut, teksnya dipotong); di bawah itu chip mengalir ke baris berikutnya. --}}
    <span x-show="appliedPeriod && (view === 'board' || view === 'table')" x-cloak class="animate-none inline-flex h-[38px] max-w-full min-w-0 items-center gap-1 rounded-lg border border-line bg-soft pr-1 pl-3 text-sm text-ink max-sm:order-5 max-sm:h-11 max-sm:basis-full sm:max-xl:order-6 xl:order-4 xl:ml-auto xl:max-w-72 xl:min-w-24 xl:flex-1 xl:basis-0">
        <span data-applied-period class="min-w-0 truncate max-sm:flex-1" :title="appliedPeriodLabel" x-text="appliedPeriodLabel"></span>
        <button type="button" class="inline-grid size-7 shrink-0 place-items-center rounded-md text-muted hover:bg-white hover:text-ink focus-visible:outline-2 focus-visible:outline-primary max-sm:size-9" aria-label="Hapus filter periode" @click="clearPeriod(); page = 1; load()">
            <x-icon name="close" class="size-3.5" />
        </button>
    </span>

    {{-- Filter Periode: tertutup secara default. --}}
    <div x-show="view === 'board' || view === 'table'" x-data="{ periodOpen: false }" class="animate-none relative ml-auto flex items-center gap-2 max-sm:order-4 max-sm:ml-0 max-sm:min-w-0 max-sm:flex-1 sm:order-2 xl:order-5" :class="appliedPeriod && 'xl:ml-0!'" @click.outside="periodOpen = false" @keydown.escape="if (periodOpen) { $event.stopPropagation(); periodOpen = false }">
        <button type="button" class="{{ $button }} h-[38px]! max-sm:h-[54px]! max-sm:flex-1" aria-haspopup="dialog" aria-controls="task-period-popover" :aria-expanded="periodOpen.toString()" @click="periodOpen = !periodOpen">
            <x-icon name="calendar" class="size-4" />
            Filter Periode
        </button>

        <div id="task-period-popover" x-show="periodOpen" x-cloak x-transition.opacity.duration.150ms class="absolute top-full right-0 z-30 mt-2 w-[min(32rem,calc(100vw-2rem))] rounded-panel border border-line bg-surface p-4 shadow-lg max-sm:fixed max-sm:inset-x-3 max-sm:top-auto max-sm:bottom-3 max-sm:mt-0 max-sm:max-h-[85dvh] max-sm:w-auto [@media(max-height:620px)]:max-sm:overflow-y-auto">
            {{-- Validasi periode ada di confirmPeriodFilter; validasi bawaan browser akan memblokir submit karena input mode lain yang tersembunyi. --}}
            <form x-show="view === 'board' || view === 'table'" x-cloak novalidate @submit.prevent="confirmPeriodFilter(); periodOpen = false" aria-labelledby="task-period-filter-title">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <h2 id="task-period-filter-title" class="text-sm font-semibold text-ink">Filter Periode</h2>
                    <button type="button" class="inline-grid size-11 shrink-0 place-items-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-primary sm:hidden" aria-label="Tutup filter periode" @click="periodOpen = false">
                        <x-icon name="close" class="size-4" />
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="block min-w-0">
                        <label for="task-period-basis" class="mb-1 block text-xs font-medium text-label">Dasar tanggal</label>
                        <x-dropdown id="task-period-basis" mobile-up model="periodFilter.basis" label="Dasar tanggal"
                            options="[{ value: 'start_date', label: 'Tanggal mulai' }, { value: 'deadline', label: 'Deadline' }]" />
                    </div>

                    <div class="block min-w-0">
                        <label for="task-period-mode" class="mb-1 block text-xs font-medium text-label">Jenis periode</label>
                        <x-dropdown id="task-period-mode" mobile-up model="periodFilter.mode" label="Jenis periode"
                            options="[{ value: '', label: 'Tanpa filter periode' }, { value: 'date', label: 'Tanggal tertentu' }, { value: 'month', label: 'Bulan tertentu' }, { value: 'year', label: 'Tahun tertentu' }, { value: 'range', label: 'Rentang tanggal' }]" />
                    </div>

                    <div x-show="periodFilter.mode === 'date'" x-cloak class="block min-w-0">
                        <label for="task-period-date" class="mb-1 block text-xs font-medium text-label">Tanggal</label>
                        <x-date-field id="task-period-date" inline mobile-up model="periodFilter.date" :clearable="false" />
                    </div>

                    <div x-show="periodFilter.mode === 'month'" x-cloak class="block min-w-0">
                        <label for="task-period-month" class="mb-1 block text-xs font-medium text-label">Bulan dan tahun</label>
                        <x-date-field id="task-period-month" inline mobile-up model="periodFilter.month" mode="month" placeholder="Pilih bulan" :clearable="false" />
                        <p id="task-period-month-error" x-show="periodYearError" x-cloak class="mt-1 text-xs text-red-600" role="alert" x-text="periodYearError"></p>
                    </div>

                    <div x-show="periodFilter.mode === 'year'" x-cloak class="block min-w-0">
                        <label for="task-period-year" class="mb-1 block text-xs font-medium text-label">Tahun</label>
                        <x-date-field id="task-period-year" inline mobile-up model="periodFilter.year" mode="year" placeholder="Pilih tahun" :clearable="false" />
                        <p id="task-period-year-error" x-show="periodYearError" x-cloak class="mt-1 text-xs text-red-600" role="alert" x-text="periodYearError"></p>
                    </div>

                    <template x-if="periodFilter.mode === 'range'">
                        <div class="grid min-w-0 grid-cols-1 gap-3 sm:col-span-2 sm:grid-cols-2">
                            <div class="block min-w-0">
                                <label for="task-period-start" class="mb-1 block text-xs font-medium text-label">Dari tanggal</label>
                                <x-date-field id="task-period-start" inline mobile-up model="periodFilter.startDate" :clearable="false" />
                            </div>
                            <div class="block min-w-0">
                                <label for="task-period-end" class="mb-1 block text-xs font-medium text-label">Sampai tanggal</label>
                                <x-date-field id="task-period-end" inline mobile-up model="periodFilter.endDate" :clearable="false" />
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-4 flex flex-col gap-1 border-t border-line pt-3 max-sm:sticky max-sm:-bottom-4 max-sm:-mx-4 max-sm:-mb-4 max-sm:bg-surface max-sm:p-4">
                    <div class="flex justify-end">
                        <button type="submit" class="{{ $primaryButton }} max-sm:w-full" :disabled="!canConfirmPeriodFilter">Terapkan Periode</button>
                    </div>
                    <p x-show="periodRangeError || periodError" x-cloak class="text-xs text-red-600 sm:text-right" role="alert" x-text="periodRangeError || periodError"></p>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4 xl:flex xl:flex-wrap xl:items-center">
    <label class="relative col-span-2 block min-w-0 sm:col-span-4 xl:max-[1439px]:basis-full min-[1440px]:min-w-48 min-[1440px]:max-w-sm min-[1440px]:flex-1 min-[1440px]:basis-48">
        <span class="sr-only">Cari judul tugas</span>
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-label" />
        <input id="task-search" type="search" x-model.debounce.200ms="filters.search" maxlength="150" placeholder="Cari judul tugas…"
            class="h-9 w-full rounded-lg border border-line bg-white pr-3 pl-9 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none max-sm:h-11">
    </label>

    {{-- Linimasa punya divisi sendiri (lihat jadwal lintas divisi), tapi tetap di bar filter yang sama. --}}
    <x-dropdown id="timeline-division" model="timelineDivision" label="Divisi linimasa" x-show="view === 'timeline'" x-cloak class="animate-none min-w-0 xl:max-[1439px]:flex-1 min-[1440px]:w-44"
        options="[{ value: '', label: 'Semua Divisi' }, ...timelineDivisionOptions.map((item) => ({ value: item.code_division, label: item.name }))]" />

    <x-dropdown id="task-division" model="filters.division" label="Divisi" x-show="view !== 'timeline'" class="animate-none min-w-0 xl:max-[1439px]:flex-1 min-[1440px]:w-44"
        options="[{ value: '', label: 'Semua Divisi' }, ...divisionOptions.map((item) => ({ value: item.code_division, label: item.name }))]" />

    {{-- PIC aktif dari tugas yang boleh dilihat akun ini; berlaku untuk Papan, Tabel, dan KPI. --}}
    <x-dropdown id="task-pic" model="filters.pic" label="PIC" x-show="view === 'board' || view === 'table'" class="animate-none min-w-0 xl:max-[1439px]:flex-1 min-[1440px]:w-44"
        options="[{ value: '', label: 'Semua PIC' }, ...picOptions.map((item) => ({ value: String(item.id), label: item.fullname }))]" />

    <x-dropdown id="task-priority" model="filters.priority" label="Prioritas" class="min-w-0 xl:max-[1439px]:flex-1 min-[1440px]:w-44"
        options="[{ value: '', label: 'Semua Prioritas' }, ...priorities.map((item) => ({ value: item.key, label: item.label }))]" />

    <x-dropdown id="task-status" model="filters.status" label="Status" class="min-w-0 xl:max-[1439px]:flex-1 min-[1440px]:w-44"
        options="[{ value: '', label: 'Semua Status' }, ...statuses.map((item) => ({ value: item.key, label: item.label }))]" />

    {{-- Satu-satunya tombol Atur Ulang Filter (kotak hasil kosong tidak punya tombol sendiri). Hanya tampil bila ada filter yang bisa diatur ulang. --}}
    <button type="button" x-show="hasActiveFilter || hasPeriodConfiguration" x-cloak class="{{ $button }} col-span-2 sm:col-span-1 xl:flex-none" @click="resetFilters()">Atur Ulang Filter</button>
</div>
