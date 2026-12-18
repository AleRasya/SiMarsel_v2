<span
    class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-semibold"
    :class="user.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-soft text-muted'"
>
    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
    <span x-text="user.is_active ? 'Aktif' : 'Nonaktif'"></span>
</span>
