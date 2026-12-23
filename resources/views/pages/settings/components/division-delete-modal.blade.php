<div
    x-show="modal === 'delete'"
    x-dialog="modal === 'delete'"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="delete-division-title"
    aria-describedby="delete-division-identity delete-division-desc delete-division-impact delete-division-trashed"
    @keydown.escape.window="modal === 'delete' && closeModal()"
>
    <div x-show="modal === 'delete'" x-transition.opacity class="absolute inset-0 bg-slate-900/50 motion-reduce:transition-none!" @click="closeModal()"></div>

    <div
        x-show="modal === 'delete'"
        x-transition
        class="relative max-h-[calc(100dvh-2rem)] w-full overflow-y-auto max-w-md rounded-panel border border-line bg-surface p-5 shadow-lg sm:p-6 motion-reduce:transition-none! motion-reduce:transform-none!"
    >
        <button type="button" class="absolute right-3 top-3 inline-flex size-8 items-center justify-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50" aria-label="Tutup" :disabled="saving" @click="closeModal()">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <svg class="mx-auto size-11 text-[#EF4444]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9L2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9.5v4M12 17h.01"/></svg>
        <h2 id="delete-division-title" class="mx-auto mt-4 max-w-xs text-center text-lg font-semibold text-navy wrap-anywhere">Hapus divisi <span id="delete-division-identity" x-text="deletingDivision?.name"></span>?</h2>
        <p id="delete-division-desc" class="mt-6 text-sm text-ink">Tindakan ini tidak bisa dibatalkan.</p>

        <ul class="mt-2 space-y-2 rounded-lg border border-line bg-soft px-4 py-3 text-sm" x-show="deletingDivision?.accounts_count || deletingDivision?.trashed_tasks_count" x-cloak>
            <li id="delete-division-impact" x-show="deletingDivision?.accounts_count" x-cloak class="font-medium text-[#B91C1C]"
                x-text="'Masih ada ' + deletingDivision?.accounts_count + ' akun di divisi ini. Pindahkan dulu.'"></li>
            <li id="delete-division-trashed" x-show="deletingDivision?.trashed_tasks_count" x-cloak class="text-ink"
                x-text="deletingDivision?.trashed_tasks_count + ' tugas yang sudah dihapus ikut terhapus permanen, beserta riwayat dan filenya.'"></li>
        </ul>

        <p role="alert" x-show="formError" x-text="formError" class="mt-4 text-xs text-[#B91C1C]"></p>

        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <button type="button" data-dialog-initial class="inline-flex h-10 items-center justify-center rounded-lg border border-line bg-surface px-4 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50" :disabled="saving" @click="closeModal()">Batal</button>
            <button type="button" class="inline-flex h-10 items-center justify-center rounded-lg bg-[#EF4444] px-4 text-sm font-semibold text-white hover:bg-[#DC2626] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#EF4444] disabled:cursor-not-allowed disabled:opacity-50" :disabled="saving || deletingDivision?.accounts_count > 0" @click="confirmDelete()" x-text="saving ? 'Menghapus…' : 'Ya, hapus divisi'"></button>
        </div>
    </div>
</div>
