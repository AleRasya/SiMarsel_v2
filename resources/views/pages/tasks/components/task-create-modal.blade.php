{{-- Create Task (TASK-02): hanya untuk Admin dan Manajer. --}}
@php
    $labelClass = 'mb-1.5 block text-sm font-semibold text-ink';
    $groupClass = 'flex flex-col gap-3 border-t border-line pt-4';
    $groupTitle = 'text-xs font-semibold text-muted';
    $fieldClass = 'h-10 w-full rounded-xl border border-line bg-white px-3.5 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:bg-soft disabled:text-muted';
    $dateClass = 'h-10 rounded-xl px-3.5';
    $errorClass = 'mt-1.5 text-xs text-red-600';
    $required = '<span class="text-red-500" aria-hidden="true">*</span>';
@endphp

<x-popup id="create-task" show="createOpen" close="createOpen = false" busy="saving" size="2xl"
    x-data="taskCreateForm">
    <x-slot:title>Buat Tugas</x-slot:title>

    <form class="mt-4 flex flex-col gap-4" novalidate @submit.prevent="submit()">
        <div>
            <label for="create-task-title-input" class="{{ $labelClass }}">Judul tugas {!! $required !!}</label>
            <input id="create-task-title-input" x-ref="createTitle" type="text" x-model="form.title" maxlength="150" placeholder="Contoh: Desain banner promo Oktober"
                class="{{ $fieldClass }}" :class="errors.title && 'border-red-500!'" @input="errors.title = null">
            <p x-show="errors.title" x-text="errors.title" class="{{ $errorClass }}"></p>
        </div>

        <div>
            <label for="create-task-description" class="{{ $labelClass }}">Deskripsi</label>
            <textarea id="create-task-description" x-model="form.description" rows="2" maxlength="5000" placeholder="Jelaskan kebutuhan dan hasil yang diharapkan"
                class="w-full rounded-xl border border-line bg-white px-3.5 py-2.5 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"></textarea>
        </div>

        {{-- Klasifikasi: kategori, platform, prioritas --}}
        <div role="group" aria-label="Klasifikasi" class="{{ $groupClass }}">
        <p class="{{ $groupTitle }}" aria-hidden="true">Klasifikasi</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <div>
                <label for="create-task-category" class="{{ $labelClass }}">Kategori pekerjaan {!! $required !!}</label>
                <select id="create-task-category" x-model="form.category_id" class="{{ $fieldClass }}" :class="errors.category_id && 'border-red-500!'" :disabled="optionsState !== 'ready'" @change="errors.category_id = null">
                    <option value="">Pilih kategori</option>
                    <template x-for="category in categories" :key="category.id">
                        <option :value="category.id" x-text="category.name"></option>
                    </template>
                </select>
                <p x-show="errors.category_id" x-text="errors.category_id" class="{{ $errorClass }}"></p>
            </div>

            <div>
                <label for="create-task-platform" class="{{ $labelClass }}">Platform (opsional)</label>
                <select id="create-task-platform" x-model="form.platform_id" class="{{ $fieldClass }}" :disabled="optionsState !== 'ready'">
                    <option value="">Tidak terkait platform</option>
                    <template x-for="platform in platforms" :key="platform.id">
                        <option :value="platform.id" x-text="platform.name"></option>
                    </template>
                </select>
            </div>

            <div>
                <label for="create-task-priority" class="{{ $labelClass }}">Prioritas {!! $required !!}</label>
                <select id="create-task-priority" x-model="form.priority" class="{{ $fieldClass }}">
                    <template x-for="priority in taskPriorities" :key="priority.key">
                        <option :value="priority.key" x-text="priority.label" :selected="form.priority === priority.key"></option>
                    </template>
                </select>
            </div>
        </div>

        {{-- Muncul hanya bila relevan, selalu satu baris penuh agar baris di atasnya tetap rata. --}}
        <p x-show="selectedCategory?.description" class="-mt-1 text-xs text-muted" x-text="selectedCategory?.description"></p>
        <p x-show="optionsState === 'ready' && !categories.length" class="-mt-1 text-xs text-muted">Belum ada kategori pekerjaan.</p>

        <div x-show="needsOtherDescription">
            <label for="create-task-category-other" class="{{ $labelClass }}">Keterangan jenis pekerjaan {!! $required !!}</label>
            <input id="create-task-category-other" type="text" x-model="form.category_other_description" maxlength="1000" class="{{ $fieldClass }}" :class="errors.category_other_description && 'border-red-500!'" @input="errors.category_other_description = null">
            <p x-show="errors.category_other_description" x-text="errors.category_other_description" class="{{ $errorClass }}"></p>
        </div>

        </div>

        {{-- Penugasan: target divisi dan PIC --}}
        <div role="group" aria-label="Penugasan" class="{{ $groupClass }}">
        <p class="{{ $groupTitle }}" aria-hidden="true">Penugasan</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="create-task-division" class="{{ $labelClass }}">Target divisi {!! $required !!}</label>
                <select id="create-task-division" x-model="form.division_id" class="{{ $fieldClass }}" :class="errors.division_id && 'border-red-500!'" :disabled="optionsState !== 'ready' || creatableDivisions.length === 1" @change="errors.division_id = null">
                    <option value="">Pilih divisi</option>
                    <template x-for="division in creatableDivisions" :key="division.id">
                        <option :value="division.id" x-text="division.name"></option>
                    </template>
                </select>
                <p x-show="errors.division_id" x-text="errors.division_id" class="{{ $errorClass }}"></p>
            </div>

            {{-- PIC: dropdown pilihan ganda. Nama terpilih ditampilkan berurutan dan dipotong titik tiga. --}}
            <div class="relative" x-data="{ picOpen: false }" @click.outside="picOpen = false"
                @keydown.escape="if (picOpen) { $event.stopPropagation(); picOpen = false; $refs.picButton.focus() }"
                @focusout="if (!$el.contains($event.relatedTarget)) picOpen = false">
                <span id="create-task-pic-label" class="{{ $labelClass }}">PIC</span>
                <button type="button" id="create-task-pic" x-ref="picButton"
                    class="flex h-10 w-full items-center gap-2 rounded-xl border bg-white px-3.5 text-left text-sm focus:outline-none focus-visible:outline-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:bg-soft disabled:text-muted"
                    :class="picOpen ? 'border-primary ring-2 ring-primary/20' : (errors.pic_ids ? 'border-red-500' : 'border-line')"
                    :disabled="assigneeState !== 'ready'"
                    aria-haspopup="listbox" :aria-expanded="picOpen.toString()" aria-labelledby="create-task-pic-label create-task-pic"
                    @click="picOpen = !picOpen">
                    <x-icon name="users" class="size-4 shrink-0 text-label" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate" :class="form.pic_ids.length ? 'text-ink' : 'text-label'"
                        x-text="form.pic_ids.length ? assignees.filter((person) => form.pic_ids.includes(person.id)).map((person) => person.fullname).join(', ') : (assigneeState === 'ready' || assigneeState === 'empty' ? 'Pilih PIC' : (assigneeState === 'error' ? 'Belum bisa ditampilkan' : 'Mengambil pilihan…'))"></span>
                    <x-icon name="chevron-down" class="size-4 shrink-0 text-label transition-transform duration-150" ::class="picOpen && 'rotate-180'" />
                </button>

                <div x-show="picOpen" x-cloak
                    x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                    x-transition:enter-start="opacity-0 scale-[0.98] -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 origin-top"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="absolute left-0 z-40 mt-1.5 max-h-60 w-full overflow-y-auto rounded-xl border border-line bg-white p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
                    role="group" aria-label="Pilih PIC (boleh lebih dari satu)">
                    <template x-for="person in assignees" :key="person.id">
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors hover:bg-soft has-checked:bg-soft has-disabled:cursor-not-allowed has-disabled:opacity-50">
                            <input type="checkbox" class="size-4 shrink-0 accent-primary" :checked="form.pic_ids.includes(person.id)" :disabled="picDisabled(person.id)" @change="togglePic(person.id)">
                            <span class="min-w-0 flex-1 truncate text-ink" x-text="person.fullname"></span>
                            <span class="shrink-0 text-xs text-muted" x-text="person.division?.name ?? 'Tanpa divisi'"></span>
                        </label>
                    </template>
                </div>
                <p x-show="errors.pic_ids" x-text="errors.pic_ids" class="{{ $errorClass }}"></p>
                <p x-show="assigneeState === 'empty'" x-cloak class="mt-1.5 text-xs text-muted">Belum ada akun yang bisa menjadi PIC.</p>
            </div>
        </div>

        {{-- Hanya muncul bila akun tidak punya divisi, karena form tidak bisa disimpan. --}}
        <p x-show="optionsState === 'ready' && !creatableDivisions.length" class="-mt-1 text-xs text-amber-800">Akun Anda belum memiliki divisi. Hubungi Admin untuk menetapkan divisi.</p>

        </div>

        {{-- Jadwal --}}
        <div role="group" aria-label="Jadwal" class="{{ $groupClass }}">
        <p class="{{ $groupTitle }}" aria-hidden="true">Jadwal</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="create-task-start" class="{{ $labelClass }}">Tanggal mulai</label>
                <x-date-field id="create-task-start" model="form.start_date" button-class="{{ $dateClass }}" icon-end />
            </div>

            <div>
                <label for="create-task-deadline" class="{{ $labelClass }}">Deadline</label>
                <x-date-field id="create-task-deadline" model="form.deadline" invalid="errors.deadline" change="errors.deadline = null" button-class="{{ $dateClass }}" icon-end />
                <p x-show="errors.deadline" x-text="errors.deadline" class="{{ $errorClass }}"></p>
            </div>
        </div>

        </div>

        <div x-show="optionsState === 'loading'" class="rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status">Mengambil pilihan divisi, kategori, dan PIC…</div>
        <div x-show="optionsState === 'error'" class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" role="alert">
            <span x-text="optionsError"></span>
            <button type="button" class="shrink-0 font-semibold underline" @click="loadOptions()">Coba Lagi</button>
        </div>

        <p x-show="formError" x-text="formError" class="rounded-lg border px-3 py-2 text-xs" role="alert"
            :class="formPending ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-red-200 bg-red-50 text-red-700'"></p>

        <x-popup.footer class="mt-1 items-center">
            <button type="button" class="inline-flex h-10 items-center justify-center rounded-xl px-4 text-sm font-semibold text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-60" :disabled="saving" @click="createOpen = false">Batal</button>
            <x-popup.button variant="primary" type="submit" class="rounded-xl px-6" x-bind:disabled="saving || optionsState !== 'ready'">
                <span x-text="saving ? 'Menyimpan…' : 'Simpan tugas'">Simpan tugas</span>
            </x-popup.button>
        </x-popup.footer>
    </form>
</x-popup>
