@extends('layouts.dashboard')

@section('title', 'Create Konten')
@section('footer_name', 'CreativeDesk - Pengelolaan Produksi Konten SiMarsel')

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
        @keydown.escape.window="closeMenus()"
        :data-ck-theme="darkMode ? 'dark' : 'light'"
        class="min-w-0 transition-colors duration-200"
        :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
    >
        <div
            x-show="view === 'worksheet'"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.worksheet')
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
    </div>
@endsection
