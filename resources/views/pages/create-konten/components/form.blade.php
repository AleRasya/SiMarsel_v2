<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <button
                type="button"
                @click="openWorksheet()"
                class="mb-1 inline-flex items-center gap-1.5 text-xs font-medium transition-colors"
                :class="darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#64748B] hover:text-[#17212B]'"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                <span>CreativeDesk / Create Konten / <span x-text="form.mode === 'edit' ? 'Edit ' + form.code : 'Buat Konten'"></span></span>
            </button>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl" x-text="form.mode === 'edit' ? 'Edit Konten ' + form.code : 'Buat Konten Baru'"></h1>
                <span
                    class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium"
                    :class="darkMode ? 'bg-[#1D2835] text-[#93C5FD]' : 'bg-[#EFF6FF] text-[#1D4ED8]'"
                    x-text="form.type"
                ></span>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                @click="openWorksheet()"
                class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
            >
                Batal
            </button>
            <button
                type="button"
                @click="submitForm()"
                :disabled="saving"
                class="inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white shadow-xs transition-colors hover:bg-[#324B6B] disabled:opacity-60"
            >
                <svg x-show="saving" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"/></svg>
                <span x-text="saving ? 'Menyimpan...' : (form.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Konten')"></span>
            </button>
        </div>
    </div>

    {{-- Submit Error Banner --}}
    <div
        x-show="formSubmitError"
        x-cloak
        role="alert"
        class="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm"
        :class="darkMode ? 'border-[#7F1D1D] bg-[#2B1418] text-[#FCA5A5]' : 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]'"
    >
        <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span x-text="formSubmitError"></span>
    </div>

    {{-- 2-Column Editorial Layout --}}
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
        {{-- Left Editorial Sheet --}}
        <div class="space-y-5">
            {{-- Section 1: Tipe & Metadata Dasar --}}
            <section
                class="rounded-2xl border p-5"
                :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
            >
                <div class="mb-4 flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                    <div>
                        <h2 class="text-sm font-semibold">Tipe &amp; metadata dasar</h2>
                        <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                            Kolom form menyesuaikan tipe konten yang dipilih.
                        </p>
                    </div>

                    {{-- Create Mode: Segmented Switcher --}}
                    <template x-if="form.mode === 'create'">
                        <div
                            class="inline-flex rounded-lg border p-0.5"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A]' : 'border-[#E2E8F0] bg-[#F8FAFC]'"
                            role="tablist"
                            aria-label="Pilih tipe konten"
                        >
                            <template x-for="typeOpt in ['Video', 'Carousel', 'Singlepost']" :key="typeOpt">
                                <button
                                    type="button"
                                    @click="switchFormType(typeOpt)"
                                    class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
                                    :class="form.type === typeOpt
                                        ? (darkMode ? 'bg-[#3D5A80] text-white' : 'bg-[#3D5A80] text-white shadow-xs')
                                        : (darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#475569] hover:text-[#0F172A]')"
                                    x-text="typeOpt"
                                ></button>
                            </template>
                        </div>
                    </template>

                    {{-- Edit Mode: Locked Type Badge --}}
                    <template x-if="form.mode === 'edit'">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#94A3B8]' : 'border-[#E2E8F0] bg-[#F8FAFC] text-[#475569]'"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <span>Tipe terkunci: <strong x-text="form.type"></strong></span>
                        </span>
                    </template>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {{-- Apps --}}
                    <div>
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Apps <span class="text-[#DC2626]">*</span>
                        </label>
                        <select
                            x-model="form.app"
                            @change="markDirty(); delete formErrors.app"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2]' : 'border-[#D5DDE5] bg-white text-[#17212B]',
                                formErrors.app ? 'border-[#DC2626]' : ''
                            ]"
                        >
                            <option value="">Pilih Apps</option>
                            <template x-for="appOpt in options.apps" :key="appOpt.id">
                                <option :value="appOpt.id" x-text="appOpt.label"></option>
                            </template>
                        </select>
                        <p x-show="formErrors.app" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.app"></p>
                    </div>

                    {{-- Prioritas --}}
                    <div>
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Prioritas
                        </label>
                        <select
                            x-model="form.priority"
                            @change="markDirty()"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2]' : 'border-[#D5DDE5] bg-white text-[#17212B]'"
                        >
                            <template x-for="prio in options.priorities" :key="prio.id">
                                <option :value="prio.id" x-text="prio.label"></option>
                            </template>
                        </select>
                    </div>

                    {{-- Judul Konten --}}
                    <div class="sm:col-span-2">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Judul konten <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            type="text"
                            x-model="form.title"
                            @input="markDirty(); delete formErrors.title"
                            placeholder="Tulis judul konten yang jelas dan ringkas"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]',
                                formErrors.title ? 'border-[#DC2626]' : ''
                            ]"
                        />
                        <p x-show="formErrors.title" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.title"></p>
                    </div>

                    {{-- Deadline --}}
                    <div>
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Deadline (opsional, WIB)
                        </label>
                        <input
                            type="date"
                            x-model="form.upload_date"
                            @change="markDirty(); delete formErrors.upload_date"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2]' : 'border-[#D5DDE5] bg-white text-[#17212B]',
                                formErrors.upload_date ? 'border-[#DC2626]' : ''
                            ]"
                        />
                        <p x-show="formErrors.upload_date" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.upload_date"></p>
                        <p x-show="!formErrors.upload_date" class="mt-1 text-[11px]" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'">
                            Boleh dikosongkan jika jadwal tayang belum ditetapkan.
                        </p>
                    </div>

                    {{-- Catatan produksi (Video/Singlepost) atau Tema Carousel (Carousel) --}}
                    <div x-show="form.type !== 'Carousel'">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Catatan produksi
                        </label>
                        <input
                            type="text"
                            x-model="form.notes"
                            @input="markDirty()"
                            placeholder="Arahan singkat untuk tim produksi"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                        />
                    </div>

                    <div x-show="form.type === 'Carousel'">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Tema Carousel
                        </label>
                        <input
                            type="text"
                            x-model="form.carousel.theme"
                            @input="markDirty()"
                            placeholder="Contoh: Edukasi fitur baru, Checklist mingguan"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                        />
                    </div>
                </div>
            </section>

            {{-- VIDEO ONLY SECTION --}}
            <div x-show="form.type === 'Video'" class="space-y-5">
                {{-- Talent & Konsep --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <h2 class="mb-4 text-sm font-semibold">Talent &amp; konsep Video</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Talent (Model / On-Camera)
                            </label>
                            <select
                                x-model="form.talent_name"
                                @change="markDirty()"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2]' : 'border-[#D5DDE5] bg-white text-[#17212B]'"
                            >
                                <option value="">Belum dipilih</option>
                                <template x-for="tal in options.talents" :key="tal.id">
                                    <option :value="tal.id" x-text="tal.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Status Take
                            </label>
                            <select
                                x-model="form.talent_status"
                                @change="markDirty()"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2]' : 'border-[#D5DDE5] bg-white text-[#17212B]'"
                            >
                                <template x-for="ts in options.talentStatuses" :key="ts.id">
                                    <option :value="ts.id" x-text="ts.label"></option>
                                </template>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Info awal / konsep singkat
                            </label>
                            <textarea
                                rows="2"
                                x-model="form.video.concept"
                                @input="markDirty()"
                                placeholder="Ringkas alur, angle kamera, atau target audiens video"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>

                {{-- Naskah & Tahapan Video --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold">Naskah &amp; tahapan Video</h2>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                Pisahkan naskah, tautan footage, dan catatan editing per tahapan.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="addVideoStage()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors"
                            :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#E8EDF2] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#17212B] hover:bg-[#F8FAFC]'"
                        >
                            <span>+ Tambah tahapan</span>
                        </button>
                    </div>

                    <div class="space-y-4">
                        <template x-for="(stage, idx) in form.video.stages" :key="stage.id">
                            <div
                                class="rounded-xl border p-4"
                                :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#E2E8F0] bg-[#FAFBFD]'"
                            >
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-md text-xs font-semibold"
                                            :class="darkMode ? 'bg-[#1D2835] text-[#93C5FD]' : 'bg-[#EFF6FF] text-[#1D4ED8]'"
                                            x-text="idx + 1"
                                        ></span>
                                        <input
                                            type="text"
                                            x-model="stage.label"
                                            @input="markDirty()"
                                            class="h-7 rounded-md border bg-transparent px-2 text-xs font-semibold focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-[#2B3746] text-[#E8EDF2]' : 'border-[#D5DDE5] text-[#17212B]'"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        x-show="form.video.stages.length > 1"
                                        @click="requestDeleteRow('stage', idx)"
                                        class="rounded-md px-2 py-1 text-xs font-medium text-[#DC2626] transition-colors hover:bg-[#FEF2F2]"
                                        :class="darkMode ? 'hover:bg-[#2B1418]' : 'hover:bg-[#FEF2F2]'"
                                    >
                                        Hapus
                                    </button>
                                </div>

                                <div class="space-y-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Naskah / Voice Over
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="stage.script"
                                            @input="markDirty()"
                                            placeholder="Tulis dialog atau naskah untuk tahapan ini"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-[#2B3746] bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                                Link Footage / Aset
                                            </label>
                                            <input
                                                type="url"
                                                x-model="stage.footage_url"
                                                @input="markDirty(); stage.footage_status = stage.footage_url ? 'ready' : 'empty'"
                                                placeholder="https://drive.google.com/..."
                                                class="h-9 w-full rounded-lg border px-2.5 text-xs focus:border-[#3D5A80] focus:outline-none"
                                                :class="darkMode ? 'border-[#2B3746] bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                            />
                                            <div x-show="stage.footage_status === 'error'" class="mt-1 flex items-center gap-1.5 text-[11px] text-[#DC2626]">
                                                <span>Unggah file gagal. Periksa tautan atau unggah ulang.</span>
                                            </div>
                                            <div x-show="stage.footage_status === 'uploading'" class="mt-1.5">
                                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#E2E8F0]">
                                                    <div class="h-full bg-[#3D5A80]" :style="`width: ${stage.upload_progress || 40}%`"></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                                Catatan Editing
                                            </label>
                                            <input
                                                type="text"
                                                x-model="stage.editing_note"
                                                @input="markDirty()"
                                                placeholder="B-roll, teks layar, atau tempo cut"
                                                class="h-9 w-full rounded-lg border px-2.5 text-xs focus:border-[#3D5A80] focus:outline-none"
                                                :class="darkMode ? 'border-[#2B3746] bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>

                {{-- Caption Video: Vertikal (TikTok di atas, Instagram di bawah) --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <h2 class="mb-4 text-sm font-semibold">Caption publikasi Video</h2>
                    <div class="space-y-4">
                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                    Caption TikTok
                                </label>
                                <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.video.caption_tiktok || '').length + ' karakter'"></span>
                            </div>
                            <textarea
                                rows="3"
                                x-model="form.video.caption_tiktok"
                                @input="markDirty()"
                                placeholder="Tulis caption ringkas dan hashtag untuk TikTok"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                    Caption Instagram
                                </label>
                                <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.video.caption_instagram || '').length + ' karakter'"></span>
                            </div>
                            <textarea
                                rows="3"
                                x-model="form.video.caption_instagram"
                                @input="markDirty()"
                                placeholder="Tulis caption lengkap dan CTA untuk Instagram Reels"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>
            </div>

            {{-- CAROUSEL ONLY SECTION --}}
            <div x-show="form.type === 'Carousel'" class="space-y-5">
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold">Daftar Slide Carousel</h2>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                Tanpa kolom Talent atau Status Take. Susun teks dan arahan visual per slide.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="addCarouselSlide()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors"
                            :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#E8EDF2] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#17212B] hover:bg-[#F8FAFC]'"
                        >
                            <span>+ Tambah slide</span>
                        </button>
                    </div>

                    <div class="space-y-3.5">
                        <template x-for="(slide, idx) in form.carousel.slides" :key="slide.id">
                            <div
                                class="rounded-xl border p-4"
                                :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#E2E8F0] bg-[#FAFBFD]'"
                            >
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-md text-xs font-semibold"
                                            :class="darkMode ? 'bg-[#1D2835] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#6D28D9]'"
                                            x-text="idx + 1"
                                        ></span>
                                        <input
                                            type="text"
                                            x-model="slide.label"
                                            @input="markDirty()"
                                            class="h-7 rounded-md border bg-transparent px-2 text-xs font-semibold focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-[#2B3746] text-[#E8EDF2]' : 'border-[#D5DDE5] text-[#17212B]'"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        x-show="form.carousel.slides.length > 1"
                                        @click="requestDeleteRow('slide', idx)"
                                        class="rounded-md px-2 py-1 text-xs font-medium text-[#DC2626] transition-colors"
                                        :class="darkMode ? 'hover:bg-[#2B1418]' : 'hover:bg-[#FEF2F2]'"
                                    >
                                        Hapus
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Teks pada slide
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="slide.text"
                                            @input="markDirty()"
                                            placeholder="Headline atau poin utama pada slide ini"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-[#2B3746] bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Arahan visual / desain
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="slide.visual_note"
                                            @input="markDirty()"
                                            placeholder="Komposisi, ilustrasi, atau penekanan warna"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-[#2B3746] bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>

                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-sm font-semibold">Caption Instagram</label>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.carousel.caption_instagram || '').length + ' karakter'"></span>
                    </div>
                    <textarea
                        rows="3"
                        x-model="form.carousel.caption_instagram"
                        @input="markDirty()"
                        placeholder="Tulis caption Instagram untuk konten Carousel ini"
                        class="mt-2 w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                        :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                    ></textarea>
                </section>
            </div>

            {{-- SINGLEPOST ONLY SECTION --}}
            <div x-show="form.type === 'Singlepost'" class="space-y-5">
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <h2 class="mb-1 text-sm font-semibold">Brief Singlepost</h2>
                    <p class="mb-4 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                        Struktur ringkas untuk satu visual statis tanpa tabel tahapan atau slide.
                    </p>

                    <div class="space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Sumber / Referensi materi
                            </label>
                            <input
                                type="text"
                                x-model="form.singlepost.reference"
                                @input="markDirty()"
                                placeholder="Tautan referensi, riset, atau catatan sumber"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Judul / Hook pada visual
                            </label>
                            <input
                                type="text"
                                x-model="form.singlepost.visual_hook"
                                @input="markDirty()"
                                placeholder="Kalimat utama yang tampil besar di gambar"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Arahan Image
                            </label>
                            <textarea
                                rows="2"
                                x-model="form.singlepost.image_direction"
                                @input="markDirty()"
                                placeholder="Gaya visual, warna dominan, elemen grafis atau foto"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Isi &amp; CTA (teks di dalam gambar)
                            </label>
                            <textarea
                                rows="3"
                                x-model="form.singlepost.body_cta"
                                @input="markDirty()"
                                placeholder="Poin ringkas dan ajakan tindakan yang diletakkan pada gambar"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>

                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-sm font-semibold">Caption Instagram</label>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.singlepost.caption_instagram || '').length + ' karakter'"></span>
                    </div>
                    <textarea
                        rows="3"
                        x-model="form.singlepost.caption_instagram"
                        @input="markDirty()"
                        placeholder="Tulis caption Instagram untuk konten Singlepost ini"
                        class="mt-2 w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                        :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-[#D5DDE5] bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                    ></textarea>
                </section>
            </div>

            {{-- Bottom Action Bar --}}
            <div
                class="flex flex-col-reverse gap-2 rounded-2xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
            >
                <p class="text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                    Pastikan kolom wajib Apps dan Judul konten sudah terisi sebelum menyimpan.
                </p>
                <div class="flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="openWorksheet()"
                        class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                        :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submitForm()"
                        :disabled="saving"
                        class="inline-flex h-9 items-center justify-center rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white transition-colors hover:bg-[#324B6B] disabled:opacity-60"
                        x-text="saving ? 'Menyimpan...' : (form.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Konten')"
                    ></button>
                </div>
            </div>
        </div>

        {{-- Right Sticky Rail: Resume Konten (Sesudah) --}}
        <aside
            class="rounded-2xl border p-5 lg:sticky lg:top-6"
            :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
        >
            {{-- Header with 36x36 Type Icon Box --}}
            <div class="flex items-center gap-3">
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                    :class="form.type === 'Video'
                        ? (darkMode ? 'bg-[#17293D] text-[#60A5FA]' : 'bg-[#EFF6FF] text-[#2563EB]')
                        : form.type === 'Carousel'
                            ? (darkMode ? 'bg-[#261E3B] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#7C3AED]')
                            : (darkMode ? 'bg-[#122D2B] text-[#5EEAD4]' : 'bg-[#F0FDFA] text-[#3D5A80]')"
                >
                    <svg x-show="form.type === 'Video'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                    <svg x-show="form.type === 'Carousel'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                    <svg x-show="form.type === 'Singlepost'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-semibold leading-tight">Resume konten</p>
                    <p class="mt-0.5 truncate text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="form.mode === 'edit' ? 'Edit ' + form.code : 'Draft ' + form.type"></p>
                </div>
            </div>

            {{-- Title Preview --}}
            <p class="mt-4 line-clamp-2 text-sm font-medium" :class="form.title ? '' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')" x-text="form.title || 'Judul konten belum diisi'"></p>

            {{-- Key-Value Metadata --}}
            <dl class="mt-4 space-y-2.5 border-y py-3.5 text-xs" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Apps</dt>
                    <dd class="inline-flex items-center gap-1.5 font-medium">
                        <span class="h-2 w-2 rounded-full bg-[#3D5A80]"></span>
                        <span x-text="optionLabel('apps', form.app, 'Belum dipilih')"></span>
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Prioritas</dt>
                    <dd class="font-medium" x-text="optionLabel('priorities', form.priority)"></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Deadline</dt>
                    <dd class="text-right font-medium" x-text="readableDate(form.upload_date)"></dd>
                </div>
                <div x-show="form.type === 'Video'" class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Talent</dt>
                    <dd class="font-medium" x-text="optionLabel('talents', form.talent_name, 'Belum dipilih')"></dd>
                </div>
                <div x-show="form.type === 'Video'" class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Status take</dt>
                    <dd class="font-medium" x-text="optionLabel('talentStatuses', form.talent_status)"></dd>
                </div>
            </dl>

            {{-- Kelengkapan Progress & Checklist --}}
            <div class="mt-4">
                <div class="mb-2 flex items-center justify-between text-xs">
                    <span class="font-semibold">Kelengkapan</span>
                    <span class="font-semibold tabular-nums text-[#3D5A80]" x-text="formCompletion.percent + '%'"></span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full" :class="darkMode ? 'bg-[#1F2937]' : 'bg-[#EEF2F6]'">
                    <div
                        class="h-full rounded-full bg-[#3D5A80] transition-all duration-200"
                        :style="`width: ${formCompletion.percent}%`"
                    ></div>
                </div>

                <ul class="mt-3 space-y-2">
                    <template x-for="(check, idx) in formCompletion.items" :key="idx">
                        <li class="flex items-start gap-2 text-xs">
                            <svg x-show="check.status === 'ok'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#3D5A80]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            <svg x-show="check.status === 'pending'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#94A3B8]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>
                            <svg x-show="check.status === 'error'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#DC2626]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <span
                                :class="check.status === 'error'
                                    ? 'text-[#DC2626]'
                                    : check.status === 'ok'
                                        ? (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')
                                        : (darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]')"
                                x-text="check.label"
                            ></span>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- Kerangka Naskah / Isi --}}
            <div class="mt-4 border-t pt-4" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                <p class="mb-2 text-xs font-semibold" x-text="form.type === 'Video' ? 'Kerangka naskah' : form.type === 'Carousel' ? 'Kerangka slide' : 'Ringkasan materi'"></p>

                <template x-if="form.type === 'Video'">
                    <ol class="space-y-1.5 text-xs">
                        <template x-for="(stage, idx) in form.video.stages" :key="stage.id">
                            <li class="flex items-center justify-between gap-2">
                                <span class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="(idx + 1) + '. ' + (stage.label || 'Tahapan')"></span>
                                <span
                                    class="shrink-0 text-[11px]"
                                    :class="stage.script ? 'text-[#3D5A80]' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')"
                                    x-text="stage.script ? 'Terisi' : 'Kosong'"
                                ></span>
                            </li>
                        </template>
                    </ol>
                </template>

                <template x-if="form.type === 'Carousel'">
                    <ol class="space-y-1.5 text-xs">
                        <template x-for="(slide, idx) in form.carousel.slides" :key="slide.id">
                            <li class="flex items-center justify-between gap-2">
                                <span class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="(idx + 1) + '. ' + (slide.label || 'Slide')"></span>
                                <span
                                    class="shrink-0 text-[11px]"
                                    :class="slide.text ? 'text-[#3D5A80]' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')"
                                    x-text="slide.text ? 'Terisi' : 'Kosong'"
                                ></span>
                            </li>
                        </template>
                    </ol>
                </template>

                <template x-if="form.type === 'Singlepost'">
                    <div class="space-y-1.5 text-xs">
                        <p class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="form.singlepost.visual_hook || 'Hook visual belum diisi'"></p>
                        <p class="line-clamp-2 text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="form.singlepost.body_cta || 'Isi & CTA pada gambar belum diisi'"></p>
                    </div>
                </template>
            </div>
        </aside>
    </div>

    {{-- Dialog: Konfirmasi Tutup Tanpa Menyimpan --}}
    <div
        x-show="confirmLeaveOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click.self="confirmLeaveOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
    >
        <div
            x-show="confirmLeaveOpen"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-1"
            class="w-full max-w-sm rounded-2xl border p-5 shadow-[0_20px_50px_rgba(15,23,42,0.22)]"
            :class="darkMode ? 'border-[#25303D] bg-[#141B23] text-[#E8EDF2]' : 'border-[#E2E8F0] bg-white text-[#17212B]'"
        >
            <h3 class="text-base font-semibold">Tutup tanpa menyimpan?</h3>
            <p class="mt-1.5 text-xs leading-relaxed" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                Perubahan pada form ini belum disimpan dan akan hilang jika Anda kembali ke Worksheet.
            </p>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="confirmLeaveOpen = false"
                    class="inline-flex h-9 items-center rounded-lg border px-3.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                    :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Lanjutkan edit
                </button>
                <button
                    type="button"
                    @click="openWorksheet(true)"
                    class="inline-flex h-9 items-center rounded-lg bg-[#DC2626] px-3.5 text-xs font-medium text-white transition-all duration-150 hover:bg-[#B91C1C] active:scale-[0.98]"
                >
                    Buang perubahan
                </button>
            </div>
        </div>
    </div>

    {{-- Dialog: Konfirmasi Hapus Baris --}}
    <div
        x-show="pendingRowDelete !== null"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click.self="pendingRowDelete = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
    >
        <div
            x-show="pendingRowDelete !== null"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-1"
            class="w-full max-w-sm rounded-2xl border p-5 shadow-[0_20px_50px_rgba(15,23,42,0.22)]"
            :class="darkMode ? 'border-[#25303D] bg-[#141B23] text-[#E8EDF2]' : 'border-[#E2E8F0] bg-white text-[#17212B]'"
        >
            <h3 class="text-base font-semibold">Hapus baris?</h3>
            <p class="mt-1.5 text-xs leading-relaxed" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                Baris <strong x-text="pendingRowDelete?.label"></strong> sudah berisi teks atau lampiran. Hapus baris ini dari daftar?
            </p>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="pendingRowDelete = null"
                    class="inline-flex h-9 items-center rounded-lg border px-3.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                    :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="confirmDeleteRow()"
                    class="inline-flex h-9 items-center rounded-lg bg-[#DC2626] px-3.5 text-xs font-medium text-white transition-all duration-150 hover:bg-[#B91C1C] active:scale-[0.98]"
                >
                    Hapus baris
                </button>
            </div>
        </div>
    </div>
</div>
