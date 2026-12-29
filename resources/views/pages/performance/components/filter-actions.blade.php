{{-- Atur Ulang dan Export Data di baris filter. Memakai dashboardFilter dan dashboardReportExport dari section induknya. --}}
<button type="button" class="inline-flex h-9 items-center rounded-lg px-3 text-sm font-semibold text-muted hover:bg-soft hover:text-ink" @click="resetFilter()">
    Atur Ulang
</button>
<div data-dashboard-slot="dashboard-export">
    <button type="button" class="{{ $exportButton }} gap-2 disabled:cursor-not-allowed disabled:opacity-50" :disabled="exporting || filterInvalid" :aria-busy="exporting.toString()" @click="exportReport()">
        <x-icon name="download" class="size-4" />
        Export Data
    </button>
</div>
