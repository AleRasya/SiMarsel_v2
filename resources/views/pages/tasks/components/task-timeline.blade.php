{{-- Timeline (TASK-10): jadwal bersama lintas divisi, hanya baca (tanpa drag-and-drop). --}}
<section x-data="taskTimeline" class="{{ $card }} min-w-0 p-4 sm:p-5" aria-labelledby="timeline-title">
    <h2 id="timeline-title" class="sr-only">Linimasa</h2>
    {{-- Divisi linimasa ada dan rentang (1/2 Minggu) ada di bar filter di atas; di sini hanya navigasi periode. --}}
    <div class="flex flex-wrap items-center gap-2">
        <p class="ml-1 text-sm text-muted"><span class="font-semibold text-ink" x-text="periodLabel"></span> · <span x-text="timelineScopeLabel"></span></p>
        <div class="ml-auto flex items-center gap-2">
            <button type="button" class="{{ $button }} px-2.5" @click="shift(-1)" aria-label="Periode sebelumnya"><x-icon name="chevron-left" /></button>
            <button type="button" class="{{ $button }}" @click="goToday()">Minggu Ini</button>
            <button type="button" class="{{ $button }} px-2.5" @click="shift(1)" aria-label="Periode berikutnya"><x-icon name="chevron-right" /></button>
        </div>
    </div>

    <p class="mt-3 text-xs text-muted xl:hidden" data-scroll-hint>Geser ke samping untuk melihat seluruh hari.</p>
    <div class="mt-2 overflow-x-auto xl:mt-4">
        <div class="min-w-[760px]">
            {{-- Kepala tanggal --}}
            <div class="grid grid-cols-[220px_1fr] border-b border-line pb-2">
                <span class="text-xs font-semibold text-label">Kegiatan / Tugas</span>
                <div class="grid" :style="`grid-template-columns: repeat(${length}, minmax(0, 1fr))`">
                    <template x-for="day in days" :key="day.iso">
                        <span class="text-center text-[11px] font-semibold" :class="day.today ? 'text-primary' : (day.weekend ? 'text-label' : 'text-muted')" x-text="day.label"></span>
                    </template>
                </div>
            </div>

            <div x-show="state === 'ready' && rows.length" x-cloak class="divide-y divide-line">
                <template x-for="item in rows" :key="`${item.type}-${item.id}`">
                    <div class="grid grid-cols-[220px_1fr] items-center py-2">
                        <div class="min-w-0 pr-3">
                            <p class="truncate text-sm font-semibold text-ink" x-text="item.title"></p>
                            <p class="truncate text-xs text-muted">
                                <span x-text="item.division?.name ?? 'Lintas divisi'"></span>
                                <span x-show="item.type === 'event'" x-text="item.target_divisions?.length ? ` · Agenda internal ${item.target_divisions.map(({ name }) => name).join(', ')}` : ' · Agenda bersama'"></span>
                                <span x-show="item.type === 'task' && item.end_date" :class="item.overdue && 'font-semibold text-red-700'" x-text="` · Deadline ${formatDate(item.end_date)}`"></span>
                            </p>
                        </div>
                        <div class="relative h-8">
                            <div class="absolute inset-0 grid" :style="`grid-template-columns: repeat(${length}, minmax(0, 1fr))`" aria-hidden="true">
                                <template x-for="day in days" :key="day.iso">
                                    <span class="border-l border-line/70" :class="day.today && 'bg-primary-soft'"></span>
                                </template>
                            </div>
                            <button
                                type="button"
                                class="absolute top-1 bottom-1 flex min-w-0 items-center gap-1.5 rounded-md px-2 text-left text-[11px] font-semibold text-white shadow-xs focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary"
                                :class="item.type === 'event' ? 'bg-navy' : (item.overdue ? 'bg-red-600' : (item.status === 'done' ? 'bg-slate-500' : 'bg-primary'))"
                                :style="`left: ${item.left}; width: ${item.width}`"
                                :title="`${item.title} · ${formatDate(item.start_date)} – ${formatDate(item.end_date)}`"
                                @click="select(item)"
                            >
                                <span x-show="item.status" class="size-1.5 shrink-0 rounded-full bg-white/80" aria-hidden="true"></span>
                                <span class="truncate" x-text="item.status ? statusOf(item.status).label : 'Agenda'"></span>
                                <span x-show="item.overdue" class="shrink-0 font-bold">· Terlambat</span>
                                <span x-show="item.partial" class="shrink-0 opacity-80">· 1 hari</span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div x-show="state === 'loading'" class="mt-3 flex animate-pulse flex-col gap-2" aria-label="Mengambil jadwal">
        @foreach (range(1, 4) as $row)
            <div class="h-9 rounded-lg bg-soft"></div>
        @endforeach
    </div>

    <div x-show="state === 'unavailable'" x-cloak class="mt-3">
        @include('pages.tasks.components.pending', ['text' => 'Jadwal tugas dan agenda bersama lintas divisi akan tampil setelah fitur Timeline aktif.'])
    </div>

    <x-failure-notice id="schedule" error="state === 'error' ? message : ''" retry="loadPeriod()" show="state === 'error'" class="mt-3" />

    <p x-show="state === 'ready' && !rows.length" x-cloak class="mt-3 rounded-lg border border-dashed border-line bg-soft px-4 py-8 text-center text-sm text-muted">
        Tidak ada jadwal pada periode ini.
    </p>

    <div x-show="state === 'ready'" x-cloak class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-primary"></span> Aktif</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-red-600"></span> Terlambat</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-slate-500"></span> Selesai</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-navy"></span> Agenda</span>
        <span class="text-label" title="&quot;1 hari&quot; berarti tugas hanya memiliki tanggal mulai atau deadline."><span class="max-sm:hidden">· </span>1 hari = satu tanggal saja</span>
        <span x-show="undatedCount" x-text="`${undatedCount} item tanpa tanggal tidak ditampilkan.`"></span>
    </div>
</section>
