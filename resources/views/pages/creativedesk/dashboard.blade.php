@extends('layouts.dashboard')

@section('title', 'Dashboard CreativeDesk')

@push('scripts')
    <script>
        (function () {
            var t = window.localStorage && window.localStorage.getItem('simarsel.createKonten.theme') === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', t);
        })();
    </script>
    @vite('resources/js/pages/creativedesk/dashboard.js')
@endpush

@section('page')
    <div
        x-data="creativeDeskDashboard(@js(now('Asia/Jakarta')->toDateString()))"
        data-early-session-notice
        :data-ck-theme="darkMode ? 'dark' : 'light'"
        class="min-w-0 space-y-6 transition-colors duration-200"
        :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
    >
        <header class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                    Dashboard
                </h1>
                <p class="mt-1 text-sm" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Pantau target, deadline, dan produksi konten tim.</p>
            </div>
        </header>

        <x-failure-banner kind="session" />

        <div x-show="!$store.failures.sessionMerged($el)" class="space-y-6">
        @include('pages.creativedesk.components.filter-bar')

        <x-failure-banner kind="failure" class="mt-4" />

        @include('pages.creativedesk.components.panel', [
            'key' => 'kpi',
            'title' => 'Ringkasan KPI',
            'alpine' => 'creativeDeskTarget',
            'content' => 'pages.creativedesk.components.kpi-content',
            'emptyTitle' => 'Belum ada ringkasan KPI untuk filter ini.',
        ])

        <div class="grid gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            @include('pages.creativedesk.components.panel', [
                'key' => 'deadline',
                'title' => 'Perlu ditindak sekarang',
                'alpine' => 'creativeDeskDeadline',
                'content' => 'pages.creativedesk.components.deadline-content',
                'emptyTitle' => 'Belum ada data deadline untuk filter ini.',
            ])
            @include('pages.creativedesk.components.panel', [
                'key' => 'queue',
                'title' => 'Antrean produksi',
                'alpine' => 'creativeDeskQueue',
                'content' => 'pages.creativedesk.components.queue-content',
                'emptyTitle' => 'Belum ada data antrean produksi untuk filter ini.',
            ])
        </div>

        @include('pages.creativedesk.components.panel', [
            'key' => 'target',
            'title' => 'Target & capaian',
            'alpine' => 'creativeDeskTarget',
            'header' => 'pages.creativedesk.components.target-header',
            'content' => 'pages.creativedesk.components.target-content',
            'emptyTitle' => 'Belum ada target dan capaian untuk filter ini.',
        ])
        @include('pages.creativedesk.components.panel', [
            'key' => 'contribution',
            'title' => 'Kontribusi PIC Produksi',
            'alpine' => 'creativeDeskContribution',
            'header' => 'pages.creativedesk.components.contribution-header',
            'content' => 'pages.creativedesk.components.contribution-content',
            'emptyTitle' => 'Belum ada kontribusi PIC Produksi untuk filter ini.',
        ])
        </div>
    </div>
@endsection
