@php
    $card = 'rounded-panel border border-line bg-surface shadow-sm';
    $canManageDivisions = auth()->user()->can('create', App\Models\Division::class);
@endphp

<div
    x-data="divisionManagement(@js($canManageDivisions), tab === 'divisions')"
    @organization-tab-changed.window="activate($event.detail)"
    class="min-w-0"
>
        <section class="{{ $card }} mt-6 p-5 sm:p-6" aria-labelledby="division-list-title" :aria-busy="loading">
            <div class="flex items-center justify-between gap-3">
                <h2 id="division-list-title" class="text-lg font-semibold text-ink">Daftar Divisi</h2>

                @if ($canManageDivisions)
                    <button
                        type="button"
                        class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary-hover px-4 text-sm font-semibold text-white hover:bg-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
                        x-ref="divisionCreateButton" @click="openCreate()"
                    >
                        <x-icon name="plus" />
                        Tambah Divisi
                    </button>
                @endif
            </div>

            @unless ($canManageDivisions)
                <p class="mt-1 text-sm text-muted">Hanya Admin dan Manager yang dapat mengelola divisi.</p>
            @endunless
            <p x-show="!loading && !loadError" x-cloak class="mt-2 text-sm text-muted tabular-nums" role="group" aria-label="Ringkasan Divisi">
                <span class="font-semibold text-ink" x-text="divisions.length"></span> divisi ·
                <span class="font-semibold text-ink" x-text="totalMembers"></span> akun dalam divisi ·
                <span class="font-semibold text-ink" x-text="emptyDivisions"></span> divisi tanpa anggota
            </p>

            @include('pages.settings.components.division-filter')
            @include('pages.settings.components.division-table', ['canManage' => $canManageDivisions])
        </section>

        @if ($canManageDivisions)
            @include('pages.settings.components.division-create-modal')
            @include('pages.settings.components.division-edit-modal')
            @include('pages.settings.components.division-delete-modal')
            @include('pages.settings.components.discard-changes-modal', ['dialogPrefix' => 'discard-division'])
        @endif
</div>
