{{-- Penanda diskusi dan riwayat pada kartu/baris tugas: teks berlabel ("1 komentar", "3 aktivitas") agar jelas tanpa ikon. --}}
<span class="shrink-0 text-[11px] text-muted tabular-nums" x-show="task.comment_count > 0 || task.activity_count > 1"
    x-text="[task.comment_count > 0 && `${task.comment_count} komentar`, task.activity_count > 1 && `${task.activity_count} aktivitas`].filter(Boolean).join(' · ')"></span>
