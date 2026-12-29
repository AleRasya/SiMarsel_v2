@php
    $moduleFilters = [
        ['key' => 'all', 'label' => 'Semua modul'],
        ['key' => 'task', 'label' => 'Tasklist'],
        ['key' => 'creative_desk', 'label' => 'CreativeDesk'],
        ['key' => 'system', 'label' => 'Sistem'],
    ];

    $drawerIcons = [
        'user-plus',
        'user-minus',
        'clipboard',
        'pencil',
        'check',
        'message',
        'clock',
        'video',
        'alert',
        'bell',
    ];
@endphp

<div
    id="notification-drawer"
    x-dialog="$store.notifications.open"
    x-show="$store.notifications.open"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="notification-drawer-title"
    @keydown.escape.stop="$store.notifications.open = false"
    class="fixed inset-0 z-50"
>
    <div
        x-show="$store.notifications.open"
        x-transition.opacity.duration.150ms
        class="fixed inset-0 bg-black/45 motion-reduce:transition-none"
        aria-hidden="true"
        @click="$store.notifications.open = false"
    ></div>

    <aside
        x-show="$store.notifications.open"
        x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none"
        x-transition:enter-start="translate-y-full lg:translate-y-0 lg:translate-x-full"
        x-transition:enter-end="translate-y-0 lg:translate-x-0"
        x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
        x-transition:leave-start="translate-y-0 lg:translate-x-0"
        x-transition:leave-end="translate-y-full lg:translate-y-0 lg:translate-x-full"
        class="fixed inset-x-0 bottom-0 flex h-[88dvh] max-h-[88dvh] w-full flex-col rounded-t-2xl border-t border-sidebar-line bg-white text-ink shadow-2xl lg:inset-y-0 lg:right-0 lg:left-auto lg:h-full lg:max-h-none lg:w-[420px] lg:rounded-none lg:border-t-0 lg:border-l lg:shadow-[-8px_0_24px_rgba(15,35,64,0.16)]"
    >
        {{-- Mobile grab handle --}}
        <div class="flex shrink-0 justify-center pt-2.5 pb-1 lg:hidden" aria-hidden="true">
            <div class="h-1 w-10 rounded-full bg-line"></div>
        </div>

        {{-- Header --}}
        <div class="flex shrink-0 items-center justify-between border-b border-sidebar-line px-4 pt-1.5 pb-3 lg:px-5 lg:pt-4">
            <h2 id="notification-drawer-title" class="text-base font-bold text-ink">Notifikasi</h2>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    x-show="$store.notifications.unreadCount > 0"
                    x-cloak
                    :disabled="$store.notifications.markAllLoading"
                    @click="$store.notifications.markAllRead()"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-lg px-2 text-xs font-semibold whitespace-nowrap text-sidebar-accent transition-colors hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent disabled:cursor-not-allowed disabled:opacity-60 lg:min-h-8 lg:text-[11px]"
                >
                    Tandai semua dibaca
                </button>
                <button
                    type="button"
                    data-dialog-initial
                    aria-label="Tutup Notifikasi"
                    @click="$store.notifications.open = false"
                    class="-mr-2 inline-grid size-11 cursor-pointer place-items-center rounded-lg text-muted transition-colors hover:bg-sidebar-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
                >
                    <x-icon name="close" class="size-5" />
                </button>
            </div>
        </div>

        {{-- Tabs --}}
        <div role="tablist" aria-label="Filter status notifikasi" class="flex shrink-0 items-center gap-6 border-b border-sidebar-line px-4 lg:px-5">
            <button
                type="button"
                role="tab"
                :aria-selected="$store.notifications.tab === 'all' ? 'true' : 'false'"
                @click="$store.notifications.setTab('all')"
                class="-mb-px inline-flex min-h-11 cursor-pointer items-center border-b-2 text-[13px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-sidebar-accent lg:min-h-0 lg:py-2.5"
                :class="$store.notifications.tab === 'all'
                    ? 'border-sidebar-accent font-semibold text-sidebar-accent'
                    : 'border-transparent font-medium text-muted hover:text-ink'"
            >
                Semua
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="$store.notifications.tab === 'unread' ? 'true' : 'false'"
                @click="$store.notifications.setTab('unread')"
                class="-mb-px inline-flex min-h-11 cursor-pointer items-center gap-1.5 border-b-2 text-[13px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-sidebar-accent lg:min-h-0 lg:py-2.5"
                :class="$store.notifications.tab === 'unread'
                    ? 'border-sidebar-accent font-semibold text-sidebar-accent'
                    : 'border-transparent font-medium text-muted hover:text-ink'"
            >
                <span>Belum dibaca</span>
                <span
                    x-show="$store.notifications.unreadCount > 0"
                    x-cloak
                    x-text="$store.notifications.badgeLabel"
                    data-notification-badge="tab"
                    class="inline-flex h-4 min-w-4 items-center justify-center rounded bg-[#dc2626] px-1 text-[10px] leading-none font-semibold text-white"
                ></span>
            </button>
        </div>

        {{-- Module filter chips --}}
        {{-- Mobile: four equal columns so every module fits at 390px without a scrollbar. --}}
        <div class="grid shrink-0 grid-cols-4 gap-1 border-b border-sidebar-line bg-field px-3 py-2.5 lg:flex lg:items-center lg:gap-1.5 lg:px-5" role="group" aria-label="Filter modul notifikasi">
            @foreach ($moduleFilters as $filter)
                <button
                    type="button"
                    data-notification-module="{{ $filter['key'] }}"
                    :aria-pressed="$store.notifications.module === @js($filter['key']) ? 'true' : 'false'"
                    @click="$store.notifications.setModule(@js($filter['key']))"
                    class="inline-flex min-h-11 min-w-0 cursor-pointer items-center justify-center rounded-md px-1 text-center text-xs leading-tight transition-colors lg:shrink-0 lg:whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent lg:min-h-0 lg:px-2.5 lg:py-1 lg:text-[11px]"
                    :class="$store.notifications.module === @js($filter['key'])
                        ? 'bg-sidebar-accent font-semibold text-sidebar-accent-text'
                        : 'border border-sidebar-line bg-canvas font-medium text-muted hover:bg-sidebar-soft hover:text-ink'"
                >
                    @if ($filter['key'] === 'all')
                        {{-- "Semua" alone on phones so it fits one line; screen readers still hear "Semua modul". --}}
                        Semua<span class="max-lg:sr-only">&nbsp;modul</span>
                    @else
                        {{ $filter['label'] }}
                    @endif
                </button>
            @endforeach
        </div>

        {{-- Body --}}
        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
            {{-- 1. Loading shimmer --}}
            <div x-show="$store.notifications.listState === 'loading'" x-cloak aria-busy="true" class="space-y-4 p-4 lg:p-5">
                <span class="sr-only">Memuat notifikasi</span>
                @foreach ([['w-4/5', 'w-3/5'], ['w-11/12', 'w-2/3'], ['w-3/4', 'w-1/2'], ['w-5/6', 'w-3/5'], ['w-4/5', 'w-1/2']] as [$titleWidth, $subWidth])
                    <div class="flex items-start gap-3">
                        <div class="notif-shimmer size-5 shrink-0 rounded"></div>
                        <div class="flex-1 space-y-2 pt-0.5">
                            <div class="notif-shimmer h-3 {{ $titleWidth }} rounded"></div>
                            <div class="notif-shimmer h-2.5 {{ $subWidth }} rounded"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- 2. Error state --}}
            <div
                x-show="$store.notifications.listState === 'error'"
                x-cloak
                role="alert"
                class="flex h-full flex-col items-center justify-center px-6 py-12 text-center"
            >
                <div class="mb-3.5 flex justify-center text-red-700">
                    <x-icon name="alert" class="size-6" />
                </div>
                <h3 class="mb-1 text-sm font-semibold text-ink">Gagal memuat notifikasi</h3>
                <p class="mb-4 text-[13px] leading-relaxed text-muted">Periksa koneksi lalu coba lagi.</p>
                <button
                    type="button"
                    @click="$store.notifications.loadList()"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg bg-sidebar-accent px-4 py-2 text-[13px] font-semibold text-sidebar-accent-text transition-opacity hover:opacity-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent lg:min-h-9"
                >
                    <x-icon name="refresh" class="size-4" />
                    <span>Muat Ulang</span>
                </button>
            </div>

            {{-- 3a. Empty state (Semua) --}}
            <div
                x-show="$store.notifications.listState === 'ready' && $store.notifications.groups.length === 0 && $store.notifications.tab === 'all'"
                x-cloak
                class="flex h-full flex-col items-center justify-center px-6 py-12 text-center"
            >
                <div class="mb-3.5 flex justify-center text-sidebar-accent">
                    <x-icon name="bell" class="size-6" />
                </div>
                <h3 class="mb-1 text-sm font-semibold text-ink">Belum ada notifikasi</h3>
                <p class="text-[13px] leading-relaxed text-muted">Penugasan, review, dan pengingat deadline akan muncul di sini.</p>
            </div>

            {{-- 3b. Empty state (Belum dibaca) --}}
            <div
                x-show="$store.notifications.listState === 'ready' && $store.notifications.groups.length === 0 && $store.notifications.tab === 'unread'"
                x-cloak
                class="flex h-full flex-col items-center justify-center px-6 py-12 text-center"
            >
                <div class="mb-3.5 flex justify-center text-sidebar-accent">
                    <x-icon name="check" class="size-6" />
                </div>
                <h3 class="mb-1 text-sm font-semibold text-ink">Semua sudah dibaca</h3>
                <p class="text-[13px] leading-relaxed text-muted">Tidak ada notifikasi baru untukmu.</p>
            </div>

            {{-- 4. Notification list --}}
            <div x-show="$store.notifications.listState === 'ready' && $store.notifications.groups.length > 0" x-cloak>
                <template x-for="group in $store.notifications.groups" :key="group.key">
                    <div>
                        <div class="border-b border-sidebar-line bg-field px-4 py-2 text-[11px] font-semibold tracking-wide text-muted lg:px-5" x-text="group.label"></div>

                        <template x-for="item in group.items" :key="item.id">
                            <div>
                                @foreach ([true, false] as $clickable)
                                    <template x-if="{{ $clickable ? 'item._clickable' : '!item._clickable' }}">
                                        <{{ $clickable ? 'button' : 'div' }} @if ($clickable) type="button" @click="$store.notifications.openNotification(item.raw)" @endif
                                            class="{{ $clickable
                                                ? 'flex w-full cursor-pointer items-start gap-3 border-b border-sidebar-line px-4 py-3.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-sidebar-accent lg:px-5'
                                                : 'notif-row-read flex w-full items-start gap-3 border-b border-sidebar-line px-4 py-3.5 text-left lg:px-5' }}"
                                            @if ($clickable) :class="item.read_at ? 'notif-row-read' : 'notif-row-unread'" @endif
                                            {{-- "Lihat rincian" in the popup opens the drawer on this alert. --}}
                                            x-effect="if ($store.notifications.focusId === item.id) $nextTick(() => { $el.scrollIntoView({ block: 'nearest' }); $el.focus?.({ preventScroll: true }); $store.notifications.focusId = null })"
                                        >
                                            <span
                                                class="mt-0.5 flex w-5 shrink-0 justify-center"
                                                :class="{
                                                    'text-sidebar-accent': item._tone === 'primary',
                                                    'text-red-700': item._tone === 'danger',
                                                    'text-amber-700': item._tone === 'warning',
                                                    'text-sky-700': item._tone === 'info',
                                                    'text-emerald-700': item._tone === 'success',
                                                    'text-muted': item._tone === 'muted',
                                                }"
                                            >
                                                @foreach ($drawerIcons as $iconName)
                                                    <template x-if="item._icon === '{{ $iconName }}'">
                                                        <x-icon :name="$iconName" class="size-[18px]" />
                                                    </template>
                                                @endforeach
                                            </span>

                                            <span class="min-w-0 flex-1">
                                                <span
                                                    x-show="item._meta"
                                                    class="mb-1 block text-[10px] font-semibold"
                                                    :class="item._metaTone === 'warning' ? 'notif-meta-warning' : 'text-muted'"
                                                    x-text="item._meta"
                                                ></span>
                                                <span
                                                    class="block text-[13px] leading-snug text-ink"
                                                    :class="item.read_at ? 'font-normal' : 'font-semibold'"
                                                    x-text="item._title"
                                                ></span>
                                                <span x-show="item._units.length > 1" class="mt-1 block space-y-0.5 text-xs leading-relaxed text-muted">
                                                    <template x-for="(unit, unitIndex) in item._units" :key="unitIndex">
                                                        <span class="block" x-text="unit"></span>
                                                    </template>
                                                </span>
                                                <span
                                                    x-show="item._body && item._units.length <= 1"
                                                    class="mt-0.5 line-clamp-2 block text-xs leading-relaxed text-muted"
                                                    :class="item._italicBody && 'italic'"
                                                    x-text="item._body"
                                                ></span>
                                                <span class="mt-1 block text-[11px] text-muted" x-text="item._timeLabel"></span>
                                            </span>

                                            @if ($clickable)
                                                <span
                                                    x-show="!item.read_at"
                                                    class="mt-2 size-2 shrink-0 rounded-full bg-sidebar-accent"
                                                    aria-label="Belum dibaca"
                                                ></span>
                                            @endif
                                        </{{ $clickable ? 'button' : 'div' }}>
                                    </template>
                                @endforeach
                            </div>
                        </template>
                    </div>
                </template>

                <div x-show="$store.notifications.nextCursor" x-cloak class="p-3 text-center">
                    <button
                        type="button"
                        :disabled="$store.notifications.loadingMore"
                        @click="$store.notifications.loadList({ append: true })"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-sidebar-line px-4 py-1.5 text-xs font-semibold text-ink transition-colors hover:bg-sidebar-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent disabled:cursor-not-allowed disabled:opacity-60 lg:min-h-8"
                        x-text="$store.notifications.loadingMore ? 'Memuat...' : 'Muat lebih banyak'"
                    ></button>
                    <p
                        x-show="$store.notifications.loadMoreError"
                        x-cloak
                        x-text="$store.notifications.loadMoreError"
                        role="alert"
                        class="mt-2 text-xs text-red-700"
                    ></p>
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div class="shrink-0 border-t border-sidebar-line bg-field px-4 py-3 text-center lg:px-5">
            <span class="text-[11px] text-muted">Dihapus otomatis {{ config('notifications.prune_read_days') }} hari setelah dibaca, {{ config('notifications.prune_unread_days') }} hari jika belum dibaca</span>
        </div>
    </aside>
</div>
