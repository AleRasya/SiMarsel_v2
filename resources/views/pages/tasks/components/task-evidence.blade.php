{{-- Evidence / Bukti Pekerjaan pada Detail Tugas (TASK-06, STEAM-264). Dipakai di dalam komponen taskDetail; data dari API evidence. --}}
<section data-task-evidence aria-labelledby="task-evidence-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <h3 id="task-evidence-title" class="{{ $sectionTitle }}">Evidence</h3>
            <span x-show="evidences.length" x-cloak class="rounded-full bg-soft px-2 py-0.5 text-xs font-semibold text-muted" x-text="evidences.length" aria-label="Jumlah evidence"></span>
        </div>
        <span x-show="task.evidence_required" class="text-xs font-semibold text-amber-700">
            <span x-show="!evidences.length">Wajib sebelum submission</span>
            <span x-show="evidences.length" x-cloak>Syarat evidence terpenuhi</span>
        </span>
    </div>

    {{-- Penolakan dari backend untuk kirim maupun hapus evidence; tetap terlihat saat form kirim tidak tersedia. --}}
    <p x-show="evidenceErrors.evidence" x-cloak x-text="evidenceErrors.evidence" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" role="alert"></p>

    {{-- Form tambah evidence: hanya PIC aktif, saat status masih menerima evidence. --}}
    <form x-show="canSubmitEvidence" x-cloak class="mt-3 flex flex-col gap-3 rounded-lg border border-line p-4" novalidate @submit.prevent="sendEvidence()" :aria-busy="sendingEvidence">
        <div class="inline-flex self-start rounded-lg border border-line bg-soft p-1" role="group" aria-label="Jenis evidence">
            <button type="button" class="rounded-md px-3 py-1 text-xs font-semibold" :class="evidenceForm.type === 'file' ? 'bg-white text-ink shadow-sm' : 'text-muted'" :aria-pressed="evidenceForm.type === 'file'" :disabled="sendingEvidence" @click="evidenceForm.type = 'file'; evidenceErrors = {}">Dokumen / Gambar</button>
            <button type="button" class="rounded-md px-3 py-1 text-xs font-semibold" :class="evidenceForm.type === 'link' ? 'bg-white text-ink shadow-sm' : 'text-muted'" :aria-pressed="evidenceForm.type === 'link'" :disabled="sendingEvidence" @click="evidenceForm.type = 'link'; evidenceErrors = {}">Tautan</button>
        </div>

        <div x-show="evidenceForm.type === 'file'">
            <span class="{{ $labelClass }}">File bukti</span>
            {{-- Input asli tetap dapat difokus dengan keyboard (sr-only), area ini hanya tampilannya; drag & drop opsional. --}}
            <label for="evidence-file"
                class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-dashed px-4 py-5 text-center text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-primary"
                :class="evidenceDragging ? 'border-primary bg-primary/5' : (evidenceErrors.file ? 'border-red-400 bg-red-50/40' : 'border-line bg-soft hover:border-primary')"
                @dragover.prevent="evidenceDragging = true" @dragleave.prevent="evidenceDragging = false" @drop.prevent="dropEvidence($event)">
                <x-icon name="upload" class="size-5 text-label" />
                <span class="font-semibold text-ink">Pilih atau seret file ke sini</span>
                <span class="text-xs text-muted" x-text="evidenceHint"></span>
                <input id="evidence-file" x-ref="evidenceFile" type="file" multiple class="sr-only" :accept="evidenceAccept" :disabled="sendingEvidence" :aria-invalid="Boolean(evidenceErrors.file)" aria-describedby="evidence-file-status" @change="pickEvidence($event)">
            </label>
            <div id="evidence-file-status" aria-live="polite">
                <ul x-show="evidenceFiles.length" x-cloak class="mt-2 space-y-2" aria-label="File siap dikirim">
                    <template x-for="item in evidenceFiles" :key="item.id">
                        <li class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
                            <div class="flex items-center gap-2">
                                <x-icon name="file" class="size-4 shrink-0 text-label" />
                                <span class="min-w-0 flex-1 truncate font-semibold text-ink" x-text="item.file.name"></span>
                                <span class="shrink-0 text-xs text-muted" x-text="formatFileSize(item.file.size)"></span>
                                <button type="button" class="rounded-md p-1 text-muted hover:bg-soft focus-visible:outline-2 focus-visible:outline-primary"
                                    :disabled="sendingEvidence" :aria-label="`Keluarkan ${item.file.name}`" @click="removeQueuedEvidence(item.id)">
                                    <x-icon name="close" class="size-4" />
                                </button>
                            </div>
                            <p x-show="item.error" class="{{ $errorClass }}" x-text="item.error"></p>
                        </li>
                    </template>
                </ul>
                <p x-show="evidenceErrors.file" x-cloak x-text="evidenceErrors.file" class="{{ $errorClass }}" role="alert"></p>
            </div>
        </div>

        <div x-show="evidenceForm.type === 'link'" x-cloak>
            <label for="evidence-url" class="{{ $labelClass }}">Tautan</label>
            <input id="evidence-url" type="url" x-model="evidenceForm.url" maxlength="2048" inputmode="url" autocomplete="off" class="{{ $inputClass }}" :class="evidenceErrors.url && 'border-red-500!'" :aria-invalid="Boolean(evidenceErrors.url)" placeholder="https://" :disabled="sendingEvidence" @input="evidenceErrors.url = null">
            <p x-show="evidenceErrors.url" x-cloak x-text="evidenceErrors.url" class="{{ $errorClass }}" role="alert"></p>
        </div>

        <div>
            <label for="evidence-note" class="{{ $labelClass }}">Keterangan (opsional)</label>
            <input id="evidence-note" type="text" x-model="evidenceForm.note" class="{{ $inputClass }}" :class="evidenceErrors.note && 'border-red-500!'" maxlength="2000" :disabled="sendingEvidence" @input="evidenceErrors.note = null">
            <p x-show="evidenceErrors.note" x-cloak x-text="evidenceErrors.note" class="{{ $errorClass }}"></p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs text-muted">Mengirim evidence tidak mengubah status tugas.</p>
            <button type="submit" class="{{ $primaryButton }}" :disabled="sendingEvidence" x-text="sendingEvidence ? 'Mengirim…' : 'Kirim Evidence'"></button>
        </div>
    </form>

    {{-- Form tidak tersedia: jelaskan alasannya, evidence yang ada tetap bisa dibuka. --}}
    <p x-show="!canSubmitEvidence && evidenceLock" x-cloak x-text="evidenceLock" data-evidence-lock class="mt-3 rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted"></p>

    <div class="mt-3">
        <ul x-show="evidenceState === 'ready' && evidences.length" x-cloak class="flex flex-col gap-2" aria-label="Daftar evidence">
            <template x-for="evidence in evidences" :key="evidence.id">
                <li class="flex items-start gap-3 rounded-lg border border-line p-3" data-evidence-item>
                    {{-- Gambar: thumbnail yang membuka pratinjau penuh; dokumen dan tautan: ikon jenis. --}}
                    <template x-if="evidenceKind(evidence) === 'image' && evidence.preview_url">
                        <a :href="evidence.preview_url" target="_blank" rel="noopener noreferrer" class="block size-14 shrink-0 overflow-hidden rounded-md border border-line bg-soft focus-visible:outline-2 focus-visible:outline-primary" :aria-label="`Buka pratinjau gambar ${evidenceTitle(evidence)}`">
                            <img :src="evidence.preview_url" :alt="evidenceTitle(evidence)" loading="lazy" class="size-full object-cover">
                        </a>
                    </template>
                    <template x-if="!(evidenceKind(evidence) === 'image' && evidence.preview_url)">
                        <span class="grid size-14 shrink-0 place-items-center rounded-md border border-line bg-soft text-label">
                            <span class="flex flex-col items-center gap-0.5">
                                <x-icon name="link" class="size-4" x-show="evidenceKind(evidence) === 'link'" />
                                <x-icon name="image" class="size-4" x-show="evidenceKind(evidence) === 'image'" />
                                <x-icon name="file" class="size-4" x-show="evidenceKind(evidence) === 'document'" />
                                <span x-show="evidenceKind(evidence) !== 'link'" class="text-[10px] font-semibold uppercase" x-text="documentLabel(evidence)"></span>
                            </span>
                        </span>
                    </template>

                    <div class="min-w-0 flex-1">
                        {{-- Tautan dan gambar dibuka di tab baru; dokumen diunduh dengan nama aslinya. --}}
                        <a :href="evidence.url ?? (evidenceKind(evidence) === 'image' && evidence.preview_url ? evidence.preview_url : evidence.file_url)" target="_blank" rel="noopener noreferrer"
                            class="block truncate text-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary" x-text="evidenceTitle(evidence)"></a>
                        <p class="mt-0.5 text-xs text-muted">
                            <span x-show="evidenceKind(evidence) === 'link'" x-text="linkHost(evidence.url)"></span>
                            <span x-show="evidenceKind(evidence) !== 'link' && evidence.file_size" x-text="formatFileSize(evidence.file_size)"></span>
                        </p>
                        <p x-show="evidence.note" x-cloak class="mt-0.5 text-sm text-ink" x-text="evidence.note"></p>
                        <p class="mt-0.5 text-xs text-muted">
                            <span x-text="evidence.submitter?.fullname ?? 'Pengguna tidak diketahui'"></span>
                            <span x-show="isOwnEvidence(evidence)" x-cloak class="rounded bg-primary/10 px-1 font-semibold text-primary">Anda</span>
                            · <time :datetime="evidence.created_at" x-text="formatDateTime(evidence.created_at)"></time>
                        </p>

                        <div x-show="confirmingEvidenceId === evidence.id && evidence.can_delete === true" x-cloak class="mt-2 rounded-lg border border-red-200 bg-red-50 p-2.5" role="alertdialog" :aria-label="`Konfirmasi hapus evidence ${evidenceTitle(evidence)}`">
                            <p class="text-xs font-semibold text-red-800">Hapus evidence ini?</p>
                            <p class="mt-0.5 text-xs text-red-700">Evidence hilang dari tugas dan tercatat di histori. Tugas dan evidence lain tidak berubah.</p>
                            <template x-if="evidence.needs_reason">
                                <div class="mt-2">
                                    <label :for="`evidence-reason-${evidence.id}`" class="text-xs font-semibold text-red-800">Alasan penarikan (wajib)</label>
                                    <textarea :id="`evidence-reason-${evidence.id}`" x-model="evidenceReason" rows="2" maxlength="1000" class="{{ $inputClass }}" :aria-invalid="Boolean(evidenceErrors.reason)" :disabled="deletingEvidenceId !== null" @input="evidenceErrors.reason = null"></textarea>
                                    <p x-show="evidenceErrors.reason" x-text="evidenceErrors.reason" class="{{ $errorClass }}" role="alert"></p>
                                </div>
                            </template>
                            <div class="mt-2 flex justify-end gap-2">
                                <button type="button" class="{{ $button }}" :disabled="deletingEvidenceId !== null" @click="confirmingEvidenceId = null">Batal</button>
                                <button type="button" class="{{ $button }} border-red-600! bg-red-600! text-white! hover:bg-red-700!" :disabled="deletingEvidenceId !== null" @click="removeEvidence(evidence)" x-text="deletingEvidenceId === evidence.id ? 'Menghapus…' : 'Ya, Hapus'"></button>
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <a x-show="evidence.file_url" x-cloak :href="evidence.file_url" download class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-primary hover:bg-primary/5 focus-visible:outline-2 focus-visible:outline-primary" :aria-label="`Unduh ${evidenceTitle(evidence)}`">
                            <x-icon name="download" class="size-3.5" />Unduh
                        </a>
                        <button x-show="evidence.can_delete === true && confirmingEvidenceId !== evidence.id" type="button" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-primary"
                            :aria-label="`Hapus evidence ${evidenceTitle(evidence)}`" @click="confirmingEvidenceId = evidence.id; evidenceReason = ''; evidenceErrors = {}" data-delete-evidence>
                            <x-icon name="trash" class="size-3.5" />Hapus
                        </button>
                    </div>
                </li>
            </template>
        </ul>

        <p x-show="evidenceState === 'ready' && !evidences.length" x-cloak class="rounded-lg border border-dashed border-line bg-soft px-3 py-4 text-center text-sm text-muted" data-evidence-empty>
            Belum ada evidence yang dikirim.
        </p>
    </div>
</section>
