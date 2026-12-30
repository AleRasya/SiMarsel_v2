{{-- Board Kanban (TASK-01 A) dengan drag-and-drop sesuai transition matrix (TASK-05 D). --}}
<section class="{{ $card }} min-w-0 p-3 sm:p-4" aria-label="Papan tugas">
    <div class="relative" :aria-busy="loading.toString()">
        <div x-show="status === 'ready' && !emptyKind" x-cloak>
            <div class="-mx-1 grid grid-flow-col auto-cols-[minmax(240px,1fr)] gap-3 overflow-x-auto px-1 pb-2">
                <template x-for="column in statuses" :key="column.key">
                    <div
                        class="relative flex min-h-64 flex-col rounded-panel border-2 bg-soft p-2.5 transition-colors"
                        :class="{
                            'border-transparent': !dropState(column.key),
                            'border-primary bg-primary-soft': dropState(column.key) === 'allowed' && dropTarget === column.key,
                            'border-dashed border-primary/50': dropState(column.key) === 'allowed' && dropTarget !== column.key,
                            'border-transparent opacity-60': dropState(column.key) === 'denied',
                        }"
                        @dragover="dragOver($event, column.key)"
                        @dragleave.self="dropTarget = null"
                        @drop.prevent="drop(column.key)"
                        :aria-label="`Kolom ${column.label}`"
                    >
                        <div class="flex items-center justify-between px-1 pb-2">
                            <span class="inline-flex items-center gap-2 text-sm font-semibold text-ink">
                                <span class="size-2 rounded-full" :class="column.dot" aria-hidden="true"></span>
                                <span x-text="column.label"></span>
                            </span>
                            <span class="rounded-md bg-primary-soft px-2 py-0.5 text-xs font-semibold text-primary-hover tabular-nums" x-text="tasksIn(column.key).length"></span>
                        </div>

                        {{-- Alasan kolom tidak menerima kartu yang sedang diseret --}}
                        <p x-show="dropState(column.key) === 'denied' && dropTarget === column.key" x-cloak
                            class="mb-2 rounded-lg border border-red-200 bg-red-50 px-2.5 py-2 text-xs text-red-700" role="status" x-text="dropReason(column.key)"></p>

                        <div class="flex flex-1 flex-col gap-2">
                            <template x-for="task in tasksIn(column.key)" :key="task.id">
                                <article
                                    class="relative rounded-lg border bg-white p-3 shadow-xs transition hover:border-primary/40 hover:shadow-sm" :title="`${task.division?.name ?? 'Tanpa divisi'}`"
                                    :class="{
                                        'border-line': highlightId !== task.id,
                                        'border-primary ring-2 ring-primary/30': highlightId === task.id,
                                        'opacity-50': draggingId === task.id || movingId === task.id,
                                        'cursor-grab active:cursor-grabbing': canDrag(task),
                                    }"
                                    :data-task-card="task.id"
                                    :draggable="canDrag(task).toString()"
                                    @dragstart="dragStart($event, task)"
                                    @dragend="dragEnd()"
                                >
                                    <button type="button" class="block w-full text-left focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary" @click="openTask(task)" :title="task.title">
                                        <span class="line-clamp-2 text-sm font-semibold break-words text-ink" x-text="task.title"></span>
                                    </button>
                                    <p class="mt-0.5 flex min-w-0 items-center justify-between gap-2 text-[11px] text-label">
                                        <span class="truncate" x-text="task.division?.name ?? 'Tanpa divisi'" :title="task.division?.name"></span>
                                        <span x-show="isReadOnly(task)" class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700" data-read-only>Hanya lihat</span>
                                    </p>

                                    <div class="mt-2 flex items-center justify-between gap-2 text-xs">
                                        <span x-show="!task.is_summary" class="text-xs font-semibold" :class="priorityOf(task.priority).text" x-text="priorityOf(task.priority).label"></span>
                                        <span x-show="task.deadline" class="inline-flex shrink-0 items-center gap-1" :class="isOverdue(task) ? 'font-semibold text-red-700' : 'text-muted'">
                                            <x-icon name="clock" class="size-3.5" />
                                            <span x-text="formatDate(task.deadline)"></span>
                                            <span x-show="isOverdue(task)" class="sr-only">(terlambat)</span>
                                        </span>
                                        <span x-show="!task.deadline" class="text-[11px] text-label">Tanpa deadline</span>
                                    </div>

                                    <div class="mt-2 flex min-w-0 items-center justify-between gap-2 text-xs">
                                        <p class="flex min-w-0 items-center gap-1.5" :title="picNames(task)">
                                            <x-icon name="user" class="size-3.5 shrink-0 text-label" />
                                            <span class="truncate" :class="task.pics?.length ? 'text-ink' : 'italic text-muted'" x-text="picNames(task) || 'Belum ada PIC'"></span>
                                        </p>
                                        @include('pages.tasks.components.task-activity-hint')
                                    </div>

                                    <span x-show="movingId === task.id" class="absolute inset-0 grid place-items-center rounded-lg bg-white/70 text-xs font-semibold text-muted">Menyimpan…</span>
                                </article>
                            </template>

                            <p x-show="!tasksIn(column.key).length" class="rounded-lg border border-dashed border-line px-3 py-6 text-center text-xs text-label">Tidak ada tugas</p>
                        </div>
                    </div>
                </template>
            </div>
            <p class="sr-only">Seret kartu ke kolom lain untuk mengubah status. Hanya kolom dengan perpindahan yang sah yang bisa menerima kartu.</p>
        </div>

        <div x-show="loading && status === 'ready'" x-cloak class="absolute inset-0 grid place-items-center rounded-lg bg-surface/70">
            <span class="rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-muted shadow-sm">Mengambil tugas…</span>
        </div>

        @include('pages.tasks.components.list-states', ['skeleton' => 'board'])
    </div>
</section>
