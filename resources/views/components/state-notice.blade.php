{{--
    Satu bentuk pesan kondisi untuk semua modul: ikon + pesan + tindakan, di bagian yang terdampak.
    tone="error"  : gagal memuat. Tombol mengikuti pesan: Coba Lagi (gagal umum), Login (sesi berakhir), tanpa tombol (akses ditolak).
    tone="empty"  : request berhasil tapi hasilnya kosong; tanpa tombol.
    tone="warning": kondisi yang perlu diperhatikan tapi bukan request gagal (mis. proses Markaz berhenti); tanpa tombol.
    Props: `message` = ekspresi Alpine, `show` = syarat tampil, `retry` = fungsi pemuat ulang (hanya request yang gagal).
    Ikut digabung ke banner halaman lewat resources/js/failures.js dan empties.js.
--}}
@props(['tone' => 'error', 'show' => 'true', 'message', 'retry' => null, 'retryWhen' => null, 'loginWhen' => null])

@php
    $isError = $tone === 'error';
    $isWarning = $tone === 'warning';
@endphp
<div
    x-show="{{ $show }}"
    x-cloak
    role="{{ $isError || $isWarning ? 'alert' : 'status' }}"
    {{ $attributes->class([
        'flex flex-col gap-3 rounded-lg border px-4 py-3 sm:flex-row sm:items-center sm:justify-between',
        'border-red-200 bg-red-50 text-red-700' => $isError,
        'border-amber-200 bg-amber-50 text-amber-800' => $isWarning,
        'border-line bg-soft text-muted' => ! $isError && ! $isWarning,
    ]) }}
>
    <div class="flex min-w-0 items-start gap-2.5">
        <x-icon :name="$isError || $isWarning ? 'alert' : 'search'" class="mt-0.5 size-4 shrink-0" />
        <p class="text-sm" x-text="{{ $message }}"></p>
    </div>
    @if ($retry)
        <x-retry-button x-show="{{ $retryWhen ?? '$store.failures.retryable('.$message.')' }}" class="self-start sm:self-auto" @click="{{ $retry }}" />
        <x-login-link x-show="{{ $loginWhen ?? '$store.failures.isSession('.$message.')' }}" class="self-start sm:self-auto" />
    @endif
</div>
