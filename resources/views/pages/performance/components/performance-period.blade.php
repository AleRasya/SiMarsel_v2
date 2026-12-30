{{-- Resolved period: every date, hour and boundary comes from the resolver response. The two ranges stay visible, the rest folds into "Detail periode". Variables: $prefix, $class. --}}
@php $id = fn (string $name) => "{$prefix}-{$name}"; @endphp
<div x-data="{ detail: false }" class="{{ $class ?? '' }} text-xs" :aria-busy="periodLoading.toString()">
    <div class="flex flex-wrap items-center gap-x-6 gap-y-1.5">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="font-semibold text-label">Rentang aktif</span>
            <span class="text-ink" x-text="periodInfo?.active ?? 'Mengambil periode…'">Mengambil periode…</span>
            <span
                x-show="periodInfo?.provisional"
                x-cloak
                x-text="periodInfo?.provisionalLabel"
                class="rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 font-semibold text-amber-800"
            ></span>
        </p>
        <p class="flex flex-wrap items-center gap-x-2">
            <span class="font-semibold text-label">Rentang pembanding</span>
            <span class="text-ink" x-text="periodInfo?.comparison ?? 'Mengambil periode…'">Mengambil periode…</span>
        </p>
        <button
            type="button"
            class="inline-flex items-center gap-1 font-semibold text-primary hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:ml-auto"
            aria-controls="{{ $id('period-detail') }}"
            :aria-expanded="detail.toString()"
            @click="detail = !detail"
        >
            Detail periode
            <x-icon name="chevron-down" class="size-3.5 transition-transform duration-150" ::class="detail && 'rotate-180'" />
        </button>
    </div>

    <dl id="{{ $id('period-detail') }}" x-show="detail" x-cloak class="mt-3 grid gap-x-6 gap-y-3 sm:grid-cols-2">
        <div>
            <dt class="font-semibold text-label">Batas lengkap</dt>
            <dd class="mt-0.5 text-ink" x-text="periodInfo?.completeUntil ?? 'Mengambil periode…'">Mengambil periode…</dd>
        </div>
        <div>
            <dt class="font-semibold text-label">Status cakupan</dt>
            <dd class="mt-0.5 text-ink">
                <span x-text="periodInfo?.coverage ?? 'Mengambil periode…'">Mengambil periode…</span>
                <span class="text-muted" x-text="periodInfo?.coverageNote"></span>
            </dd>
        </div>
        <div>
            <dt class="font-semibold text-label">Catatan pembanding</dt>
            <dd class="mt-0.5 text-ink" x-text="periodInfo?.snapshot ?? 'Mengambil periode…'">Mengambil periode…</dd>
        </div>
        <template x-if="periodInfo?.change">
            <div class="sm:col-span-2">
                <dt class="font-semibold text-label">Rentang yang dipakai untuk perubahan</dt>
                <dd class="mt-0.5 text-ink">
                    <span x-text="periodInfo.change.active"></span>
                    <span class="text-muted">dibanding</span>
                    <span x-text="periodInfo.change.comparison"></span>
                </dd>
            </div>
        </template>
        <template x-if="periodInfo?.durations">
            <div class="sm:col-span-2">
                <dt class="font-semibold text-label">Durasi</dt>
                <dd class="mt-0.5 text-ink">
                    Aktif <span x-text="periodInfo.durations.active"></span>
                    · Pembanding <span x-text="periodInfo.durations.comparison"></span>
                </dd>
            </div>
        </template>
    </dl>
</div>
