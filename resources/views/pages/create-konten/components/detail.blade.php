<template x-if="selectedContent">
    <div class="space-y-5">
        {{-- Archived Info Banner --}}
        <div
            x-show="selectedContent.archived"
            class="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm"
            :class="darkMode ? 'border-[#78350F] bg-[#291E0F] text-[#FCD34D]' : 'border-[#FDE68A] bg-[#FFFBEB] text-[#92400E]'"
        >
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>
            <div>
                <p class="font-semibold">Konten diarsipkan</p>
                <p class="mt-0.5 text-xs opacity-90">
                    Konten ini disimpan sebagai arsip dan ditampilkan dalam mode baca.
                </p>
            </div>
        </div>

        {{-- Header --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <button
                    type="button"
                    @click="openWorksheet()"
                    class="mb-1 inline-flex items-center gap-1.5 text-xs font-medium transition-colors"
                    :class="darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#64748B] hover:text-[#17212B]'"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    <span>CreativeDesk / Create Konten / Detail <span x-text="selectedContent.code"></span></span>
                </button>
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl" x-text="selectedContent.title"></h1>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span
                        class="inline-flex items-center rounded-md px-2 py-0.5 font-medium"
                        :class="darkMode ? 'bg-[#1D2835] text-[#93C5FD]' : 'bg-[#EFF6FF] text-[#1D4ED8]'"
                        x-text="selectedContent.type"
                    ></span>
                    <span :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="optionLabel('apps', selectedContent.app)"></span>
                    <span :class="darkMode ? 'text-[#475569]' : 'text-[#CBD5E1]'">/</span>
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="inline-flex items-center gap-0.5">
                            <template x-for="dot in 5" :key="dot">
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="dot <= creativeStatusObj(selectedContent.creative_status).stage
                                        ? (creativeStatusObj(selectedContent.creative_status).semantic === 'danger' ? 'bg-[#DC2626]' : 'bg-[#3D5A80]')
                                        : (darkMode ? 'bg-[#334155]' : 'bg-[#CBD5E1]')"
                                ></span>
                            </template>
                        </span>
                        <span x-text="creativeStatusObj(selectedContent.creative_status).label"></span>
                    </span>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    @click="openWorksheet()"
                    class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                    :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Kembali ke Worksheet
                </button>
                <button
                    type="button"
                    x-show="!selectedContent.archived"
                    @click="openEdit(selectedContent)"
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white transition-colors hover:bg-[#324B6B]"
                >
                    Edit Konten
                </button>
            </div>
        </div>

        {{-- 2-Column Editorial Detail Layout --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_324px]">
            {{-- Left Editorial Sheet --}}
            <div class="space-y-5">
                {{-- Info Publikasi (when published) --}}
                <section
                    x-show="selectedContent.published_url || selectedContent.creative_status === 'creative:6'"
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#14532D] bg-[#0F241A]' : 'border-[#BBF7D0] bg-[#F0FDF4]'"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#86EFAC]' : 'text-[#15803D]'">
                                Terpublikasi
                            </p>
                            <p class="mt-1 text-sm font-medium" x-text="selectedContent.published_date ? 'Tayang pada ' + readableDate(selectedContent.published_date) : 'Status publikasi aktif'"></p>
                            <p x-show="selectedContent.published_by_name" class="mt-0.5 text-xs opacity-80" x-text="'Oleh ' + selectedContent.published_by_name"></p>
                        </div>
                        <a
                            x-show="selectedContent.published_url"
                            :href="selectedContent.published_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#15803D] px-3.5 text-xs font-medium text-white hover:bg-[#166534]"
                        >
                            <span>Buka Postingan</span>
                        </a>
                    </div>
                </section>

                {{-- Kontrol Produksi & Penugasan --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <h2 class="mb-4 text-sm font-semibold">Kontrol produksi &amp; penugasan</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Editor &amp; Divisi</p>
                            <p class="mt-1 text-sm font-medium">
                                <span x-text="editorObj(selectedContent.editor_account_id)?.name ?? 'Belum ditugaskan'"></span>
                                <span
                                    x-show="editorObj(selectedContent.editor_account_id)?.active === false"
                                    class="ml-1 rounded bg-[#FEF2F2] px-1.5 py-0.5 text-[10px] font-medium text-[#DC2626]"
                                >
                                    Nonaktif
                                </span>
                            </p>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="editorObj(selectedContent.editor_account_id)?.division_name ?? 'Belum ada divisi'"></p>
                        </div>

                        <div class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Deadline (WIB)</p>
                            <p class="mt-1 text-sm font-medium" x-text="readableDate(selectedContent.upload_date)"></p>
                            <p class="mt-0.5 text-xs" :class="selectedContent.deadline_state === 'overdue' ? 'text-[#DC2626]' : (darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]')" x-text="selectedContent.deadline_note"></p>
                        </div>

                        <div class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Status Produksi</p>
                            <p class="mt-1 text-sm font-medium" x-text="creativeStatusObj(selectedContent.creative_status).label"></p>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="'Skrip: ' + optionLabel('scriptStatuses', selectedContent.script_status)"></p>
                        </div>

                        <div x-show="selectedContent.type === 'Video'" class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Talent &amp; Status Take</p>
                            <p class="mt-1 text-sm font-medium" x-text="optionLabel('talents', selectedContent.talent_name, 'Belum dipilih')"></p>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="optionLabel('talentStatuses', selectedContent.talent_status)"></p>
                        </div>

                        <div class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Status QC</p>
                            <p class="mt-1 text-sm font-medium" x-text="optionLabel('qcStatuses', selectedContent.qc_status)"></p>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="'Prioritas: ' + optionLabel('priorities', selectedContent.priority)"></p>
                        </div>

                        <div class="rounded-xl border p-3" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Link Hasil</p>
                            <template x-if="selectedContent.link">
                                <div class="mt-1 flex items-center justify-between gap-2">
                                    <span class="truncate text-xs font-medium text-[#3D5A80]" x-text="selectedContent.link"></span>
                                    <a
                                        :href="selectedContent.link"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="shrink-0 rounded-md border px-2 py-0.5 text-[11px] font-medium"
                                        :class="darkMode ? 'border-[#2B3746] text-[#E8EDF2]' : 'border-[#D5DDE5] text-[#17212B]'"
                                    >
                                        Buka
                                    </a>
                                </div>
                            </template>
                            <p x-show="!selectedContent.link" class="mt-1 text-xs" :class="darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]'">Belum ada Link Hasil</p>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Video --}}
                <section
                    x-show="selectedContent.type === 'Video'"
                    class="space-y-5 rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div>
                        <h2 class="text-sm font-semibold">Info awal / konsep</h2>
                        <p class="mt-1.5 text-sm leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.sheet?.concept || 'Belum ada konsep singkat.'"></p>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                        <h3 class="mb-3 text-sm font-semibold">Naskah &amp; tahapan Video</h3>
                        <div class="space-y-3">
                            <template x-for="(stage, idx) in (selectedContent.sheet?.stages ?? [])" :key="stage.id ?? idx">
                                <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold" x-text="(idx + 1) + '. ' + stage.label"></span>
                                        <span
                                            x-show="stage.footage_url"
                                            class="truncate text-[11px] text-[#3D5A80]"
                                            x-text="stage.footage_name || stage.footage_url"
                                        ></span>
                                    </div>
                                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="stage.script || '-'"></p>
                                    <p x-show="stage.editing_note" class="mt-2 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                        Catatan editing: <span x-text="stage.editing_note"></span>
                                    </p>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Vertical Captions: TikTok di atas, Instagram di bawah --}}
                    <div class="space-y-4 border-t pt-4" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                        <h3 class="text-sm font-semibold">Caption publikasi Video</h3>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption TikTok</p>
                            <p class="mt-1.5 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_tiktok || 'Belum diisi.'"></p>
                        </div>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption Instagram</p>
                            <p class="mt-1.5 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Carousel --}}
                <section
                    x-show="selectedContent.type === 'Carousel'"
                    class="space-y-5 rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <div>
                        <h2 class="text-sm font-semibold">Tema Carousel</h2>
                        <p class="mt-1.5 text-sm" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.sheet?.theme || 'Belum ada tema.'"></p>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                        <h3 class="mb-3 text-sm font-semibold">Daftar Slide Carousel</h3>
                        <div class="space-y-3">
                            <template x-for="(slide, idx) in (selectedContent.sheet?.slides ?? [])" :key="slide.id ?? idx">
                                <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                                    <p class="text-xs font-semibold" x-text="(idx + 1) + '. ' + slide.label"></p>
                                    <p class="mt-1.5 text-sm" x-text="slide.text || '-'"></p>
                                    <p x-show="slide.visual_note" class="mt-2 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                        Arahan visual: <span x-text="slide.visual_note"></span>
                                    </p>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                        <h3 class="mb-2 text-sm font-semibold">Caption Instagram</h3>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Singlepost --}}
                <section
                    x-show="selectedContent.type === 'Singlepost'"
                    class="space-y-4 rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
                >
                    <h2 class="text-sm font-semibold">Brief Singlepost</h2>
                    <div class="grid grid-cols-1 gap-3.5">
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Sumber / Referensi</p>
                            <p class="mt-1 text-sm" x-text="selectedContent.sheet?.reference || '-'"></p>
                        </div>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Judul / Hook visual</p>
                            <p class="mt-1 text-sm font-medium" x-text="selectedContent.sheet?.visual_hook || '-'"></p>
                        </div>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Arahan Image</p>
                            <p class="mt-1 text-sm" x-text="selectedContent.sheet?.image_direction || '-'"></p>
                        </div>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Isi &amp; CTA</p>
                            <p class="mt-1 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.body_cta || '-'"></p>
                        </div>
                        <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption Instagram</p>
                            <p class="mt-1 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Right Rail: Resume Konten + Riwayat Konten --}}
            <aside
                class="rounded-2xl border p-5 lg:sticky lg:top-6"
                :class="darkMode ? 'border-[#25303D] bg-[#141B23]' : 'border-[#E2E8F0] bg-white'"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                        :class="selectedContent.type === 'Video'
                            ? (darkMode ? 'bg-[#17293D] text-[#60A5FA]' : 'bg-[#EFF6FF] text-[#2563EB]')
                            : selectedContent.type === 'Carousel'
                                ? (darkMode ? 'bg-[#261E3B] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#7C3AED]')
                                : (darkMode ? 'bg-[#122D2B] text-[#5EEAD4]' : 'bg-[#F0FDFA] text-[#3D5A80]')"
                    >
                        <svg x-show="selectedContent.type === 'Video'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                        <svg x-show="selectedContent.type === 'Carousel'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                        <svg x-show="selectedContent.type === 'Singlepost'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold leading-tight">Resume konten</p>
                        <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="selectedContent.code + ' · ' + selectedContent.type"></p>
                    </div>
                </div>

                <dl class="mt-4 space-y-2.5 border-y py-3.5 text-xs" :class="darkMode ? 'border-[#25303D]' : 'border-[#EEF2F6]'">
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Apps</dt>
                        <dd class="font-medium" x-text="optionLabel('apps', selectedContent.app)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Prioritas</dt>
                        <dd class="font-medium" x-text="optionLabel('priorities', selectedContent.priority)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Deadline</dt>
                        <dd class="text-right font-medium" x-text="readableDate(selectedContent.upload_date)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Editor</dt>
                        <dd class="text-right font-medium" x-text="editorObj(selectedContent.editor_account_id)?.name ?? 'Belum ditugaskan'"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Divisi</dt>
                        <dd class="text-right font-medium" x-text="editorObj(selectedContent.editor_account_id)?.division_name ?? 'Belum ada divisi'"></dd>
                    </div>
                    <div x-show="selectedContent.type === 'Video'" class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Talent</dt>
                        <dd class="font-medium" x-text="optionLabel('talents', selectedContent.talent_name, 'Belum dipilih')"></dd>
                    </div>
                    <div x-show="selectedContent.notes" class="pt-1">
                        <dt class="mb-1" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Catatan</dt>
                        <dd class="leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.notes"></dd>
                    </div>
                </dl>

                {{-- Riwayat Konten --}}
                <div class="mt-4">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="text-xs font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                            Riwayat Konten
                        </h3>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]'" x-text="(selectedContent.events?.length ?? 0) + ' aktivitas'"></span>
                    </div>

                    <template x-if="!selectedContent.events || selectedContent.events.length === 0">
                        <p class="rounded-xl border p-3 text-xs" :class="darkMode ? 'border-[#25303D] bg-[#0F141A] text-[#94A3B8]' : 'border-[#EEF2F6] bg-[#FAFBFD] text-[#64748B]'">
                            Belum ada catatan perubahan untuk konten ini.
                        </p>
                    </template>

                    <ol x-show="selectedContent.events && selectedContent.events.length > 0" class="space-y-3">
                        <template x-for="ev in (selectedContent.events ?? [])" :key="ev.id">
                            <li class="rounded-xl border p-3 text-xs" :class="darkMode ? 'border-[#25303D] bg-[#0F141A]' : 'border-[#EEF2F6] bg-[#FAFBFD]'">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold" x-text="ev.field === 'upload_date' ? 'Perubahan Deadline' : ev.field === 'creative_status' ? 'Status Produksi' : ev.field"></span>
                                    <span class="text-[10px]" :class="darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]'" x-text="ev.at"></span>
                                </div>
                                <p class="mt-1" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                    <span x-text="ev.from_value ? ev.from_value : 'Kosong'"></span>
                                    <span class="mx-1 opacity-60">-&gt;</span>
                                    <span class="font-medium" x-text="ev.to_value"></span>
                                </p>
                                <p x-show="ev.reason" class="mt-1.5 rounded-md px-2 py-1 text-[11px]" :class="darkMode ? 'bg-[#141B23] text-[#CBD5E1]' : 'bg-white text-[#475569]'">
                                    Alasan: <span x-text="ev.reason"></span>
                                </p>
                                <p class="mt-1.5 text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                    <span x-text="ev.actor_name"></span>
                                    <span x-show="ev.actor_active === false" class="ml-1 text-[#DC2626]">· Nonaktif</span>
                                </p>
                            </li>
                        </template>
                    </ol>
                </div>
            </aside>
        </div>
    </div>
</template>
