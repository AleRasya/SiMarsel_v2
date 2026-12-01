{{--
    Dashboard panel container. The content and its data belong to the feature tickets (SAV-21/24/27/30);
    they switch `state` between pending, loading, empty, error and ready and fill [data-panel-content].
    Variables: $key, $title, $alpine (optional Alpine component with `state`), $header and $content
    (optional views for the header controls and the ready content), $emptyTitle, $emptyText (optional).
--}}
<section
    x-data="{{ $alpine ?? "{ state: 'pending' }" }}"
    data-panel="{{ $key }}"
    aria-labelledby="panel-{{ $key }}-title"
    class="min-w-0 rounded-2xl bg-cd-section p-4 sm:p-5"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="panel-{{ $key }}-title" class="text-[17px] leading-6 font-bold text-cd-ink">{{ $title }}</h2>
        @isset($header)
            @include($header)
        @endisset
    </div>

    <div class="mt-4 min-w-0 rounded-xl border border-cd-line bg-cd-surface" aria-live="polite" :aria-busy="state === 'loading'">
        <p x-show="state === 'pending'" class="grid min-h-40 place-items-center px-4 py-8 text-center text-sm text-cd-muted">
            Bagian ini sedang disiapkan.
        </p>

        <div x-show="state === 'loading'" x-cloak class="space-y-4 p-5" aria-label="Memuat {{ $title }}">
            @foreach ([['w-2/5', 'w-3/5'], ['w-1/3', 'w-1/2'], ['w-2/5', 'w-2/3']] as [$head, $line])
                <div class="space-y-2">
                    <span class="block h-3 rounded bg-cd-line {{ $head }}"></span>
                    <span class="block h-2.5 rounded bg-cd-section {{ $line }}"></span>
                </div>
            @endforeach
        </div>

        <div x-show="state === 'empty'" x-cloak class="grid min-h-40 place-items-center px-4 py-8 text-center">
            <div>
                <p class="text-sm font-bold text-cd-ink">{{ $emptyTitle ?? 'Belum ada data untuk filter ini.' }}</p>
                <p class="mt-1 text-[13px] text-cd-muted">{{ $emptyText ?? 'Ubah filter tipe, Apps, atau rentang tanggal.' }}</p>
            </div>
        </div>

        <div x-show="state === 'error'" x-cloak class="grid min-h-40 place-items-center px-4 py-8 text-center" role="alert">
            <div class="flex flex-col items-center gap-2">
                <x-icon name="alert" class="size-5 text-cd-danger" />
                <p class="text-sm font-bold text-cd-ink">{{ $title }} gagal dimuat.</p>
                <button
                    type="button"
                    class="mt-1 inline-flex h-9 items-center rounded-lg border border-cd-line-strong px-4 text-sm font-bold text-cd-ink hover:bg-cd-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cd-accent"
                    @click="$dispatch('creativedesk-retry', { panel: @js($key) })"
                >
                    Muat Ulang
                </button>
            </div>
        </div>

        <div x-show="state === 'ready'" x-cloak data-panel-content="{{ $key }}" class="min-w-0">
            @isset($content)
                @include($content)
            @endisset
        </div>
    </div>
</section>
