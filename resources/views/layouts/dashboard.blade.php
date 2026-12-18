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

        <div class="relative flex min-h-screen min-w-0 flex-col lg:ml-64">
            {{-- Header mobile --}}
            <header class="sticky top-0 z-30 flex items-center justify-between border-b border-sidebar-line bg-sidebar px-4 py-2.5 text-sidebar-text lg:hidden">
                <div class="flex items-center gap-3">
                    <button type="button" class="inline-grid size-11 place-items-center rounded-lg hover:bg-sidebar-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent" aria-label="Buka Menu" aria-controls="sidebar" :aria-expanded="open" @click="open = true">
                        <x-icon name="menu" class="size-5" />
                    </button>
                    <span class="text-base font-bold tracking-tight">SiMarsel</span>
                </div>
                <span class="rounded-md bg-sidebar-soft px-2 py-0.5 text-[11px] font-semibold text-sidebar-accent">{{ auth()->user()->role->name }}</span>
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
