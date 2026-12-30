@extends('layouts.dashboard')

@section('title', 'Tasklist')
@push('scripts')
    @vite('resources/js/pages/tasks/index.js')
@endpush

@php
    $card = 'rounded-panel border border-line bg-surface shadow-sm';
    $button = 'inline-flex h-9 max-sm:h-11 items-center justify-center gap-2 rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $primaryButton = 'inline-flex h-9 max-sm:h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $badge = 'inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap';
@endphp

@section('page')
    <div x-data="tasklist" class="min-w-0">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="text-2xl font-bold tracking-tight text-ink">Tasklist</h1>
                    {{-- Hak akses akun: cukup lewat ikon info agar header tetap ringkas. --}}
                    <span class="group relative inline-flex" data-role-access>
                        <button type="button" class="inline-grid size-6 place-items-center rounded-full text-label hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" aria-describedby="role-access-tip" aria-label="Hak akses akun">
                            <x-icon name="info" class="size-4" />
                        </button>
                        <span id="role-access-tip" role="tooltip" class="pointer-events-none absolute top-full left-0 z-30 mt-2 hidden w-64 rounded-lg border border-line bg-surface px-3 py-2 text-xs text-ink shadow-lg group-focus-within:block group-hover:block">
                            <span class="block font-semibold" x-text="roleAccess.label"></span>
                            <span class="mt-0.5 block text-muted" x-text="roleAccess.text"></span>
                        </span>
                    </span>
                </div>
                <p class="mt-1 text-sm text-muted"><span class="sm:hidden">Kelola tugas berdasarkan status dan deadline.</span><span class="max-sm:hidden">Pantau dan kelola tugas berdasarkan status, prioritas, dan deadline.</span></p>
            </div>

            <button x-show="canCreate && section === 'tasks'" x-cloak type="button" class="{{ $primaryButton }}" @click="createOpen = true">
                <x-icon name="plus" class="size-4" />
                Buat Tugas
            </button>
        </header>

        @include('pages.tasks.components.backend-notice')

        <div x-show="canManageCategories" x-cloak class="mt-3 border-b border-line">
            <div role="tablist" aria-label="Bagian Tasklist" class="-mb-px flex gap-6">
                @foreach (['tasks' => 'Tugas', 'categories' => 'Kategori'] as $key => $label)
                    <button type="button" role="tab" class="inline-flex min-h-11 items-center border-b-2 px-1 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :class="section === '{{ $key }}' ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'" :aria-selected="section === '{{ $key }}'" @click="section = '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div x-show="section === 'tasks'" data-failure-group="tasks">

        <x-failure-banner class="mt-3" />

        <section class="{{ $card }} mt-4 p-3 sm:p-4" aria-label="Tampilan dan filter tugas">
            @include('pages.tasks.components.task-filter')
        </section>

        <div x-show="!showArchived">@include('pages.tasks.components.task-summary')</div>

        <div class="mt-4">
            <div x-show="view === 'board'" x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-board')</div>
            <div x-show="view === 'table'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-table')</div>
            <div x-show="view === 'timeline'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-timeline')</div>
            <div x-show="view === 'calendar'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-calendar')</div>
        </div>

        </div>

        <div x-show="section === 'categories'" x-cloak class="mt-3" data-failure-group="categories">
            <x-failure-banner class="mb-3" />
            @include('pages.tasks.components.task-categories')
        </div>

        @include('pages.tasks.components.task-detail')
        @include('pages.tasks.components.task-create-modal')
    </div>
@endsection
