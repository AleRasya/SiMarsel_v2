{{--
    Satu-satunya cangkang pop up (modal) di SiMarsel. Panduan lengkap: docs/popup-ui.md

    <x-popup id="delete-division" show="modal === 'delete'" close="closeModal()" variant="danger" alert size="md">
        <x-slot:title>Hapus divisi <span x-text="name"></span>?</x-slot:title>
        <x-slot:description>Tindakan ini tidak bisa dibatalkan.</x-slot:description>
        ...isi...
        <x-popup.footer>
            <x-popup.button data-dialog-initial @click="closeModal()">Batal</x-popup.button>
            <x-popup.button variant="danger" @click="confirm()">Ya, hapus</x-popup.button>
        </x-popup.footer>
    </x-popup>

    Id judul = "{id}-title", id deskripsi = "{id}-desc". Atribut lain (x-data, @event.window, data-*) diteruskan ke elemen terluar.
    Warna hanya memakai token, jadi mode gelap otomatis ikut.
--}}
@props([
    'id',
    'show',
    'close' => 'closeModal()',
    'busy' => 'false',
    'variant' => null,
    'alert' => false,
    'size' => 'md',
    'describedby' => null,
    'z' => 'z-50',
])
@php
    $sizes = [
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'lg' => 'max-w-lg',
        '2xl' => 'max-w-2xl',
        '3xl' => 'max-w-3xl',
        '6xl' => 'max-w-6xl',
    ];
    $icons = [
        'danger' => ['alert', 'text-red-600'],
        'warning' => ['alert', 'text-amber-700'],
        'info' => ['info', 'text-primary'],
        'success' => ['check-circle', 'text-emerald-700'],
    ];
    $icon = $variant ? ($icons[$variant] ?? null) : null;
    $describedby ??= isset($description) ? $id.'-desc' : null;
@endphp

<div
    x-show="{!! $show !!}"
    x-dialog="{!! $show !!}"
    x-cloak
    {{ $attributes->class(['fixed inset-0 flex items-center justify-center p-4', $z]) }}
    role="{{ $alert ? 'alertdialog' : 'dialog' }}"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    @if ($describedby) aria-describedby="{{ $describedby }}" @endif
    @keydown.escape.window="if (({!! $show !!}) && !({!! $busy !!})) { {!! $close !!} }"
>
    <div x-show="{!! $show !!}" x-transition.opacity class="absolute inset-0 bg-slate-900/50 motion-reduce:transition-none!" @click="if (!({!! $busy !!})) { {!! $close !!} }"></div>

    <div
        x-show="{!! $show !!}"
        x-transition
        class="relative flex max-h-[calc(100dvh-2rem)] w-full {{ $sizes[$size] ?? $sizes['md'] }} flex-col rounded-panel border border-line bg-surface shadow-lg motion-reduce:transition-none! motion-reduce:transform-none!"
    >
        <div class="relative min-h-0 flex-1 overflow-y-auto overflow-x-hidden p-5 sm:p-6">
            <button
                type="button"
                class="absolute top-3 right-3 z-10 inline-flex size-8 max-sm:size-11 items-center justify-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
                aria-label="Tutup"
                :disabled="{!! $busy !!}"
                @click="{!! $close !!}"
            >
                <x-icon name="close" class="size-4" aria-hidden="true" />
            </button>

            @if ($icon)
                <x-icon :name="$icon[0]" class="mx-auto size-11 {{ $icon[1] }}" aria-hidden="true" />
                <h2 id="{{ $id }}-title" class="mx-auto mt-4 max-w-xs text-center text-lg font-semibold text-navy wrap-anywhere">{{ $title }}</h2>
                @isset($description)
                    <div id="{{ $id }}-desc" class="mt-6 text-sm text-ink">{{ $description }}</div>
                @endisset
            @else
                <h2 id="{{ $id }}-title" class="pr-8 max-sm:pr-10 text-xl font-semibold text-navy wrap-anywhere">{{ $title }}</h2>
                @isset($description)
                    <div id="{{ $id }}-desc" class="mt-1 text-sm text-muted">{{ $description }}</div>
                @endisset
            @endif

            {{ $slot }}
        </div>

        @isset($footer)
            <div class="shrink-0 border-t border-line p-5 sm:px-6">{{ $footer }}</div>
        @endisset
    </div>
</div>
