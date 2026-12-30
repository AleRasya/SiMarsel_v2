{{-- Ringkasan TASK-09: empat metrik utama, jumlah tiap status, dan informasi tambahan. Berada di atas semua
     tampilan sehingga tetap terlihat di Papan, Tabel, Linimasa, dan Kalender.
     Angka dari GET /api/tasks/monitoring (scope=tasklist) dengan cakupan dan filter yang sama dengan Papan/Tabel;
     selama dimuat atau gagal, angka tampil "-". --}}
@php
    $primary = [
        ['key' => 'total_tasks', 'label' => 'Total Tugas', 'hint' => 'Semua tugas dalam cakupan & filter', 'tone' => 'text-ink'],
        ['key' => 'on_process', 'label' => 'Sedang Berjalan', 'hint' => 'Tugas berstatus On Process', 'tone' => 'text-amber-700'],
        ['key' => 'overdue', 'label' => 'Terlambat', 'hint' => 'Tugas aktif yang melewati deadline', 'tone' => 'text-red-700'],
        ['key' => 'due_today', 'label' => 'Deadline hari ini', 'hint' => 'Tugas aktif dengan deadline hari ini', 'tone' => 'text-sky-700'],
    ];
@endphp

<section class="mt-5" aria-labelledby="task-summary-title">
    <h2 id="task-summary-title" class="sr-only">Ringkasan Tugas</h2>

    <x-failure-notice id="summary" error="summaryState === 'error' ? summaryError : ''" retry="loadSummary()" show="summaryState === 'error'" />

    <dl x-show="summaryState !== 'error'" class="grid grid-cols-2 gap-3 lg:grid-cols-4" :aria-busy="summaryState === 'loading'">
        @foreach ($primary as $metric)
            <div class="{{ $card }} flex min-w-0 flex-col px-4 py-3.5 sm:px-5" data-metric="{{ $metric['key'] }}" title="{{ $metric['hint'] }}">
                <dt class="truncate text-sm text-muted">{{ $metric['label'] }}</dt>
                <dd class="mt-1 text-3xl font-bold tabular-nums {{ $metric['tone'] }}" aria-live="polite"
                    :class="summaryState === 'loading' && 'animate-pulse text-label!'"
                    x-text="metric('{{ $metric['key'] }}')">-</dd>
                @if ($metric['key'] === 'total_tasks')
                    <dd class="mt-0.5 text-xs text-muted"><span class="font-semibold text-ink tabular-nums" x-text="completionRateText">-</span> selesai</dd>
                @endif
            </div>
        @endforeach
    </dl>

</section>
