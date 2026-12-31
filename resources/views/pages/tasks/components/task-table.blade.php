{{-- Table View (TASK-01 B): sumber data dan filter yang sama dengan Board. --}}
@php
    // Urutan kolom sesuai review: Judul | Status | Prioritas | PIC | Deadline | Divisi | Aksi.
    // Lebar kolom tetap (table-fixed) agar sorting/pagination tidak menggeser layout.
    $columns = [
        ['key' => 'title', 'label' => 'Judul Tugas', 'width' => 'w-[19%] max-xl:w-[20%]'],
        ['key' => 'status', 'label' => 'Status', 'width' => 'w-[12%] max-xl:w-[14%]'],
        ['key' => 'priority', 'label' => 'Prioritas', 'width' => 'w-[11%] max-xl:w-[14%]'],
        ['key' => 'pic', 'label' => 'PIC', 'width' => 'w-[13%] max-xl:w-[15%]'],
        ['key' => 'deadline', 'label' => 'Deadline', 'width' => 'w-[16%] max-xl:w-[17%]'],
        ['key' => 'division', 'label' => 'Divisi', 'width' => 'w-[13%] max-xl:hidden'],
    ];
    $pageButton = 'grid h-8 min-w-8 place-items-center rounded-lg border px-2 text-xs font-semibold tabular-nums focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-40';
    $pageIdle = 'border-line bg-white text-ink hover:bg-soft';
    $errorClass = 'mt-1.5 text-xs text-red-600';
@endphp

<section class="{{ $card }} min-w-0 p-4 sm:p-5" aria-label="Tabel tugas">
    <div class="relative" :aria-busy="loading.toString()">
        <div x-show="status === 'ready' && !emptyKind" x-cloak>
            <p x-show="showArchived" class="mb-3 rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status" data-archive-notice>
                <span class="font-semibold text-ink">Arsip.</span> Tugas Done yang sudah diarsipkan. Tugas ini tidak tampil di Papan, Linimasa, Kalender, dan ringkasan.
            </p>

            {{-- Arsip massal: hanya tugas Done aktif yang boleh diarsipkan akun ini (can_archive); semua atau tidak sama sekali. --}}
            <div x-show="selectedIds.length || bulkError" x-cloak class="mb-3 rounded-lg border border-primary/30 bg-primary-soft px-3 py-2" data-bulk-bar>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-ink" aria-live="polite"><span x-text="selectedIds.length"></span> tugas dipilih</p>
                    <div class="flex gap-2">
                        <button type="button" class="{{ $button }}" :disabled="bulkArchiving" @click="selectedIds = []; bulkError = ''">Batal Pilih</button>
                        <button type="button" class="{{ $primaryButton }}" :disabled="bulkArchiving || !selectedIds.length" @click="archiveSelected()" x-text="bulkArchiving ? 'Mengarsipkan…' : 'Arsipkan Terpilih'"></button>
                    </div>
                </div>
                <p x-show="bulkError" x-text="bulkError" class="{{ $errorClass }}" role="alert"></p>
            </div>

            {{-- HP: satu kartu per tugas, tanpa geser ke samping. Tablet ke atas: tabel. --}}
            <ul class="flex flex-col gap-3 md:hidden" aria-label="Daftar tugas" data-task-cards>
                <template x-for="task in pageRows" :key="task.id">
                    <li class="rounded-lg border bg-white p-3 shadow-xs" :class="selectedIds.includes(task.id) ? 'border-primary' : 'border-line'">
                        <div class="flex items-start gap-3">
                            <input x-show="!showArchived && selectable(task)" type="checkbox" class="mt-0.5 size-5 shrink-0 rounded border-line accent-primary" :aria-label="`Pilih tugas ${task.title}`"
                                :checked="selectedIds.includes(task.id)" @change="toggleSelect(task)">
                            <div class="min-w-0 flex-1">
                                <button x-show="canOpen(task)" type="button" class="text-left text-sm font-semibold break-words text-ink focus-visible:outline-2 focus-visible:outline-primary" @click="openTask(task)" x-text="task.title"></button>
                                <span x-show="!canOpen(task)" class="text-sm font-semibold break-words text-ink" x-text="task.title"></span>
                                <p class="mt-0.5 flex flex-wrap items-center justify-between gap-x-3 text-[11px] text-muted">
                                    <span x-text="task.division?.name ?? ''"></span>
                                    @include('pages.tasks.components.task-activity-hint')
                                </p>
                                <span x-show="task.archived_at" class="mt-1 inline-block text-[11px] font-semibold text-muted" x-text="`Diarsipkan ${formatDate(task.archived_at)}`"></span>
                            </div>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                            <div><dt class="text-muted">Status</dt><dd class="mt-0.5 inline-flex items-center gap-2 text-sm text-ink"><span class="size-2 shrink-0 rounded-full" :class="statusOf(task.status).dot" aria-hidden="true"></span><span x-text="statusOf(task.status).label"></span></dd></div>
                            <div><dt class="text-muted">Prioritas</dt><dd class="mt-0.5 text-sm font-semibold" :class="priorityOf(task.priority).text" x-text="priorityOf(task.priority).label"></dd></div>
                            <div class="min-w-0"><dt class="text-muted">PIC</dt><dd class="mt-0.5 truncate text-sm" :class="task.pics?.length ? 'text-ink' : 'text-muted'" x-text="picNames(task) || '-'"></dd></div>
                            <div><dt class="text-muted">Deadline</dt><dd class="mt-0.5 text-sm tabular-nums" :class="isOverdue(task) ? 'font-semibold text-red-700' : 'text-ink'">
                                <span x-show="task.deadline" class="inline-flex items-center gap-1.5"><x-icon name="clock" class="size-3.5 shrink-0" /><span x-text="formatDate(task.deadline)"></span><span x-show="isOverdue(task)" class="sr-only">(terlambat)</span></span>
                                <span x-show="!task.deadline">-</span>
                            </dd></div>
                        </dl>
                        <div class="mt-3 flex gap-2 border-t border-line pt-3">
                            <button x-show="canOpen(task)" type="button" class="{{ $button }} border-primary! bg-primary-soft! text-primary-hover! hover:bg-soft! flex-1" @click="openTask(task)">Detail</button>
                            <button x-show="canEdit(task)" type="button" class="{{ $button }} flex-1" @click="openTask(task, { focus: 'edit' })">Edit</button>
                            <span x-show="!canOpen(task)" class="text-xs text-label">Terbatas</span>
                        </div>
                    </li>
                </template>
            </ul>

            <div class="overflow-hidden rounded-lg border border-line max-md:hidden">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] table-fixed text-left text-sm xl:min-w-[900px]">
                        <thead class="bg-soft text-xs font-semibold text-label">
                            <tr>
                                <th scope="col" class="w-12 py-3 pr-0 pl-4" x-show="!showArchived && selectableRows.length > 0">
                                    <input type="checkbox" class="size-4 rounded border-line accent-primary disabled:opacity-40" aria-label="Pilih semua tugas Done di halaman ini"
                                        :checked="allPageSelected" :disabled="!selectableRows.length" @change="togglePageSelection()">
                                </th>
                                @foreach ($columns as $column)
                                    <th scope="col" class="{{ $column['width'] }} px-4 py-3" :aria-sort="ariaSort('{{ $column['key'] }}')">
                                        <button type="button" class="inline-flex items-center gap-1 whitespace-nowrap hover:text-ink focus-visible:outline-2 focus-visible:outline-primary" @click="sortBy('{{ $column['key'] }}')">
                                            {{ $column['label'] }}
                                            <x-icon name="chevron-down" class="size-3 transition-transform"
                                                ::class="sort.key !== '{{ $column['key'] }}' ? 'opacity-30' : (sort.dir === 'asc' ? 'rotate-180' : '')" />
                                        </button>
                                    </th>
                                @endforeach
                                <th scope="col" class="w-[16%] px-4 py-3 text-center max-xl:w-[20%]">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <template x-for="task in pageRows" :key="task.id">
                                <tr class="align-top hover:bg-soft/60" :class="selectedIds.includes(task.id) && 'bg-primary-soft/50'">
                                    <td class="py-3 pr-0 pl-4" x-show="!showArchived && selectableRows.length > 0">
                                        <input x-show="selectable(task)" type="checkbox" class="size-4 rounded border-line accent-primary" :aria-label="`Pilih tugas ${task.title}`"
                                            :checked="selectedIds.includes(task.id)" @change="toggleSelect(task)">
                                    </td>
                                    <td class="px-4 py-3">
                                        {{-- Judul = jalan ke Detail yang selalu terlihat (tombol Aksi bisa tergeser keluar layar di HP). --}}
                                        <span class="block text-xs">
                                            <button x-show="canOpen(task)" type="button" class="line-clamp-2 text-left text-sm font-semibold break-words text-ink hover:underline focus-visible:outline-2 focus-visible:outline-primary" @click="openTask(task)" :title="task.title" :aria-label="`Buka detail tugas ${task.title}`" x-text="task.title"></button>
                                            <span x-show="!canOpen(task)" class="line-clamp-2 text-sm font-semibold break-words text-ink" x-text="task.title" :title="task.title"></span>
                                            <span class="mt-0.5 block text-[11px] text-muted xl:hidden" x-text="task.division?.name ?? ''"></span>
                                            <span class="mt-0.5 block">@include('pages.tasks.components.task-activity-hint')</span>
                                        </span>
                                        <span x-show="task.archived_at" class="mt-1 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700" x-text="`Diarsipkan ${formatDate(task.archived_at)}`"></span>
                                    </td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center gap-2 whitespace-nowrap text-ink"><span class="size-2 shrink-0 rounded-full" :class="statusOf(task.status).dot" aria-hidden="true"></span><span x-text="statusOf(task.status).label"></span></span></td>
                                    <td class="px-4 py-3"><span class="text-sm font-semibold" :class="priorityOf(task.priority).text" x-text="priorityOf(task.priority).label"></span></td>
                                    <td class="truncate px-4 py-3" :class="task.pics?.length ? 'text-ink' : 'text-muted'" x-text="picNames(task) || '-'" :title="picNames(task) || 'Belum ada PIC'"></td>
                                    <td class="px-4 py-3 tabular-nums" :class="isOverdue(task) ? 'font-semibold text-red-700' : 'text-ink'">
                                        <span x-show="task.deadline" class="inline-flex items-center gap-1.5 whitespace-nowrap"><x-icon name="clock" class="size-3.5 shrink-0" /><span x-text="formatDate(task.deadline)"></span><span x-show="isOverdue(task)" class="sr-only">(terlambat)</span></span>
                                        <span x-show="!task.deadline" class="text-muted">-</span>
                                    </td>
                                    <td class="px-4 py-3 break-words text-ink max-xl:hidden" x-text="task.division?.name ?? '-'"></td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span class="inline-flex items-center justify-center gap-2">
                                            <button x-show="canOpen(task)" type="button" class="inline-flex h-8 items-center justify-center rounded-lg border border-primary bg-primary-soft px-3 text-xs font-semibold text-primary-hover hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" @click="openTask(task)">Detail</button>
                                            <button x-show="canEdit(task)" type="button" class="inline-flex h-8 items-center justify-center rounded-lg border border-line bg-white px-3 text-xs font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" @click="openTask(task, { focus: 'edit' })">Edit</button>
                                            <span x-show="!canOpen(task)" class="text-xs text-label">Terbatas</span>
                                        </span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-muted" aria-live="polite">
                    Menampilkan <span class="font-semibold text-ink" x-text="rangeLabel"></span>
                    dari <span class="font-semibold text-ink" x-text="sortedTasks.length"></span> tugas
                </p>

                <nav x-show="pageCount > 1" class="flex items-center gap-1" aria-label="Navigasi halaman tabel tugas">
                    <button type="button" class="{{ $pageButton }} {{ $pageIdle }}" :disabled="currentPage === 1" @click="goTo(currentPage - 1)" aria-label="Halaman sebelumnya">
                        <x-icon name="chevron-left" />
                    </button>
                    <template x-for="link in pageLinks" :key="link.key">
                        <span class="contents">
                            <span x-show="link.page === null" class="grid size-8 place-items-center text-xs text-label">…</span>
                            <button x-show="link.page !== null" type="button" class="{{ $pageButton }}"
                                :class="link.page === currentPage ? 'border-primary bg-primary text-white' : @js($pageIdle)"
                                :aria-current="link.page === currentPage ? 'page' : null" :aria-label="`Halaman ${link.page}`" @click="goTo(link.page)" x-text="link.page"></button>
                        </span>
                    </template>
                    <button type="button" class="{{ $pageButton }} {{ $pageIdle }}" :disabled="currentPage === pageCount" @click="goTo(currentPage + 1)" aria-label="Halaman berikutnya">
                        <x-icon name="chevron-right" />
                    </button>
                </nav>
            </div>
        </div>

        <div x-show="loading && status === 'ready'" x-cloak class="absolute inset-0 grid place-items-center rounded-lg bg-surface/70">
            <span class="rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-muted shadow-sm">Mengambil tugas…</span>
        </div>

        @include('pages.tasks.components.list-states', ['skeleton' => 'table'])
    </div>
</section>
