{{-- Penanda diskusi dan riwayat pada kartu/baris tugas: angka teks kecil, tanpa warna, agar pengguna tahu ada isi di panel Detail. --}}
<span class="inline-flex shrink-0 items-center gap-2.5 text-muted tabular-nums" x-show="task.comment_count > 0 || task.activity_count > 1">
    <span x-show="task.comment_count > 0" class="inline-flex items-center gap-1" :title="`${task.comment_count} komentar di Diskusi`">
        <x-icon name="chat" class="size-3.5" /><span x-text="task.comment_count"></span><span class="sr-only">komentar</span>
    </span>
    <span x-show="task.activity_count > 1" class="inline-flex items-center gap-1" :title="`${task.activity_count} aktivitas di Histori`">
        <x-icon name="history" class="size-3.5" /><span x-text="task.activity_count"></span><span class="sr-only">aktivitas</span>
    </span>
</span>
