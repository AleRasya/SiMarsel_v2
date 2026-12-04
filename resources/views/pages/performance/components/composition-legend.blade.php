{{--
    Active and comparison markers of a composition chart (FIX-09). Each marker has its text, so no meaning depends on
    color. Variables: $visible (Alpine boolean: comparison series shown), $message (Alpine string: comparison missing).
--}}
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-label">
    <span x-show="{{ $visible }}" x-cloak class="inline-flex items-center gap-1.5">
        <span class="h-2.5 w-4 rounded-sm bg-primary" aria-hidden="true"></span>
        Aktif
    </span>
    <span x-show="{{ $visible }}" x-cloak class="inline-flex items-center gap-1.5">
        <span class="h-1.5 w-4 rounded-sm bg-slate-400" aria-hidden="true"></span>
        Pembanding
    </span>
    <span x-show="{{ $message }}" x-cloak x-text="{{ $message }}" role="status"></span>
</div>
