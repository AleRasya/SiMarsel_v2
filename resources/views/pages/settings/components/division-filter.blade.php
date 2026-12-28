<div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
    <label class="relative block w-full sm:max-w-sm">
        <span class="sr-only">Cari Divisi</span>
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-label" />
        <input
            type="search"
            x-model="search"
            placeholder="Cari kode atau nama divisi…"
            class="h-11 w-full rounded-lg border border-label bg-surface pr-3 pl-9 text-sm text-ink placeholder:text-label focus:border-primary-hover focus:ring-2 focus:ring-primary/20 focus:outline-none"
        >
    </label>

    <p x-show="!loading && !loadError" class="text-xs text-muted sm:ml-auto" aria-live="polite">
        Menampilkan <span class="font-semibold text-ink" x-text="filteredDivisions.length"></span>
        dari <span x-text="divisions.length"></span> divisi
    </p>
</div>
