@extends('layouts.app')

@section('body_class', 'min-h-screen bg-canvas text-ink antialiased')

@push('scripts')
    <script>
        document.documentElement.setAttribute('data-ck-theme', window.localStorage?.getItem('simarsel.createKonten.theme') === 'dark' ? 'dark' : 'light');
    </script>
@endpush

@section('content')
    <div x-data="sidebar" class="relative min-h-screen">
        <div
            id="sidebar-dialog"
            x-dialog="open && !desktop"
            :role="desktop ? null : 'dialog'"
            :aria-modal="open && !desktop ? 'true' : null"
            aria-label="Menu Utama"
            @keydown.escape.stop="open = false"
            class="relative z-50 lg:z-auto"
        >
            <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" @click="open = false"></div>
            <x-sidebar />
        </div>

        @if (config('notifications.enabled', true))
            <x-notifications />
        @endif

        <div class="relative flex min-h-screen min-w-0 flex-col lg:ml-64">
            {{-- Header mobile --}}
            <header class="sticky top-0 z-30 flex items-center justify-between border-b border-sidebar-line bg-sidebar px-4 py-2.5 text-sidebar-text lg:hidden">
                <div class="flex items-center gap-3">
                    <button type="button" class="inline-grid size-11 place-items-center rounded-lg hover:bg-sidebar-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent" aria-label="Buka Menu" aria-controls="sidebar" :aria-expanded="open" @click="open = true">
                        <x-icon name="menu" class="size-5" />
                    </button>
                    <span class="text-base font-bold tracking-tight">SiMarsel</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="rounded-md bg-sidebar-soft px-2 py-0.5 text-[11px] font-semibold text-sidebar-accent">{{ auth()->user()->role->name }}</span>
                    @if (config('notifications.enabled', true))
                        <button
                            type="button"
                            data-notification-trigger="mobile"
                            aria-label="Notifikasi"
                            aria-controls="notification-drawer"
                            :aria-expanded="$store.notifications.open ? 'true' : 'false'"
                            @click="$store.notifications.open ? ($store.notifications.open = false) : $store.notifications.openDrawer()"
                            class="relative inline-grid size-11 cursor-pointer place-items-center rounded-lg text-sidebar-text transition-colors hover:bg-sidebar-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
                        >
                            <x-icon name="bell" class="size-5" />
                            <span
                                x-show="$store.notifications.unreadCount > 0"
                                x-cloak
                                x-text="$store.notifications.badgeLabel"
                                data-notification-badge="mobile"
                                class="absolute top-1.5 right-1.5 inline-flex h-4 min-w-4 items-center justify-center rounded bg-[#dc2626] px-1 text-[10px] leading-none font-semibold text-white"
                            ></span>
                        </button>
                    @endif
                </div>
            </header>

            <main class="flex-1 px-4 py-6 sm:px-6 sm:py-8">
                <div class="mx-auto max-w-7xl">
                    @yield('page')
                </div>

                <footer class="mx-auto mt-12 max-w-7xl border-t border-line pt-6 text-center">
                    <span class="text-xs font-medium text-label">
                        SiMarsel - Platform pengelolaan berbagai proses dan aktivitas marsel.
                    </span>
                </footer>
            </main>
        </div>
    </div>
@endsection
