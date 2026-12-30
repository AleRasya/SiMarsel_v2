{{-- Pengajuan PIC lintas divisi dan Forward: tidak mengubah tugas sebelum disetujui. --}}
<section x-show="task.can_request || task.requests?.length" x-cloak class="{{ $panel }}">
    <h3 class="{{ $sectionTitle }}">Pengajuan Lintas Divisi</h3>
    <div class="mt-3 flex flex-col gap-3 rounded-lg border border-line p-4">
        <p x-show="requestError" x-text="requestError" class="text-xs text-red-600" role="alert"></p>

        <template x-for="group in [
            { title: 'Menunggu persetujuan', items: (task.requests ?? []).filter((item) => item.status === 'pending') },
            { title: 'Riwayat', items: (task.requests ?? []).filter((item) => item.status !== 'pending') },
        ]" :key="group.title">
            <div x-show="group.items.length">
                <h4 class="text-xs font-semibold text-muted" x-text="group.title"></h4>
                <ul class="flex flex-col divide-y divide-line">
                    <template x-for="item in group.items" :key="item.id">
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                            <span class="min-w-0">
                                <span class="block font-semibold break-words text-ink" x-text="item.summary"></span>
                                <span class="block text-xs text-muted" x-text="`${item.status_label} · diajukan ${item.requested_by ?? '-'}`"></span>
                                <span x-show="item.note" class="block text-xs break-words text-muted" x-text="item.note"></span>
                            </span>
                            <span x-show="item.can_decide" class="flex gap-2">
                                <button type="button" class="{{ $button }}" :disabled="requesting" @click="decideRequest(item, 'reject')">Tolak</button>
                                <button type="button" class="{{ $primaryButton }}" :disabled="requesting" @click="decideRequest(item, 'approve')">Setujui</button>
                            </span>
                        </li>
                    </template>
                </ul>
            </div>
        </template>

        <div x-show="task.can_request && !requestForm.type" class="flex flex-wrap gap-2">
            <button type="button" class="{{ $button }}" @click="openRequest('pic')">Tambah PIC lintas divisi</button>
            <button type="button" class="{{ $button }}" @click="openRequest('forward')">Forward kepemilikan</button>
        </div>

        <form x-show="task.can_request && requestForm.type" class="flex flex-col gap-3" @submit.prevent="sendRequest()">
            <div>
                <label for="request-target" class="{{ $labelClass }}" x-text="requestForm.type === 'pic' ? 'PIC dari divisi lain' : 'Divisi tujuan'"></label>
                <select id="request-target" x-model="requestForm.target" class="{{ $inputClass }}">
                    <option value="">Pilih…</option>
                    <template x-for="option in requestOptions" :key="option.id">
                        <option :value="String(option.id)" x-text="option.fullname ?? option.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label for="request-note" class="{{ $labelClass }}">Catatan (opsional)</label>
                <textarea id="request-note" x-model="requestForm.note" rows="2" maxlength="1000" class="{{ $textareaClass }}"></textarea>
            </div>
            <p class="text-xs text-muted">Berlaku setelah disetujui Admin, Manajer, atau Supervisor divisi tujuan.</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="{{ $button }}" :disabled="requesting" @click="requestForm.type = ''">Batal</button>
                <button type="submit" class="{{ $primaryButton }}" :disabled="requesting || !requestForm.target" x-text="requesting ? 'Mengirim…' : 'Kirim Pengajuan'"></button>
            </div>
        </form>
    </div>
</section>
