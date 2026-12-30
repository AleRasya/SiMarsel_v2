{{--
    Dashboard panel container. The content and its data belong to the feature tickets (SAV-21/24/27/30);
    they switch `state` between pending, loading, empty, error and ready and fill [data-panel-content].
    Variables: $key, $title, $alpine (optional Alpine component with `state`), $header and $content
    (optional views for the header controls and the ready content), $emptyTitle, $emptyText (optional), $flat (optional: tiles sit directly in the card).
--}}
<section
    x-data="{{ $alpine ?? "{ state: 'pending', errorMessage: '' }" }}"
    data-panel="{{ $key }}"
    aria-labelledby="panel-{{ $key }}-title"
    class="min-w-0 rounded-xl border border-tile-line p-4 sm:p-5"
    :class="darkMode ? 'bg-[#18212B]' : 'bg-[#F0F4F8]'"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2
            id="panel-{{ $key }}-title"
            class="text-[17px] leading-6 font-bold"
            :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
        >{{ $title }}</h2>
        @isset($header)
            @include($header)
        @endisset
    </div>

    <div
        @if (empty($flat))
            class="mt-4 min-w-0 rounded-xl border border-tile-line"
            :class="darkMode ? 'bg-[#0E141B]' : 'bg-[#D9E3EE]'"
        @else
            class="mt-3 min-w-0"
        @endif
        aria-live="polite"
        :aria-busy="state === 'loading'"
    >
        <p
            x-show="state === 'pending'"
            class="grid min-h-40 place-items-center px-4 py-8 text-center text-sm"
            :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
        >
            Bagian ini sedang disiapkan.
        </p>

        <div x-show="state === 'loading'" x-cloak class="space-y-4 p-5" aria-label="Mengambil {{ $title }}">
            @foreach ([['w-2/5', 'w-3/5'], ['w-1/3', 'w-1/2'], ['w-2/5', 'w-2/3']] as [$head, $line])
                <div class="space-y-2">
                    <span class="block h-3 rounded bg-tile-line {{ $head }}"></span>
                    <span class="block h-2.5 rounded bg-tile {{ $line }}"></span>
                </div>
            @endforeach
        </div>

        <div x-show="state === 'empty'" x-cloak class="grid min-h-40 place-items-center px-4 py-8 text-center">
            <div>
                <p class="text-sm font-bold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">{{ $emptyTitle ?? 'Belum ada data untuk filter ini.' }}</p>
                <p class="mt-1 text-[13px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">{{ $emptyText ?? 'Ubah filter tipe, Apps, atau rentang tanggal.' }}</p>
            </div>
        </div>

        <div x-failure="{ id: @js($key), error: state === 'error' ? errorMessage : '', retry: () => $dispatch('creativedesk-retry', { panel: @js($key) }) }" x-show="state === 'error' && $store.failures.visible(errorMessage, $el)" x-cloak class="grid min-h-40 place-items-center px-4 py-8 text-center" role="alert">
            <div class="flex flex-col items-center gap-2">
                <x-icon name="alert" class="size-5" ::class="darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]'" />
                {{-- Hanya penyebab gagal; judul kartu tidak diulang. 401 dan 403 tidak bisa dicoba ulang. --}}
                <p
                    x-show="typeof errorMessage === 'string' && errorMessage"
                    class="max-w-md text-sm font-bold"
                    :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
                    x-text="typeof errorMessage === 'string' ? errorMessage : ''"
                ></p>
                <button
                    x-show="!['session', 'forbidden'].includes(error?.kind)"
                    type="button"
                    class="mt-1 inline-flex h-9 items-center rounded-lg border border-tile-line px-4 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2"
                    :class="darkMode
                        ? 'bg-[#18212B] text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]'
                        : 'bg-white text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                    @click="$dispatch('creativedesk-retry', { panel: @js($key) })"
                >
                    Coba Lagi
                </button>
                <a
                    x-show="error?.kind === 'session'"
                    href="{{ route('login') }}"
                    class="mt-1 inline-flex h-9 items-center rounded-lg border border-tile-line px-4 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2"
                    :class="darkMode
                        ? 'bg-[#18212B] text-[#E8EDF2] hover:bg-[#1E2A38] focus-visible:outline-[#8FB0D6]'
                        : 'bg-white text-[#17212B] hover:bg-[#F0F4F8] focus-visible:outline-[#3D5A80]'"
                >
                    Login
                </a>
            </div>
        </div>

        <div x-show="state === 'ready'" x-cloak data-panel-content="{{ $key }}" class="min-w-0">
            @isset($content)
                @include($content)
            @endisset
        </div>
    </div>
</section>
