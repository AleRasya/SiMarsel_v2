{{-- Panel detail tugas (TASK-03 s.d. TASK-08, diskusi TASK-16). Data diambil berdasarkan ID tugas. --}}
@php
    $labelClass = 'mb-1.5 block text-xs font-semibold text-label';
    $inputClass = 'h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:bg-soft';
    $textareaClass = 'w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none';
    $errorClass = 'mt-1.5 text-xs text-red-600';
    $sectionTitle = 'text-lg font-semibold text-ink';
    $panel = 'task-panel rounded-2xl border border-line p-5 shadow-xs';
    $dt = 'text-xs font-semibold text-label';
    $dd = 'mt-0.5 text-sm text-ink';
    $empty = 'text-muted';
    $action = 'inline-flex h-10 items-center justify-center gap-2 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60';
    $actionBlue = 'inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60';
    $actionPrimary = 'border-primary! bg-primary! text-white! hover:bg-primary-hover!';
@endphp

<x-popup.drawer id="task-detail" show="detailId !== null" close="closeTask()" size="2xl" x-data="taskDetail" header-class="bg-white">
    <x-slot:title>Detail Tugas <span x-show="task" class="font-normal text-muted" x-text="`#${task?.id}`"></span></x-slot:title>

    {{-- Kondisi selain data siap --}}
    <div x-show="state === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Mengambil detail">
        <div class="h-6 w-2/3 rounded bg-soft"></div>
        <div class="h-4 w-1/3 rounded bg-soft"></div>
        <div class="mt-4 h-40 rounded-lg bg-soft"></div>
    </div>

    <div x-show="state === 'unavailable'" x-cloak>
        @include('pages.tasks.components.pending', ['text' => 'Detail tugas akan tampil setelah fitur ini aktif.'])
    </div>

    <div x-show="['not_found', 'forbidden', 'error'].includes(state)" x-cloak class="flex flex-col items-center gap-2 rounded-lg border border-line bg-soft px-4 py-12 text-center" role="alert">
        <x-icon name="alert" class="size-6 text-label" />
        <p class="text-sm font-semibold text-ink" x-text="{ not_found: 'Tugas tidak ditemukan', forbidden: 'Akses ditolak', error: 'Detail belum bisa ditampilkan' }[state]"></p>
        <p class="text-sm text-muted" x-text="message"></p>
        <button x-show="state === 'error'" type="button" class="{{ $button }} mt-2" @click="reload()">Coba Lagi</button>
    </div>

    <template x-if="state === 'ready' && task">
        <div class="-mx-5 -my-6 flex min-h-[calc(100%+3rem)] flex-col sm:-mx-6" x-data="{ tab: 'detail' }">
            <div class="flex flex-col gap-6 bg-white px-5 pt-5 sm:px-6">
            {{-- Informasi utama dan aksi: judul, status, prioritas, deadline, PIC, tombol workflow --}}
            <header class="flex flex-col gap-4">
                <h3 class="text-2xl leading-snug font-semibold break-words text-ink" x-text="task.title"></h3>

                {{-- Status, prioritas, deadline, dan PIC sebagai kolom berlabel yang rata kiri, sama untuk judul satu maupun dua baris. --}}
                <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-4" data-testid="detail-key-facts">
                    <div class="min-w-0"><dt class="text-xs text-muted">Status</dt><dd class="mt-0.5 font-semibold" :class="isOverdue(task) ? 'text-red-700' : 'text-ink'">
                        <span class="inline-flex items-center gap-2"><span class="size-2 shrink-0 rounded-full" :class="statusOf(task.status).dot" aria-hidden="true"></span><span :class="statusOf(task.status).text" x-text="statusOf(task.status).label"></span></span><span x-show="isOverdue(task)"> · Terlambat</span><span x-show="task.archived_at" data-archived-badge> · Diarsipkan</span>
                    </dd></div>
                    <div class="min-w-0"><dt class="text-xs text-muted">Prioritas</dt><dd class="mt-0.5 font-semibold" :class="priorityOf(task.priority).text" x-text="priorityOf(task.priority).label"></dd></div>
                    <div class="min-w-0"><dt class="text-xs text-muted">Deadline</dt><dd class="mt-0.5" :class="!task.deadline ? 'text-muted' : (isOverdue(task) ? 'font-semibold text-red-700' : 'font-semibold text-ink')" x-text="task.deadline ? formatDate(task.deadline) : '-'"></dd></div>
                    <div class="min-w-0"><dt class="text-xs text-muted">PIC</dt><dd class="mt-0.5 truncate" :class="task.pics?.length ? 'font-semibold text-ink' : 'text-muted'" x-text="picNames(task) || '-'" :title="picNames(task)"></dd></div>
                </dl>

                <div class="flex flex-wrap gap-2">
                    <template x-for="transition in transitions" :key="transition.to">
                        <button type="button"
                            class="{{ $action }}"
                            :class="transition.review === 'approve' || transition.to === 'done' || (transition.review !== 'revision' && transitions[0] === transition) ? 'border-primary! bg-primary! text-white! hover:bg-primary-hover!' : ''"
                            :disabled="acting !== null"
                            @click="runTransition(transition)">
                            <span x-text="acting === transition.to ? 'Menyimpan…' : transition.label"></span>
                        </button>
                    </template>
                    <button x-show="canEditThis" type="button" class="{{ $action }}" :disabled="editing" @click="startEdit()">Edit Tugas</button>
                    <button x-show="task.can_reopen === true && !reopening" type="button" class="{{ $action }}" :disabled="postActing !== null" @click="startReopen()" data-action="reopen">Buka Kembali</button>
                    <button x-show="task.can_archive === true" type="button" class="{{ $action }}" :disabled="postActing !== null" @click="archiveThis()" data-action="archive" x-text="postActing === 'archive' ? 'Mengarsipkan…' : 'Arsipkan'"></button>
                    <button x-show="task.can_unarchive === true" type="button" class="{{ $action }}" :disabled="postActing !== null" @click="unarchiveThis()" data-action="unarchive" x-text="postActing === 'unarchive' ? 'Memproses…' : 'Keluarkan dari Arsip'"></button>
                    <button x-show="task.can_delete === true" type="button" class="{{ $action }} hover:border-red-300! hover:bg-red-50! hover:text-red-700!" :disabled="confirmingDelete" @click="confirmingDelete = true; deleteReason = ''; deleteError = ''">Hapus Tugas</button>
                    <p x-show="noTransitionHint && !transitions.length && task.status !== 'done' && !isReadOnlyThis" class="self-center text-xs text-muted" x-text="noTransitionHint"></p>
                </div>

                <p x-show="isReadOnlyThis" class="rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status" data-read-only-notice>
                    <span class="font-semibold text-ink">Hanya lihat.</span> Anda bisa melihat tugas ini, tetapi tidak memiliki kewenangan untuk mengubahnya.
                </p>

                {{-- Tugas Done (aktif maupun arsip) hanya bisa diubah lewat Buka Kembali, Arsip, atau Hapus. --}}
                <p x-show="task.status === 'done' && !reopening" class="rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status" data-done-notice>
                    <span class="font-semibold text-ink">Tugas selesai.</span> Data tugas hanya-baca.
                    <span x-show="task.can_reopen === true" class="mt-1 block" data-reopen-hint><span class="font-semibold text-ink">Buka Kembali</span> memindahkan tugas ke On Process; tugas tetap harus melewati Ready Review dan On Review sebelum Done lagi.</span>
                    <span x-show="task.can_unarchive === true" class="mt-1 block" data-unarchive-hint><span class="font-semibold text-ink">Keluarkan dari Arsip</span> mengembalikan tugas ke daftar Aktif dengan status tetap Done.</span>
                </p>

                {{-- Buka Kembali (Done → On Process): alasan wajib untuk semua role; data tugas tetap, histori mencatat alasannya. --}}
                <x-popup id="reopen-task" show="reopening" close="reopening = false" busy="postActing !== null" size="md" z="z-60" data-reopen-form
                    @keydown.escape.stop="reopening = false">
                    <x-slot:title>Buka kembali tugas ini?</x-slot:title>
                    <x-slot:description>Status kembali ke On Process dan keluar dari Arsip; tugas harus melewati Ready Review dan On Review lagi sebelum Done. PIC, evidence, komentar, dan histori tetap tersimpan.</x-slot:description>

                    <div class="mt-4">
                        <label for="reopen-reason" class="{{ $labelClass }}">Alasan <span class="text-red-500">*</span></label>
                        <textarea id="reopen-reason" x-ref="reopenReason" x-model="reopenReason" rows="3" :maxlength="reasonMax" class="{{ $textareaClass }}" @input="reopenError = ''" placeholder="Contoh: hasil desain perlu direvisi sesuai arahan terbaru."></textarea>
                        <p x-show="reopenError" x-text="reopenError" class="{{ $errorClass }}"></p>
                    </div>

                    <x-popup.footer>
                        <x-popup.button data-dialog-initial x-bind:disabled="postActing !== null" @click="reopening = false">Batal</x-popup.button>
                        <x-popup.button variant="primary" x-bind:disabled="postActing !== null" @click="submitReopen()" x-text="postActing === 'reopen' ? 'Memproses…' : 'Buka Kembali'">Buka Kembali</x-popup.button>
                    </x-popup.footer>
                </x-popup>

                <x-popup id="delete-task" show="confirmingDelete" close="confirmingDelete = false" busy="deleting" variant="danger" alert size="sm" z="z-60"
                    @keydown.escape.stop="confirmingDelete = false">
                    <x-slot:title>Hapus tugas ini?</x-slot:title>
                    <x-slot:description>Tugas hilang dari Tasklist, sedangkan histori tetap tersimpan.</x-slot:description>

                    <p class="mt-4 rounded-lg border border-line bg-soft px-4 py-3 text-sm font-semibold text-ink wrap-anywhere" x-text="task?.title"></p>

                    <div x-show="isDoneTask" class="mt-3">
                        <label for="delete-reason" class="{{ $labelClass }}">Alasan hapus <span class="text-red-500">*</span></label>
                        <textarea id="delete-reason" x-model="deleteReason" rows="3" :maxlength="reasonMax" class="{{ $textareaClass }}" @input="deleteError = ''" placeholder="Contoh: tugas dibuat ganda."></textarea>
                        <p x-show="deleteError" x-text="deleteError" class="{{ $errorClass }}"></p>
                    </div>

                    <x-popup.footer>
                        <x-popup.button data-dialog-initial x-bind:disabled="deleting" @click="confirmingDelete = false">Batal</x-popup.button>
                        <x-popup.button variant="danger" x-bind:disabled="deleting" @click="removeTask()" x-text="deleting ? 'Menghapus…' : 'Ya, Hapus'">Ya, Hapus</x-popup.button>
                    </x-popup.footer>
                </x-popup>
            </header>

            {{-- Keputusan review (TASK-07) --}}
            <section x-show="reviewMode" x-cloak class="rounded-lg border border-line bg-soft p-4">
                <h3 class="{{ $sectionTitle }}" x-text="reviewMode === 'revision' ? 'Minta Revisi' : 'Setujui Tugas'"></h3>
                <p class="mt-1 text-xs text-muted" x-text="reviewMode === 'revision' ? 'Tugas kembali ke On Process. Jelaskan apa yang perlu diperbaiki PIC.' : 'Tugas akan ditandai Done dan waktu penyelesaian dicatat.'"></p>
                <label for="review-note" class="{{ $labelClass }} mt-3">Catatan <span x-show="reviewMode === 'revision'" class="text-red-500">*</span><span x-show="reviewMode !== 'revision'">(opsional)</span></label>
                <textarea id="review-note" x-ref="reviewNote" x-model="reviewNote" rows="3" class="{{ $textareaClass }}" @input="reviewError = ''" maxlength="2000"
                    :placeholder="reviewMode === 'revision' ? 'Contoh: lampirkan versi final desain dan perbaiki ukuran banner.' : 'Catatan untuk PIC'"></textarea>
                <p x-show="reviewError" x-text="reviewError" class="{{ $errorClass }}"></p>
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" class="{{ $action }}" :disabled="acting !== null" @click="reviewMode = null">Batal</button>
                    <button type="button" class="{{ $actionBlue }}" :disabled="acting !== null" @click="submitReview()"
                        x-text="acting ? 'Menyimpan…' : (reviewMode === 'revision' ? 'Kirim Revisi' : 'Setujui')"></button>
                </div>
            </section>

            {{-- Catatan review terakhir untuk PIC --}}
            <section x-show="task.last_review" class="rounded-lg border border-line bg-soft p-4">
                <h3 class="{{ $sectionTitle }}" x-text="task.last_review?.decision === 'revision' ? 'Catatan Revisi Terakhir' : 'Hasil Review Terakhir'"></h3>
                <p class="mt-1 text-sm text-ink" x-text="task.last_review?.note || 'Tanpa catatan.'"></p>
                <p class="mt-1 text-xs text-muted"><span x-text="task.last_review?.reviewer?.fullname ?? '-'"></span> · <span x-text="formatDateTime(task.last_review?.created_at)"></span></p>
            </section>

            {{-- Informasi tugas / form edit (TASK-03) --}}
            <div class="flex gap-6 border-b border-line" role="tablist" aria-label="Bagian detail tugas">
                <template x-for="item in [['detail', 'Detail'], ['diskusi', 'Diskusi'], ['histori', 'Histori']]" :key="item[0]">
                    <button type="button" role="tab" class="-mb-px border-b-2 pb-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-primary"
                        :class="tab === item[0] ? 'border-ink text-ink' : 'border-transparent text-muted hover:text-ink'" :aria-selected="tab === item[0]" @click="tab = item[0]">
                        <span x-text="item[1]"></span><span x-show="item[0] === 'diskusi' && commentState === 'ready' && comments.length" class="font-normal text-muted" x-text="` (${comments.length})`"></span><span x-show="item[0] === 'histori' && activityState === 'ready' && activities.length" class="font-normal text-muted" x-text="` (${activities.length})`"></span>
                    </button>
                </template>
            </div>
            </div>

            <div data-task-body class="flex flex-1 flex-col gap-5 bg-surface px-5 py-6 sm:px-6">
            <div x-show="tab === 'detail'" class="flex flex-col gap-5">
            <section class="{{ $panel }}">
                <h3 class="{{ $sectionTitle }}">Informasi tugas</h3>

                <div x-show="!editing" class="mt-4" data-task-info>
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div class="task-tile rounded-xl border border-line bg-surface p-3 sm:col-span-2">
                        <dt class="text-xs text-muted">Deskripsi</dt>
                        <dd class="mt-0.5 text-base font-medium text-ink whitespace-pre-line" :class="!task.description && @js($empty)" x-text="task.description || '-'"></dd>
                    </div>
                    <div class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Kategori Pekerjaan</dt><dd class="mt-0.5 text-base font-medium text-ink" :class="!task.category && @js($empty)" x-text="task.category?.name ?? '-'"></dd></div>
                    <div x-show="task.category_other_description" class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Keterangan Jenis Pekerjaan</dt><dd class="mt-0.5 text-base font-medium text-ink break-words" x-text="task.category_other_description"></dd></div>
                    <div class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Divisi</dt><dd class="mt-0.5 text-base font-medium text-ink" x-text="task.division?.name ?? '-'"></dd></div>
                    <div class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Platform</dt><dd class="mt-0.5 text-base font-medium text-ink" :class="!task.platform && @js($empty)" x-text="task.platform?.name ?? '-'"></dd></div>
                    <div class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Tanggal Mulai</dt><dd class="mt-0.5 text-base font-medium text-ink" :class="!task.start_date && @js($empty)" x-text="task.start_date ? formatDate(task.start_date) : '-'"></dd></div>
                    <div x-show="task.completed_at" class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Selesai</dt><dd class="mt-0.5 text-base font-medium text-ink" x-text="formatDateTime(task.completed_at)"></dd></div>
                    <div x-show="task.archived_at" class="task-tile rounded-xl border border-line bg-surface p-3"><dt class="text-xs text-muted">Diarsipkan</dt><dd class="mt-0.5 text-base font-medium text-ink" x-text="formatDateTime(task.archived_at)"></dd></div>
                </dl>
                <p class="mt-4 border-t border-line pt-3 text-xs text-muted">Dibuat oleh <span class="font-semibold text-ink" x-text="task.creator?.fullname ?? '-'"></span> <span x-show="task.created_at" x-text="`· ${formatDateTime(task.created_at)}`"></span></p>
            </div>

                <form x-show="editing" x-cloak class="mt-3 grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="saveEdit()">
                    <div x-show="editOptionsState === 'loading'" class="h-9 animate-pulse rounded-lg bg-soft sm:col-span-2" aria-label="Mengambil pilihan edit"></div>
                    <div x-show="editOptionsState === 'error'" class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2" role="alert">
                        <span x-text="editOptionsError"></span>
                        <button type="button" class="shrink-0 font-semibold underline" @click="startEdit()">Coba lagi</button>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="edit-title" class="{{ $labelClass }}">Judul Tugas <span class="text-red-500">*</span></label>
                        <input id="edit-title" type="text" x-model="editForm.title" maxlength="150" class="{{ $inputClass }}" :disabled="!isFieldEditable('title')" :class="editErrors.title && 'border-red-500!'" @input="editErrors.title = null">
                        <p x-show="editErrors.title" x-text="editErrors.title" class="{{ $errorClass }}"></p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="edit-description" class="{{ $labelClass }}">Deskripsi</label>
                        <textarea id="edit-description" x-model="editForm.description" rows="4" class="{{ $textareaClass }}" :disabled="!isFieldEditable('description')"></textarea>
                    </div>
                    <div>
                        <label for="edit-category" class="{{ $labelClass }}">Kategori Pekerjaan</label>
                        <select id="edit-category" x-model="editForm.category_id" class="{{ $inputClass }}" :disabled="editOptionsState !== 'ready' || !isFieldEditable('category_id')">
                            <option value="">Pilih kategori</option>
                            <template x-for="category in editCategories" :key="category.id">
                                <option :value="category.id" x-text="category.name" :selected="String(editForm.category_id) === String(category.id)"></option>
                            </template>
                        </select>
                        <p class="mt-1.5 text-xs text-muted">Pilih kategori berdasarkan hasil utama pekerjaan yang ditugaskan.</p>
                        <p x-show="editCategory?.description" class="mt-1 text-xs text-muted" x-text="editCategory?.description"></p>
                        <p x-show="editErrors.category_id" x-text="editErrors.category_id" class="{{ $errorClass }}"></p>
                    </div>
                    <div x-show="editCategory?.code === 'lainnya'">
                        <label for="edit-category-other" class="{{ $labelClass }}">Keterangan Jenis Pekerjaan <span class="text-red-500">*</span></label>
                        <input id="edit-category-other" type="text" x-model="editForm.category_other_description" maxlength="1000" class="{{ $inputClass }}" :disabled="!isFieldEditable('category_other_description')" :class="editErrors.category_other_description && 'border-red-500!'" @input="editErrors.category_other_description = null">
                        <p x-show="editErrors.category_other_description" x-text="editErrors.category_other_description" class="{{ $errorClass }}"></p>
                    </div>
                    <div>
                        <label for="edit-platform" class="{{ $labelClass }}">Platform</label>
                        <select id="edit-platform" x-model="editForm.platform_id" class="{{ $inputClass }}" :disabled="editOptionsState !== 'ready' || !isFieldEditable('platform_id')">
                            <option value="">Tidak terkait platform</option>
                            <template x-for="platform in editPlatforms" :key="platform.id">
                                <option :value="platform.id" x-text="platform.name" :selected="String(editForm.platform_id) === String(platform.id)"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label for="edit-priority" class="{{ $labelClass }}">Prioritas</label>
                        <select id="edit-priority" x-model="editForm.priority" class="{{ $inputClass }}" :disabled="!isFieldEditable('priority')">
                            <template x-for="priority in priorities" :key="priority.key">
                                <option :value="priority.key" x-text="priority.label" :selected="editForm.priority === priority.key"></option>
                            </template>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="edit-start" class="{{ $labelClass }}">Tanggal Mulai</label>
                            <x-date-field id="edit-start" model="editForm.start_date" disabled="!isFieldEditable('start_date')" />
                        </div>
                        <div>
                            <label for="edit-deadline" class="{{ $labelClass }}">Deadline</label>
                            <x-date-field id="edit-deadline" model="editForm.deadline" disabled="!isFieldEditable('deadline')" invalid="editErrors.deadline" change="editErrors.deadline = null" />
                        </div>
                        <p x-show="editErrors.deadline" x-text="editErrors.deadline" class="{{ $errorClass }} col-span-2 mt-0"></p>
                    </div>
                    <p class="text-xs text-muted sm:col-span-2">Divisi dan PIC diubah melalui bagian Penanggung Jawab; status melalui tombol workflow.</p>
                    <div class="flex justify-end gap-2 border-t border-line pt-4 sm:col-span-2">
                        <button type="button" class="{{ $action }}" :disabled="saving" @click="editing = false">Batal</button>
                        <button type="submit" class="{{ $actionBlue }}" :disabled="saving || editOptionsState !== 'ready'" x-text="saving ? 'Menyimpan…' : 'Simpan Perubahan'"></button>
                    </div>
                </form>
            </section>

            {{-- Penanggung jawab (TASK-04) --}}
            <section class="{{ $panel }}">
                <h3 class="{{ $sectionTitle }}">Penanggung jawab</h3>
                <div class="mt-3 flex flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <ul class="flex min-w-0 flex-col gap-2" aria-label="PIC aktif">
                            <template x-for="pic in (task.is_summary ? [] : (task.pics ?? []))" :key="pic.id">
                                <li class="flex min-w-0 items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-line bg-surface text-sm font-semibold text-primary" aria-hidden="true" x-text="pic.fullname.split(' ').filter(Boolean).slice(0, 2).map((word) => word[0]).join('').toUpperCase()"></span>
                                    <span class="truncate text-base font-medium text-ink" x-text="pic.fullname"></span>
                                </li>
                            </template>
                            <li x-show="task.is_summary" class="text-sm text-muted">-</li>
                            <li x-show="!task.is_summary && !task.pics?.length" class="text-sm text-muted">-</li>
                        </ul>
                        <button x-show="canAssignThis && assigneeState === 'idle'" type="button" class="{{ $action }}" @click="openAssign()" x-text="task.pics?.length ? 'Atur PIC' : 'Tetapkan PIC'"></button>
                    </div>
                    <p x-show="!canAssignThis && task.status !== 'done'" class="text-xs text-muted" x-text="assignment.reason"></p>

                    <div x-show="assigneeState !== 'idle'" x-cloak class="flex flex-col gap-3 border-t border-line pt-3">
                        <div x-show="assigneeState === 'loading'" class="h-9 animate-pulse rounded-lg bg-soft"></div>
                        <p x-show="assigneeState === 'error'" class="text-xs text-red-600" role="alert" x-text="assignmentError"></p>
                        <template x-if="assigneeState === 'ready'">
                            <form class="flex flex-col gap-3" @submit.prevent="saveAssign()">
                                <div x-show="canChangeAssignmentDivision">
                                    <label for="assign-division" class="{{ $labelClass }}">Divisi tujuan</label>
                                    <select id="assign-division" x-model="assignForm.division_id" class="{{ $inputClass }}">
                                        <template x-for="division in assignmentDivisions" :key="division.id">
                                            <option :value="String(division.id)" x-text="division.name"></option>
                                        </template>
                                    </select>
                                </div>
                                <p x-show="!canChangeAssignmentDivision" class="text-xs text-muted">
                                    Divisi: <span class="font-semibold text-ink" x-text="task.division?.name"></span>
                                </p>
                                <div role="group" aria-labelledby="assign-pic-label">
                                    <span id="assign-pic-label" class="{{ $labelClass }}">PIC aktif <span class="font-normal">(bisa lebih dari satu)</span></span>
                                    <div class="max-h-44 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                                        <template x-for="person in assignmentPics" :key="person.id">
                                            <label class="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm hover:bg-soft">
                                                <input type="checkbox" class="accent-primary" :checked="assignForm.pic_ids.includes(person.id)" :disabled="assignPicDisabled(person.id)" @change="toggleAssignPic(person.id)">
                                                <span class="min-w-0 flex-1 truncate font-medium text-ink" x-text="person.fullname"></span>
                                                <span class="shrink-0 text-xs text-muted" x-text="person.division?.name ?? 'Tanpa divisi'"></span>
                                            </label>
                                        </template>
                                    </div>
                                    <p x-show="!assignmentPics.length" class="mt-1.5 text-xs text-muted">Belum ada akun yang bisa menjadi PIC.</p>
                                    <p x-show="!assignForm.pic_ids.length && task.status !== 'backlog'" class="mt-1.5 text-xs text-red-600">Tugas pada status ini wajib memiliki PIC.</p>
                                </div>
                                <p class="text-xs text-muted">Mengatur PIC tidak mengubah status tugas. PIC yang ditambah dan dilepas tercatat di histori.</p>
                                <div class="flex justify-end gap-2">
                                    <button type="button" class="{{ $action }}" :disabled="assigning" @click="assigneeState = 'idle'">Batal</button>
                                    <button type="submit" class="{{ $actionBlue }}" :disabled="!canSaveAssignment" x-text="assigning ? 'Menyimpan…' : 'Simpan PIC'"></button>
                                </div>
                            </form>
                        </template>
                        <div x-show="assigneeState === 'error'" class="flex justify-end gap-3">
                            <button type="button" class="text-xs font-semibold text-muted hover:text-ink" @click="assigneeState = 'idle'">Tutup</button>
                            <button type="button" class="text-xs font-semibold text-primary hover:underline" @click="openAssign()">Coba lagi</button>
                        </div>
                        <button x-show="assigneeState === 'loading'" type="button" class="self-end text-xs font-semibold text-muted hover:text-ink" @click="assigneeState = 'idle'">Tutup</button>
                    </div>
                </div>
            </section>

            @include('pages.tasks.components.task-requests')

            @include('pages.tasks.components.task-evidence')
            </div>

            {{-- Diskusi (TASK-16): komentar dan balasan dua arah; tidak mengubah status, review, atau PIC. Isi selalu teks (x-text). --}}
            <section data-task-comments aria-labelledby="task-comments-title" x-show="tab === 'diskusi'" x-cloak class="{{ $panel }}">
                <div class="flex items-center justify-between gap-2">
                    <h3 id="task-comments-title" class="{{ $sectionTitle }}">Diskusi</h3>
                    <span x-show="commentState === 'ready' && comments.length" class="text-xs text-muted" x-text="`${comments.length} komentar`"></span>
                </div>
                <p class="mt-0.5 text-xs text-muted">Untuk koordinasi dan masukan. Mengirim komentar tidak mengubah status, PIC, atau keputusan review.</p>

                <div class="mt-3" :aria-busy="commentState === 'loading'">
                    <div x-show="commentState === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Mengambil diskusi">
                        <div class="h-14 rounded-lg bg-soft"></div>
                        <div class="h-14 rounded-lg bg-soft"></div>
                    </div>
                    <div x-show="commentState === 'error'" x-cloak class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-700" role="alert">
                        <span x-text="commentError"></span>
                        <button type="button" class="shrink-0 font-semibold underline" @click="loadComments()">Coba lagi</button>
                    </div>

                    <ol x-show="commentState === 'ready' && comments.length" class="flex flex-col gap-3">
                        <template x-for="thread in commentThreads" :key="thread.root.id">
                            <li class="rounded-lg border border-line bg-surface p-3">
                                <template x-for="comment in [thread.root, ...thread.replies]" :key="comment.id">
                                    <article :data-comment="comment.id" :class="comment.id === thread.root.id ? '' : 'mt-3 ml-3 border-l-2 border-line pl-3 sm:ml-5'">
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                                            <span class="font-semibold text-ink" x-text="comment.author?.fullname ?? 'Akun tidak dikenal'"></span>
                                            <span x-show="comment.author?.role?.name" class="text-muted" x-text="comment.author?.role?.name"></span>
                                            <time class="text-muted" :datetime="comment.created_at" x-text="formatDateTime(comment.created_at)"></time>
                                        </p>
                                        <p x-show="comment.reply_to" class="mt-1 text-xs text-muted" x-text="`Membalas ${comment.reply_to?.author?.fullname ?? 'komentar'}`"></p>
                                        <p class="mt-1 text-sm break-words whitespace-pre-line text-ink" x-text="comment.content"></p>
                                        <button x-show="canComment" type="button" class="mt-1 rounded text-xs font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary"
                                            :aria-label="`Balas komentar ${comment.author?.fullname ?? ''}`" @click="startReply(comment)">Balas</button>
                                    </article>
                                </template>
                            </li>
                        </template>
                    </ol>
                    <p x-show="commentState === 'ready' && !comments.length" class="rounded-lg border border-dashed border-line bg-soft px-3 py-4 text-center text-sm text-muted">Belum ada komentar.</p>
                </div>

                {{-- Kegagalan kirim tetap terlihat walaupun form tidak lagi tersedia (mis. tugas baru saja selesai). --}}
                <p x-show="commentFormError" x-cloak x-text="commentFormError" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" role="alert"></p>

                <form x-show="canComment" class="mt-3 flex flex-col gap-2" novalidate @submit.prevent="sendComment()">
                    <div x-show="replyTarget" class="flex items-start justify-between gap-2 rounded-lg bg-soft px-3 py-2 text-xs" data-reply-target>
                        <p class="min-w-0">
                            <span class="font-semibold text-ink" x-text="`Membalas ${replyTarget?.author?.fullname ?? 'komentar'}`"></span>
                            <span class="block truncate text-muted" x-text="replyTarget?.content"></span>
                        </p>
                        <button type="button" class="shrink-0 font-semibold text-muted hover:text-ink" @click="cancelReply()">Batal</button>
                    </div>
                    <label for="task-comment-input" class="sr-only">Tulis komentar</label>
                    <textarea id="task-comment-input" x-ref="commentInput" rows="3" maxlength="2000" x-model="commentForm.content" placeholder="Tulis komentar…"
                        class="{{ $textareaClass }}" :disabled="sendingComment" @input="commentFormError = ''"
                        @keydown.ctrl.enter.prevent="sendComment()" @keydown.meta.enter.prevent="sendComment()"></textarea>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-muted" x-text="`${commentForm.content.length}/2000 · Ctrl+Enter untuk mengirim`"></span>
                        <button type="submit" class="{{ $primaryButton }}" :disabled="sendingComment || !commentForm.content.trim()"
                            x-text="sendingComment ? 'Mengirim…' : (replyTarget ? 'Kirim Balasan' : 'Kirim Komentar')"></button>
                    </div>
                </form>
                <p x-show="commentReadOnlyNote" class="mt-3 rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" data-comment-read-only x-text="commentReadOnlyNote"></p>
            </section>

            {{-- Histori aktivitas (TASK-08) --}}
            <section x-show="tab === 'histori'" x-cloak class="{{ $panel }}">
                <h3 class="{{ $sectionTitle }}">Histori Aktivitas</h3>
                <div class="mt-3" :aria-busy="activityState === 'loading'">
                    <div x-show="activityState === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Mengambil histori aktivitas">
                        <div class="h-10 rounded-lg bg-soft"></div>
                        <div class="h-10 rounded-lg bg-soft"></div>
                        <div class="h-10 rounded-lg bg-soft"></div>
                    </div>
                    <div x-show="activityState === 'error'" x-cloak class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-700" role="alert">
                        <span x-text="activityError"></span>
                        <button type="button" class="shrink-0 font-semibold underline" @click="loadActivities()">Coba lagi</button>
                    </div>
                    <ol x-show="activityState === 'ready' && activities.length" class="relative flex flex-col gap-4 border-l border-line pl-5">
                        <template x-for="activity in activities" :key="activity.id">
                            <li class="relative">
                                <span class="absolute top-1 -left-[25px] size-2.5 rounded-full border-2 border-surface bg-primary"></span>
                                <p class="text-sm font-semibold text-ink" x-text="activity.action_label"></p>
                                <p x-show="activityDetail(activity)" class="mt-0.5 text-xs text-muted" x-text="activityDetail(activity)"></p>
                                <p class="mt-0.5 text-xs text-muted"><span x-text="activity.actor?.fullname ?? 'Sistem'"></span> · <span x-text="formatDateTime(activity.created_at)"></span></p>
                            </li>
                        </template>
                    </ol>
                    <p x-show="activityState === 'ready' && !activities.length" class="rounded-lg border border-dashed border-line bg-soft px-3 py-4 text-center text-sm text-muted">Belum ada aktivitas yang tercatat.</p>
                </div>
            </section>
            </div>
        </div>
    </template>
</x-popup.drawer>
