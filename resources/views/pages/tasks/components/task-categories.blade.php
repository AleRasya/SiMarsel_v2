{{-- Tab Kategori (Admin, Manajer, Supervisor). Tabel: Kategori, Diperbarui, Status, Aksi (kontrol interaktif berdampingan di kanan). Di HP tiap baris menumpuk. --}}
@php
    $cols = 'grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.1fr)_minmax(0,1.1fr)]';
    $linkAction = 'inline-flex min-h-9 items-center rounded-md px-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-primary';
@endphp
<div x-data="taskCategories" x-show="section === 'categories'" x-cloak data-task-categories>
    <section class="overflow-hidden rounded-panel border border-line bg-canvas shadow-sm mt-4" aria-labelledby="category-master-title">
        <div class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
            <div class="min-w-0">
                <h2 id="category-master-title" class="text-sm font-semibold text-ink">Kategori Pekerjaan</h2>
            </div>
            <button type="button" class="{{ $primaryButton }}" x-ref="addCategory" @click="openForm()"><x-icon name="plus" class="size-4" /> Tambah Kategori</button>
        </div>

        <p x-show="state === 'loading'" class="px-4 pb-5 text-sm text-muted sm:px-5" role="status">Mengambil kategori…</p>
        <x-failure-notice id="categories" error="state === 'error' ? message : ''" retry="load()" show="state === 'error'" class="mx-4 mb-5 sm:mx-5" />
        <p x-show="state === 'ready' && !categories.length" class="px-4 pb-5 text-sm text-muted sm:px-5">Belum ada kategori pekerjaan.</p>

        <div x-show="state === 'ready' && categories.length" role="table" aria-label="Daftar kategori pekerjaan">
            <div role="row" class="hidden border-y border-line bg-sidebar-accent px-5 py-2.5 text-xs font-semibold text-sidebar-accent-text sm:grid {{ $cols }} gap-x-4">
                <span role="columnheader">Kategori</span>
                <span role="columnheader">Diperbarui</span>
                <span role="columnheader">Status</span>
                <span role="columnheader" class="text-right sm:pr-2">Aksi</span>
            </div>

            <template x-for="category in categories" :key="category.id">
                <div role="row" class="grid items-center gap-x-4 gap-y-2 border-t border-line px-4 py-3.5 first:border-t-0 sm:px-5 sm:first:border-t {{ $cols }}" :data-category="category.id">
                    <div role="cell" class="order-1 min-w-0 sm:order-none">
                        <p class="text-sm font-semibold break-words" :class="category.is_active ? 'text-ink' : 'text-muted'" x-text="category.name"></p>
                        {{-- Peringatan muncul saat tombol terkunci ditekan (mouse, sentuhan, atau keyboard), bukan selalu tampil. --}}
                        <p :id="`category-lock-${category.id}`" x-show="lockedId === category.id && lockReason(category)" x-cloak class="mt-1 flex items-start gap-1.5 text-xs font-medium text-amber-800" role="note">
                            <x-icon name="alert" class="mt-px size-3.5 shrink-0" />
                            <span x-text="lockReason(category)"></span>
                        </p>
                    </div>

                    <div class="order-3 col-span-2 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm sm:order-none sm:contents">
                        <div role="cell" class="tabular-nums" :class="category.is_active ? 'text-ink' : 'text-muted'">
                            <span class="text-xs text-label sm:hidden">Diperbarui: </span><span x-text="updatedLabel(category)"></span>
                        </div>
                        <div role="cell" class="max-sm:basis-full">
                            <button type="button" role="switch" class="inline-flex min-h-9 items-center gap-2 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60"
                                :aria-checked="category.is_active.toString()" :aria-label="`Status kategori ${category.name}`"
                                :disabled="busy || !(category.can_activate || category.can_deactivate)" @click="toggle(category)">
                                <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors" :class="category.is_active ? 'bg-primary' : 'bg-line'" aria-hidden="true">
                                    <span class="absolute top-0.5 size-4 rounded-full bg-white shadow transition-all" :class="category.is_active ? 'left-[1.125rem]' : 'left-0.5'"></span>
                                </span>
                                <span :class="category.is_active ? 'text-ink' : 'text-muted'" x-text="category.is_active ? 'Aktif' : 'Nonaktif'"></span>
                            </button>
                        </div>
                    </div>

                    <div role="cell" class="order-2 flex items-center justify-end gap-1 sm:order-none">
                        <button type="button" class="{{ $linkAction }} text-primary hover:bg-soft aria-disabled:cursor-not-allowed aria-disabled:text-label aria-disabled:opacity-60 aria-disabled:hover:bg-transparent" :aria-disabled="(!category.can_edit).toString()" :aria-describedby="!category.can_edit ? `category-lock-${category.id}` : null" @click="category.can_edit ? openForm(category) : explain(category)" :aria-label="`Edit kategori ${category.name}`">Edit</button>
                        <button type="button" class="{{ $linkAction }} text-ink hover:bg-red-50 hover:text-red-700 aria-disabled:cursor-not-allowed aria-disabled:text-label aria-disabled:opacity-60 aria-disabled:hover:bg-transparent" :aria-disabled="(!category.can_delete).toString()" :aria-describedby="!category.can_delete ? `category-lock-${category.id}` : null" @click="category.can_delete ? (deleting = category) : explain(category)" :aria-label="`Hapus kategori ${category.name}`">Hapus</button>
                    </div>
                </div>
            </template>

        </div>
    </section>

    <x-popup id="category-form" show="editing" close="!busy && (editing = null)" busy="busy" size="md"
        @keydown.escape.stop="!busy && (editing = null)">
        <x-slot:title><span x-text="editing?.id ? 'Edit Kategori' : 'Tambah Kategori'"></span></x-slot:title>

        <form class="mt-5 flex flex-col gap-4" novalidate @submit.prevent="save()" :aria-busy="busy">
            <p x-show="editing?.code === 'lainnya'" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori bawaan Lainnya meminta keterangan jenis pekerjaan pada setiap tugas. Perubahan di sini memengaruhi tugas yang memakainya.</p>
            <div>
                <label for="category-name" class="mb-1.5 block text-xs font-semibold text-label">Nama Kategori <span class="text-red-500">*</span></label>
                <input id="category-name" type="text" data-dialog-initial x-model="form.name" maxlength="100" class="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none" :class="errors.name && 'border-red-500!'">
                <p x-show="errors.name" x-text="errors.name" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <div>
                <label for="category-description" class="mb-1.5 block text-xs font-semibold text-label">Deskripsi <span class="text-red-500">*</span></label>
                <textarea id="category-description" x-model="form.description" rows="3" maxlength="1000" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none" :class="errors.description && 'border-red-500!'"></textarea>
                <p x-show="errors.description" x-text="errors.description" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <x-popup.footer class="border-t border-line pt-4">
                <x-popup.button x-bind:disabled="busy" @click="editing = null">Batal</x-popup.button>
                <x-popup.button variant="primary" type="submit" x-bind:disabled="busy" x-text="busy ? 'Menyimpan…' : 'Simpan'">Simpan</x-popup.button>
            </x-popup.footer>
        </form>
    </x-popup>

    <x-popup id="category-delete" show="deleting" close="!busy && (deleting = null)" busy="busy" variant="danger" alert size="sm"
        @keydown.escape.stop="!busy && (deleting = null)">
        <x-slot:title>Hapus kategori <span x-text="deleting?.name"></span>?</x-slot:title>
        <x-slot:description>Kategori yang dihapus tidak bisa dipilih lagi.</x-slot:description>

        <p x-show="deleting?.is_used" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori ini sudah digunakan tugas. Tugas dan historinya tetap menampilkan kategori ini.</p>
        <p x-show="deleting?.code === 'lainnya'" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Ini kategori bawaan Lainnya. Setelah dihapus, tugas baru tidak lagi dapat memakai keterangan bebas.</p>

        <x-popup.footer>
            <x-popup.button data-dialog-initial x-bind:disabled="busy" @click="deleting = null">Batal</x-popup.button>
            <x-popup.button variant="danger" x-bind:disabled="busy" @click="remove()">Ya, Hapus</x-popup.button>
        </x-popup.footer>
    </x-popup>
</div>
