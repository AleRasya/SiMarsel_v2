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
    <template x-if="$store.failures.isSession({{ $error }})">
        <a href="{{ route('login') }}" class="inline-flex h-9 shrink-0 items-center justify-center self-start rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:self-auto">Login</a>
    </template>
    <x-retry-button x-show="!$store.failures.isSession({{ $error }})" class="self-start sm:self-auto" @click="{{ $retry }}" />
</div>
