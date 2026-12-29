{{--
    Satu pesan gagal untuk satu bagian halaman: teks + tombol Coba Lagi di tempat yang sama.
    `error` = ekspresi Alpine (teks atau true), `retry` = fungsi pemuat ulang, `show` = syarat tambahan (mis. tidak sedang loading).
    Ikut digabung ke banner halaman lewat resources/js/failures.js.
--}}
@props(['id', 'error', 'retry', 'show' => 'true', 'message' => null])

<div
    x-failure="{ id: '{{ $id }}', error: {{ $error }}, retry: () => {{ $retry }} }"
    x-show="({{ $show }}) && $store.failures.visible({{ $error }}, $el)"
    x-cloak
    {{ $attributes->merge(['class' => 'flex flex-col gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between']) }}
    role="alert"
>
    <p class="text-sm text-red-700" x-text="{{ $message ?? $error }}"></p>
    <x-retry-button class="self-start sm:self-auto" @click="{{ $retry }}" />
</div>
