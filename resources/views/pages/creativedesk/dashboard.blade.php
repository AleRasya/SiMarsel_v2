@extends('layouts.dashboard')

@section('title', 'Dashboard CreativeDesk')
@section('footer_name', 'CreativeDesk - Pengelolaan Produksi Konten SiMarsel')

@push('scripts')
    {{-- Apply the saved theme before first paint so a dark page never flashes light. --}}
    <script>
        try {
            document.documentElement.dataset.theme = localStorage.getItem('simarsel.theme') === 'dark' ? 'dark' : 'light';
        } catch {
            document.documentElement.dataset.theme = 'light';
        }
    </script>
    @fonts('mulish')
    @vite('resources/js/pages/creativedesk/dashboard.js')
@endpush

@section('page')
    <div x-data="creativeDeskDashboard(@js(now('Asia/Jakarta')->toDateString()))" class="space-y-6 font-cd text-cd-ink">
        <header class="flex items-start justify-between gap-4">
            <div>
                <p class="text-[13px] font-semibold text-cd-accent">CreativeDesk / Dashboard</p>
                <h1 class="mt-1 text-2xl font-bold text-cd-ink">Dashboard</h1>
            </div>

            <button
                type="button"
                class="inline-flex h-11 shrink-0 items-center gap-2 rounded-lg border border-cd-line-strong px-3 text-sm font-semibold text-cd-ink hover:bg-cd-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cd-accent sm:h-9"
                @click="toggleTheme()"
            >
                <x-icon name="moon" x-show="theme === 'light'" />
                <x-icon name="sun" x-show="theme === 'dark'" x-cloak />
                <span x-text="theme === 'dark' ? 'Terang' : 'Gelap'">Gelap</span>
            </button>
        </header>

        @include('pages.creativedesk.components.filter-bar')

        <div class="grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            @include('pages.creativedesk.components.panel', ['key' => 'deadline', 'title' => 'Perlu ditindak sekarang'])
            @include('pages.creativedesk.components.panel', ['key' => 'queue', 'title' => 'Antrean produksi'])
        </div>

        @include('pages.creativedesk.components.panel', ['key' => 'target', 'title' => 'Target & capaian'])
        @include('pages.creativedesk.components.panel', ['key' => 'contribution', 'title' => 'Kontribusi editing'])
    </div>
@endsection
