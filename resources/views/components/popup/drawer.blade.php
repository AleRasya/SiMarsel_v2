{{--
    Panel samping kanan (drawer) SiMarsel. Pasangan <x-popup> untuk isi panjang. Panduan: docs/popup-ui.md

    <x-popup.drawer id="task-detail" show="detailId !== null" close="closeTask()" size="2xl" x-data="taskDetail">
        <x-slot:title>Detail Tugas</x-slot:title>
        ...isi...
    </x-popup.drawer>

    Id judul = "{id}-title". Atribut lain (x-data, @event.window, data-*) diteruskan ke elemen terluar.
--}}
@props([
    'id',
    'show',
    'close' => 'closeModal()',
    'busy' => 'false',
    'size' => 'lg',
    'z' => 'z-50',
    'escapeStop' => false,
    'closeLabel' => 'Tutup',
    'initialFocus' => true,
    'footerShow' => null,
    'headerClass' => '',
])
@php
    $sizes = ['md' => 'max-w-md', 'lg' => 'max-w-lg', 'xl' => 'max-w-xl', '2xl' => 'max-w-2xl', '3xl' => 'max-w-3xl'];
@endphp

<div
    id="{{ $id }}"
    x-show="{!! $show !!}"
    x-dialog="{!! $show !!}"
    x-cloak
    {{ $attributes->class(['fixed inset-0', $z]) }}
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    @if ($escapeStop)
        @keydown.escape.stop="{!! $close !!}"
    @else
        @keydown.escape.window="if (({!! $show !!}) && !({!! $busy !!})) { {!! $close !!} }"
    @endif
>
    <div x-show="{!! $show !!}" x-transition.opacity class="absolute inset-0 bg-slate-900/50 motion-reduce:transition-none!" @click="if (!({!! $busy !!})) { {!! $close !!} }"></div>

    <div
        x-show="{!! $show !!}"
        x-transition:enter="transition duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        class="absolute inset-y-0 right-0 flex w-full {{ $sizes[$size] ?? $sizes['lg'] }} flex-col border-l border-line bg-surface shadow-lg motion-reduce:transition-none!"
    >
        <header class="flex shrink-0 items-start justify-between gap-4 border-b border-line px-5 py-4 sm:px-6 {{ $headerClass }}">
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" class="text-base font-semibold text-navy">{{ $title }}</h2>
                @isset($subtitle)<p class="mt-0.5 text-sm break-all text-muted">{{ $subtitle }}</p>@endisset
            </div>
            <button
                type="button"
                class="inline-flex size-8 max-sm:size-11 shrink-0 items-center justify-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
                aria-label="{{ $closeLabel }}"
                @if ($initialFocus) data-dialog-initial @endif
                :disabled="{!! $busy !!}"
                @click="{!! $close !!}"
            >
                <x-icon name="close" class="size-4" aria-hidden="true" />
            </button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overflow-x-hidden px-5 py-6 sm:px-6">{{ $slot }}</div>

        @isset($footer)
            <footer @if ($footerShow) x-show="{!! $footerShow !!}" x-cloak @endif class="shrink-0 border-t border-line px-5 py-4 sm:px-6">{{ $footer }}</footer>
        @endisset
    </div>
</div>
