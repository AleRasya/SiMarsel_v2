{{-- Tab Data Talent: same list, form, and delete markup as the promo master tables; actions follow meta.can_manage from GET /talents. --}}
<div x-data="dataTalent" class="min-w-0">
    {{-- Kontrol dan tabel jadi dua kartu berjarak, sama dengan Daftar Konten. --}}
    <div class="space-y-4">
    <section class="flex flex-col gap-3 rounded-panel border border-line bg-surface p-3.5 sm:flex-row sm:items-center" aria-label="Pencarian talent">
        <div class="relative min-w-0 flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-label" />
            <input
                id="talent-search"
                type="search"
                x-model="search"
                placeholder="Cari nama talent"
                aria-label="Cari nama talent"
                class="h-11 w-full rounded-lg border border-line bg-white pr-3 pl-9 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"
            >
        </div>

        <button
            type="button"
            x-show="canManage"
            x-cloak
            class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            @click="openCreate()"
        >
            <x-icon name="plus" />
            Tambah Talent
        </button>
    </section>

        <div class="min-w-0 overflow-hidden rounded-panel border border-line bg-surface">
            <div class="overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" tabindex="0" role="region" aria-label="Daftar Talent">
                <table class="w-full text-left text-sm" :aria-busy="loading.toString()">
                    <caption class="sr-only">Daftar nama talent untuk pilihan Nama Talent di Manajemen Konten</caption>
                    <thead class="bg-soft text-xs font-semibold text-label">
                        <tr>
                            <th scope="col" class="px-4 py-3">
                                Nama Talent
                                {{-- Hidden while loading or failed, so no lone dash shows above the failure notice. --}}
                                <span x-show="!loading && !loadError" x-cloak aria-live="polite" class="ml-2 inline-flex rounded-full bg-white/20 px-2 py-0.5 tabular-nums" x-text="search.trim() ? `${filteredItems.length} dari ${items.length}` : items.length"></span>
                            </th>
                            <th x-show="canManage" x-cloak scope="col" class="w-px px-2 py-3 text-center sm:px-4">Aksi</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-line">
                        <template x-for="item in filteredItems" :key="item.id">
                            <tr x-show="!loading && !loadError" class="hover:bg-soft/60">
                                <td class="h-[52px] px-4 py-1 font-semibold break-words text-ink sm:h-11" x-text="item.label"></td>
                                <td x-show="canManage" class="px-2 py-1 text-center whitespace-nowrap sm:px-4">
                                    <div class="inline-flex items-center sm:gap-1">
                                        <button type="button" class="inline-flex min-h-11 items-center rounded-md px-2 font-semibold sm:min-h-9 text-primary sm:px-3 hover:bg-primary-soft hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-primary" :aria-label="'Edit ' + item.label" @click="openEdit(item)">Edit</button>
                                        <button type="button" class="inline-flex min-h-11 items-center rounded-md px-2 font-semibold text-muted sm:min-h-9 sm:px-3 hover:bg-red-50 hover:text-red-700 focus-visible:text-red-700 focus-visible:outline-2 focus-visible:outline-red-600" :aria-label="'Hapus ' + item.label" @click="openDelete(item)">Hapus</button>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <tr x-show="loading" x-cloak>
                            <td :colspan="canManage ? 2 : 1" class="px-4 py-10 text-center text-sm text-muted">Mengambil data talent…</td>
                        </tr>

                        <tr x-show="!loading && loadError" x-cloak>
                            <td :colspan="canManage ? 2 : 1" class="p-3"><x-failure-notice id="talent" error="loadError" retry="fetchItems()" /></td>
                        </tr>

                        <tr x-show="!loading && !loadError && items.length === 0" x-cloak>
                            <td :colspan="canManage ? 2 : 1" class="px-4 py-10 text-center">
                                <p class="text-sm font-medium text-ink">Belum ada data talent.</p>
                                <button x-show="canManage" type="button" class="mt-2 inline-flex min-h-11 items-center px-2 text-xs font-semibold text-primary hover:text-primary-hover" @click="openCreate()">Tambah Talent Pertama</button>
                            </td>
                        </tr>

                        <tr x-show="!loading && !loadError && items.length > 0 && filteredItems.length === 0" x-cloak>
                            <td :colspan="canManage ? 2 : 1" class="px-4 py-10 text-center">
                                <p class="text-sm font-medium text-ink">Tidak ada talent yang cocok.</p>
                                <p class="mt-1 text-xs text-muted">Coba ubah kata kunci pencarian.</p>
                                <button type="button" class="mt-2 inline-flex min-h-11 items-center px-2 text-xs font-semibold text-primary hover:text-primary-hover" @click="search = ''">Atur Ulang Pencarian</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Tambah and Edit share one form. --}}
    <x-popup id="talent-form" show="modal === 'form'" busy="saving" size="md">
        <x-slot:title><span x-text="editing ? 'Edit Talent' : 'Tambah Talent'">Tambah Talent</span></x-slot:title>
        <x-slot:description><span x-show="editing">Nama baru juga tampil di konten yang sudah memakai talent ini.</span></x-slot:description>

        <form class="mt-5 flex flex-col gap-4" novalidate @submit.prevent="submit()">
            <div>
                <label for="talent-label" class="mb-1.5 block text-xs font-semibold text-label">
                    Nama Talent
                </label>
                <input
                    id="talent-label"
                    data-dialog-initial
                    aria-required="true"
                    type="text"
                    x-model="label"
                    @input="errors.label = null"
                    class="h-11 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"
                    :class="errors.label && 'border-red-500!'"
                    :aria-invalid="Boolean(errors.label)"
                    aria-describedby="talent-label-error talent-label-hint"
                    placeholder="Contoh: Rina"
                    autocomplete="off"
                    maxlength="255"
                >
                <p id="talent-label-hint" x-show="!errors.label" class="mt-2.5 text-xs text-muted">Wajib diisi, maksimal 255 karakter.</p>
                <p id="talent-label-error" x-show="errors.label" x-text="errors.label" class="mt-2.5 text-xs text-red-600" role="alert"></p>
            </div>

            <p x-show="formError" x-text="formError" class="text-xs text-red-600" role="alert"></p>

            <x-popup.footer class="border-t border-line pt-4">
                <x-popup.button x-bind:disabled="saving" @click="closeModal()">Batal</x-popup.button>
                <x-popup.button variant="primary" type="submit" x-bind:disabled="saving"
                    x-text="saving ? 'Menyimpan…' : (editing ? 'Simpan Perubahan' : 'Simpan Talent')">Simpan Talent</x-popup.button>
            </x-popup.footer>
        </form>
    </x-popup>

    <x-popup id="talent-delete" show="modal === 'delete'" busy="saving" variant="danger" alert size="sm">
        <x-slot:title>Hapus Talent?</x-slot:title>
        <x-slot:description>
            Talent <strong class="font-semibold break-all text-ink" x-text="deleting?.label"></strong> tidak bisa dipilih lagi untuk konten.
            Konten yang sudah memakai talent ini tetap menampilkan namanya.
        </x-slot:description>

        <p x-show="formError" x-text="formError" class="mt-4 text-xs text-[#B91C1C]" role="alert"></p>

        <x-popup.footer>
            <x-popup.button data-dialog-initial x-bind:disabled="saving" @click="closeModal()">Batal</x-popup.button>
            <x-popup.button variant="danger" x-bind:disabled="saving" @click="confirmDelete()"
                x-text="saving ? 'Menghapus…' : 'Ya, Hapus'">Ya, Hapus</x-popup.button>
        </x-popup.footer>
    </x-popup>
</div>
