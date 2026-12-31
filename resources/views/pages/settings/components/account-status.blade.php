@if ($canManage)
    <button type="button" role="switch" class="inline-flex min-h-9 items-center gap-2 rounded-md text-xs font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60"
        :aria-checked="user.is_active.toString()" :aria-label="'Status akun ' + user.fullname + ' (@' + user.username + ')'"
        :disabled="togglingId !== null || !canEdit(user) || isSelf(user)"
        :title="isSelf(user) ? 'Anda tidak bisa menonaktifkan akun sendiri' : ''"
        @click="toggleActive(user)">
        <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors" :class="user.is_active ? 'bg-primary' : 'bg-line'" aria-hidden="true">
            <span class="absolute top-0.5 size-4 rounded-full bg-white shadow transition-all" :class="user.is_active ? 'left-[1.125rem]' : 'left-0.5'"></span>
        </span>
        <span :class="user.is_active ? 'text-ink' : 'text-muted'" x-text="user.is_active ? 'Aktif' : 'Nonaktif'"></span>
    </button>
@else
    <span
        class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-semibold"
        :class="user.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-soft text-muted'"
    >
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
        <span x-text="user.is_active ? 'Aktif' : 'Nonaktif'"></span>
    </span>
@endif
