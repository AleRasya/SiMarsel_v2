{{--
    Tampilkan Pembanding of one composition chart (FIX-09). Local to its chart: it never changes the other one.
    Variables: $shown (Alpine boolean), $toggle (Alpine call), $controls (id of the chart), $chart (chart name).
--}}
<button
    type="button"
    class="inline-flex h-9 shrink-0 items-center gap-2 rounded-lg border px-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
    :class="{{ $shown }} ? 'border-primary bg-primary/10 text-ink' : 'border-line bg-white text-ink hover:bg-soft'"
    aria-label="Tampilkan Pembanding {{ $chart }}"
    aria-controls="{{ $controls }}"
    :aria-pressed="{{ $shown }}.toString()"
    @click="{{ $toggle }}"
>
    <span class="relative inline-flex h-4 w-7 shrink-0 items-center rounded-full transition-colors" :class="{{ $shown }} ? 'bg-primary' : 'bg-slate-300'" aria-hidden="true">
        <span class="size-3 rounded-full bg-white shadow transition-transform" :class="{{ $shown }} ? 'translate-x-3.5' : 'translate-x-0.5'"></span>
    </span>
    <span>Tampilkan Pembanding</span>
</button>
