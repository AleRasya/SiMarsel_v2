@php
    $account = auth()->user();

    $base = 'relative flex h-9 w-full items-center gap-2.5 rounded-lg px-3 text-left text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent';
    $idle = 'text-sidebar-text hover:bg-sidebar-soft';
    $active = 'bg-sidebar-accent text-sidebar-accent-text';
    $soon = 'text-sidebar-muted hover:bg-sidebar-soft';

    $subBase = $base;
    $subActive = $active;
@endphp

<aside
    id="sidebar"
    :inert="!desktop && !open"
    :aria-hidden="!desktop && !open ? 'true' : null"
    class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col overflow-hidden border-r border-sidebar-line bg-sidebar transition-transform duration-300 ease-in-out motion-reduce:transition-none lg:translate-x-0"
    :class="{ '-translate-x-full': !open }"
    aria-label="Menu Utama"
>
    {{-- 1. Logo & tombol tutup (mobile) --}}
    <div class="relative flex shrink-0 items-center justify-between px-4 pt-6 pb-5">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-2">
            <span class="grid w-11 shrink-0 place-items-center">
                <img src="{{ asset('images/logo.svg') }}" alt="" width="44" height="31" class="h-auto w-11">
            </span>
            <span>
                <span class="block text-base leading-tight font-bold text-sidebar-text">SiMarsel</span>
                <span class="block text-[9px] leading-tight font-bold tracking-wider text-sidebar-muted uppercase">PT. Cerebrum<br>Edukanesia Nusantara</span>
            </span>
        </a>
        <button type="button" data-dialog-initial class="inline-grid size-11 place-items-center rounded-lg text-sidebar-muted hover:text-sidebar-text focus-visible:outline-2 focus-visible:outline-sidebar-accent lg:hidden" aria-label="Tutup Menu" @click="open = false">
            <x-icon name="close" class="size-5" />
        </button>
    </div>

    {{-- 2. Navigasi --}}
    <div class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 [scrollbar-color:var(--color-sidebar-line)_transparent] [scrollbar-width:thin]">
        @if (config('notifications.enabled', true))
            <div class="mb-4 hidden lg:block">
                <button
                    type="button"
                    data-notification-trigger="sidebar"
                    aria-controls="notification-drawer"
                    :aria-expanded="$store.notifications.open ? 'true' : 'false'"
                    @click="$store.notifications.open ? ($store.notifications.open = false) : $store.notifications.openDrawer()"
                    class="{{ $base }} cursor-pointer justify-between"
                    :class="$store.notifications.open ? '{{ $active }}' : '{{ $idle }}'"
                >
                    <span class="flex min-w-0 items-center gap-2.5">
                        <x-icon name="bell" />
                        <span>Notifikasi</span>
                    </span>
                    <span
                        x-show="$store.notifications.unreadCount > 0"
                        x-cloak
                        x-text="$store.notifications.badgeLabel"
                        data-notification-badge="sidebar"
                        class="inline-flex h-5 min-w-5 items-center justify-center rounded bg-[#dc2626] px-1.5 text-[11px] leading-none font-semibold text-white"
                    ></span>
                </button>
            </div>
        @endif

        @foreach ($sections as $title => $items)
            <p @class(['mb-2 px-2 text-[11px] font-semibold', $title === 'CreativeDesk' ? 'text-sidebar-accent' : 'text-sidebar-muted'])>{{ $title }}</p>

            <nav class="mb-6 space-y-1" aria-label="{{ $title }}">
                @foreach ($items as $item)
                    @if ($item['locked'])
                        <button type="button" class="{{ $base }} {{ $soon }}" title="Anda tidak memiliki akses ke menu ini" @click="locked(@js($item['label']))">
                            <x-icon :name="$item['icon']" />
                            <span>{{ $item['label'] }}</span>
                            <x-icon name="lock" class="ml-auto size-3.5" />
                        </button>
                    @elseif (isset($item['children']))
                        <div x-data="{ expanded: @js($item['active']) }" class="space-y-1">
                            <button type="button" class="{{ $base }} {{ $idle }}" aria-controls="sidebar-submenu-{{ $loop->parent->index }}-{{ $loop->index }}" :aria-expanded="expanded" @click="expanded = !expanded">
                                <x-icon :name="$item['icon']" />
                                <span>{{ $item['label'] }}</span>
                                <x-icon name="chevron-down" class="ml-auto size-3 transition-transform duration-200 motion-reduce:transition-none" ::class="expanded && 'rotate-180'" />
                            </button>

                            <div id="sidebar-submenu-{{ $loop->parent->index }}-{{ $loop->index }}" x-show="expanded" @unless ($item['active']) x-cloak @endunless class="space-y-1 pl-4">
                                @foreach ($item['children'] as $child)
                                    @if ($child['url'])
                                        <a
                                            href="{{ $child['url'] }}"
                                            @class([$subBase, $subActive => $child['active'], $idle => ! $child['active']])
                                            @if ($child['active']) aria-current="page" @endif
                                        >
                                            <x-icon :name="$child['icon']" />
                                            {{ $child['label'] }}
                                        </a>
                                    @else
                                        <button type="button" class="{{ $subBase }} {{ $soon }}" title="Fitur belum dibuat" @click="soon(@js($child['label']))">
                                            <x-icon :name="$child['icon']" />
                                            {{ $child['label'] }}
                                            <span class="ml-auto rounded-md bg-sidebar-soft px-1.5 py-0.5 text-[8.5px] font-bold tracking-wider text-sidebar-muted uppercase">Segera</span>
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @elseif ($item['url'])
                        <a
                            href="{{ $item['url'] }}"
                            @class([$base, $active => $item['active'], $idle => ! $item['active']])
                            @if ($item['active']) aria-current="page" @endif
                        >
                            <x-icon :name="$item['icon']" />
                            {{ $item['label'] }}
                        </a>
                    @else
                        <button type="button" class="{{ $base }} {{ $soon }}" title="Fitur belum dibuat" @click="soon(@js($item['label']))">
                            <x-icon :name="$item['icon']" />
                            {{ $item['label'] }}
                            <span class="ml-auto rounded-md bg-sidebar-soft px-1.5 py-0.5 text-[8.5px] font-bold tracking-wider text-sidebar-muted uppercase">Segera</span>
                        </button>
                    @endif
                @endforeach

                @if ($loop->last)
                    <a href="{{ route('login') }}" data-logout class="{{ $base }} {{ $idle }}">
                        <x-icon name="logout" />
                        Keluar
                    </a>
                @endif
            </nav>
        @endforeach
    </div>

    {{-- 3. Akun aktif --}}
    <div class="relative shrink-0 border-t border-sidebar-line px-4 pt-4 pb-5">
        <div class="rounded-lg border border-sidebar-line p-3">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="truncate text-xs leading-tight font-bold text-sidebar-text" title="{{ $account->fullname }}">{{ $account->fullname }}</p>
                    <p class="mt-0.5 text-[10px] leading-snug font-semibold break-all text-sidebar-muted">{{ '@'.$account->username }}</p>
                </div>
                <button
                    type="button"
                    data-theme-toggle
                    @click="toggleCreativeDeskTheme()"
                    :aria-label="ckDarkMode ? 'Beralih ke mode terang' : 'Beralih ke mode gelap'"
                    :title="ckDarkMode ? 'Beralih ke mode terang' : 'Beralih ke mode gelap'"
                    class="inline-grid size-[30px] shrink-0 place-items-center rounded-[8px] border border-sidebar-line text-sidebar-muted transition-colors hover:bg-sidebar-soft hover:text-sidebar-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
                >
                    <x-icon name="moon" x-show="!ckDarkMode" class="size-4" />
                    <x-icon name="sun" x-show="ckDarkMode" x-cloak class="size-4" />
                </button>
            </div>

            <div class="mt-2 flex items-center justify-between gap-2">
                <p class="min-w-0 text-[11px] font-semibold text-sidebar-accent">{{ $account->division?->name ?? 'Tanpa Divisi' }}</p>
                <span class="shrink-0 rounded-md bg-sidebar-soft px-2 py-0.5 text-[11px] font-semibold text-sidebar-accent">{{ $account->role->name }}</span>
            </div>
        </div>
    </div>
</aside>
