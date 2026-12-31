@extends('layouts.dashboard')

@section('title', 'Manajemen Konten')

@push('scripts')
    <script>
        (function () {
            var t = window.localStorage && window.localStorage.getItem('simarsel.createKonten.theme') === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', t);
        })();
    </script>
    @vite('resources/js/pages/create-konten/index.js')
@endpush

@section('page')
    <div
        x-data="createKonten"
        data-default-scope="{{ auth()->user()->isAdmin() || auth()->user()->isManager() || auth()->user()->isSupervisor() ? 'all' : 'mine' }}"
        @keydown.escape.window="escapeMenus()"
        :data-ck-theme="darkMode ? 'dark' : 'light'"
        class="min-w-0 text-ink transition-colors duration-200"
    >
        <div
            x-show="view === 'worksheet'"
            x-data="kontenTabs"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            {{-- Page Header --}}
            <header data-early-session-notice class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1">
                <h1 class="min-w-0 text-xl font-bold tracking-tight text-ink sm:text-2xl">
                    Manajemen Konten
                </h1>

                @can('manage', \App\Models\Content::class)
                    <button
                        type="button"
                        x-show="tab === 'konten' && canManage && !$store.failures.sessionMerged($el)"
                        @click="openCreate('Video')"
                        class="col-start-2 row-start-1 inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white transition-all duration-150 hover:bg-primary-hover active:scale-[0.98] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:row-span-2"
                    >
                        <x-icon name="plus" class="size-4" />
                        <span class="sm:hidden" aria-hidden="true">Buat</span>
                        <span class="max-sm:sr-only">Buat Konten</span>
                    </button>
                @endcan

                <p class="col-span-2 text-sm text-muted sm:col-span-1 sm:col-start-1">Kelola konten dan data talent.</p>
            </header>

            @include('pages.promo.components.promo-tabs', ['id' => 'konten', 'label' => 'Manajemen Konten', 'tabs' => ['konten' => 'Daftar Konten', 'talent' => 'Data Talent']])

            {{-- x-show keeps both panels mounted, so switching tabs keeps filters and loaded data. --}}
            <div data-early-session-notice id="panel-konten-konten" role="tabpanel" aria-labelledby="tab-konten-konten" tabindex="0" x-show="tab === 'konten'" x-cloak class="mt-6 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                @include('pages.create-konten.components.worksheet')
            </div>

            {{-- A changed talent list reloads the Nama Talent options of the form. --}}
            <div data-failure-group="talent" id="panel-konten-talent" role="tabpanel" aria-labelledby="tab-konten-talent" tabindex="0" x-show="tab === 'talent'" x-cloak @talents-changed="loadFilterOptions()" class="mt-6 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                @include('pages.create-konten.components.data-talent')
            </div>
        </div>

        <div
            x-show="view === 'form'"
            x-cloak
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.form')
        </div>

        <div
            x-show="view === 'detail'"
            x-cloak
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.detail')
        </div>

        {{-- Popup info: ubah status ke Posted dari Worksheet/Detail mengisi tanggal tayang otomatis hari ini (SAV-41) --}}
        <div
            x-show="postedInfo.open"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click.self="closePostedInfo()"
            @keydown.escape.window="if (postedInfo.open) closePostedInfo()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ck-posted-info-title"
            aria-describedby="ck-posted-info-desc"
        >
            <div class="w-full max-w-sm rounded-2xl border border-tile-line p-5 shadow-xl" :class="darkMode ? 'bg-[#141B23] text-[#E8EDF2]' : 'bg-white text-[#17212B]'">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                        <x-icon name="check" class="size-5" aria-hidden="true" />
                    </span>
                    <h3 id="ck-posted-info-title" class="text-base font-semibold">Status diubah ke Posted</h3>
                </div>
                <p id="ck-posted-info-desc" class="mt-3 text-sm leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#475569]'">
                    Tanggal tayang otomatis diisi hari ini:
                    <strong class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="readableDate(postedInfo.date)"></strong>.
                    Jika konten tayang di tanggal lain, ubah tanggalnya di form Edit Konten.
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        @click="editPostedDate()"
                        class="h-9 rounded-lg border border-tile-line px-3.5 text-xs font-semibold transition-colors"
                        :class="darkMode ? 'hover:bg-[#1B232C]' : 'hover:bg-[#F8FAFC]'"
                    >
                        Edit tanggal tayang
                    </button>
                    <button
                        type="button"
                        @click="closePostedInfo()"
                        class="h-9 rounded-lg bg-primary px-4 text-xs font-semibold text-white transition-colors hover:bg-primary-hover"
                    >
                        Mengerti
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection
