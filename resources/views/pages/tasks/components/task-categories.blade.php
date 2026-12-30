{{-- Tab Kategori (Admin, Manajer, Supervisor). Tabel: Kategori, Dipakai, Diperbarui, Status, Aksi (kontrol interaktif berdampingan di kanan). Di HP tiap baris menumpuk. --}}
@php
    $cols = 'grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[minmax(0,1.8fr)_minmax(0,0.8fr)_minmax(0,1fr)_minmax(0,1.1fr)_minmax(0,1.1fr)]';
    $linkAction = 'inline-flex min-h-9 items-center rounded-md px-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-primary';
@endphp
<div x-data="taskCategories" x-show="section === 'categories'" x-cloak data-task-categories>
    <section class="overflow-hidden rounded-panel border border-line bg-canvas shadow-sm mt-4" aria-labelledby="category-master-title">
        <div class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
            <div class="min-w-0">
                <h2 id="category-master-title" class="text-sm font-semibold text-ink">Kategori Pekerjaan</h2>
                <p class="mt-1 text-sm text-muted">Berlaku untuk seluruh divisi. Kategori nonaktif tetap tampil pada tugas lama.</p>
            </div>
            <button type="button" class="{{ $primaryButton }}" x-ref="addCategory" @click="openForm()"><x-icon name="plus" class="size-4" /> Tambah Kategori</button>
        </div>

        <p x-show="state === 'loading'" class="px-4 pb-5 text-sm text-muted sm:px-5" role="status">Mengambil kategori…</p>
        <x-failure-notice id="categories" error="state === 'error' ? message : ''" retry="load()" show="state === 'error'" class="mx-4 mb-5 sm:mx-5" />
        <p x-show="state === 'ready' && !categories.length" class="px-4 pb-5 text-sm text-muted sm:px-5">Belum ada kategori pekerjaan.</p>

        <div x-show="state === 'ready' && categories.length" role="table" aria-label="Daftar kategori pekerjaan">
            <div role="row" class="hidden border-y border-line bg-sidebar-accent px-5 py-2.5 text-xs font-semibold text-sidebar-accent-text sm:grid {{ $cols }} gap-x-4">
                <span role="columnheader">Kategori</span>
                <span role="columnheader">Dipakai</span>
                <span role="columnheader">Diperbarui</span>
                <span role="columnheader">Status</span>
                <span role="columnheader" class="text-right">Aksi</span>
            </div>

            <template x-for="category in categories" :key="category.id">
                <div role="row" class="grid items-center gap-x-4 gap-y-2 border-t border-line px-4 py-3.5 first:border-t-0 sm:px-5 sm:first:border-t {{ $cols }}" :data-category="category.id">
                    <div role="cell" class="order-1 min-w-0 sm:order-none">
                        <p class="text-sm font-semibold break-words" :class="category.is_active ? 'text-ink' : 'text-muted'" x-text="category.name"></p>
                    </div>

                    <div class="order-3 col-span-2 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm sm:order-none sm:contents">
                        <div role="cell" :class="category.is_used ? 'text-ink' : 'text-label'">
                            <span class="text-xs text-label sm:hidden">Dipakai: </span><span x-text="category.is_used ? 'Ya' : 'Belum'"></span>
                        </div>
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

                    <div role="cell" class="order-2 flex items-center justify-end gap-1 sm:order-none" :title="lockReason(category)">
                        <button type="button" class="{{ $linkAction }} text-primary hover:bg-soft disabled:cursor-not-allowed disabled:text-label disabled:opacity-60 disabled:hover:bg-transparent" :disabled="!category.can_edit" @click="openForm(category)" :aria-label="`Edit kategori ${category.name}`">Edit</button>
                        <button type="button" class="{{ $linkAction }} text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:text-label disabled:opacity-60 disabled:hover:bg-transparent" :disabled="!category.can_delete" @click="deleting = category" :aria-label="`Hapus kategori ${category.name}`">Hapus</button>
                    </div>
                </div>
            </template>

            <p class="border-t border-line bg-surface px-4 py-3.5 text-xs text-muted sm:px-5">Kategori yang sudah dipakai tugas tidak bisa dihapus, hanya dinonaktifkan. Kategori nonaktif tidak bisa dipilih untuk tugas baru.</p>
        </div>
    </section>

    <div x-show="editing" x-dialog="editing" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="category-form-title" @keydown.escape.window="!busy && (editing = null)">
        <div class="absolute inset-0 bg-slate-900/50" @click="!busy && (editing = null)"></div>
        <form class="relative flex w-full max-w-md flex-col gap-4 rounded-panel border border-line bg-surface p-5 shadow-lg" novalidate @submit.prevent="save()">
            <h2 id="category-form-title" class="text-base font-semibold text-ink" x-text="editing?.id ? 'Edit Kategori' : 'Tambah Kategori'"></h2>
            <p x-show="editing?.code === 'lainnya'" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori bawaan Lainnya meminta keterangan jenis pekerjaan pada setiap tugas. Perubahan di sini memengaruhi tugas yang memakainya.</p>
            <div>
                <label for="category-name" class="mb-1.5 block text-xs font-semibold text-label">Nama Kategori <span class="text-red-500">*</span></label>
                <input id="category-name" type="text" data-dialog-initial x-model="form.name" maxlength="100" class="h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink" :class="errors.name && 'border-red-500!'">
                <p x-show="errors.name" x-text="errors.name" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <div>
                <label for="category-description" class="mb-1.5 block text-xs font-semibold text-label">Deskripsi <span class="text-red-500">*</span></label>
                <textarea id="category-description" x-model="form.description" rows="3" maxlength="1000" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink" :class="errors.description && 'border-red-500!'"></textarea>
                <p x-show="errors.description" x-text="errors.description" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="{{ $button }}" :disabled="busy" @click="editing = null">Batal</button>
                <button type="submit" class="{{ $primaryButton }}" :disabled="busy" x-text="busy ? 'Menyimpan…' : 'Simpan'"></button>
            </div>
        </form>
    </div>

    <div x-show="deleting" x-dialog="deleting" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-label="Konfirmasi hapus kategori" @keydown.escape.window="!busy && (deleting = null)">
        <div class="absolute inset-0 bg-slate-900/50" @click="!busy && (deleting = null)"></div>
        <div class="relative w-full max-w-md rounded-panel border border-line bg-surface p-5 shadow-lg">
            <p class="text-sm font-semibold text-ink">Hapus kategori <span x-text="deleting?.name"></span>?</p>
            <p x-show="deleting?.is_used" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori ini sudah digunakan tugas. Tugas dan historinya tetap menampilkan kategori ini.</p>
            <p x-show="deleting?.code === 'lainnya'" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Ini kategori bawaan Lainnya. Setelah dihapus, tugas baru tidak lagi dapat memakai keterangan bebas.</p>
            <p class="mt-2 text-xs text-muted">Kategori yang dihapus tidak dapat dipilih lagi.</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="{{ $button }}" :disabled="busy" @click="deleting = null">Batal</button>
                <button type="button" class="{{ $button }} border-red-200! text-red-700!" :disabled="busy" @click="remove()">Hapus</button>
            </div>
        </div>
    </div>
</div>
