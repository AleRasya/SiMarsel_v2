{{--
    Satu pesan gagal untuk satu bagian halaman (bentuknya x-state-notice). `error` = ekspresi Alpine (teks atau true),
    `retry` = fungsi pemuat ulang, `show` = syarat tambahan, `message` = teks yang ditampilkan bila beda dari `error`.
--}}
@props(['id', 'error', 'retry', 'show' => 'true', 'message' => null])

<x-state-notice
    x-failure="{ id: '{{ $id }}', error: {{ $error }}, retry: () => {{ $retry }} }"
    :show="'('.$show.') && $store.failures.visible('.$error.', $el)'"
    :message="$message ?? $error"
    :retry="$retry"
    {{ $attributes }}
/>
