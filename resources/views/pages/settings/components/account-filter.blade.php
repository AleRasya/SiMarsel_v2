<div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
    <label class="relative block w-full sm:max-w-sm">
        <span class="sr-only">Cari Akun</span>
        <svg class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-label" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
            <circle cx="11" cy="11" r="7" />
            <path d="M20 20l-3.5-3.5" />
        </svg>
        <input
            type="search"
            x-model="search"
            placeholder="Cari nama, username, atau divisi…"
            class="h-11 w-full rounded-lg border border-label bg-surface pr-3 pl-9 text-sm text-ink placeholder:text-label focus:border-primary-hover focus:ring-2 focus:ring-primary/20 focus:outline-none"
        >
    </label>

    <label class="relative block w-full sm:w-52 sm:shrink-0">
        <span class="sr-only">Filter Divisi</span>
        <select
            x-model="filterDivision"
            class="h-11 w-full appearance-none rounded-lg border border-label bg-surface px-3 pr-9 text-sm text-ink focus:border-primary-hover focus:ring-2 focus:ring-primary/20 focus:outline-none"
        >
            <option value="">Semua Divisi</option>
            <option value="__unassigned__">Tanpa Divisi</option>
            <template x-for="division in divisions" :key="division.id">
                <option :value="division.code_division" x-text="division.name"></option>
            </template>
        </select>
        <svg class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-label" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 9l6 6 6-6" />
        </svg>
    </label>

    <x-dropdown id="account-filter-status" model="filterStatus" options="statusOptions" label="Filter Status"
        class="w-full sm:w-44 sm:shrink-0 [&>button]:h-11 [&>button]:border-label [&>button]:bg-surface" />

    <p x-show="!loading && !loadError" class="text-xs text-muted sm:ml-auto" aria-live="polite">
        Menampilkan <span class="font-semibold text-ink" x-text="filteredUsers.length"></span>
        dari <span x-text="users.length"></span> akun
    </p>
</div>
