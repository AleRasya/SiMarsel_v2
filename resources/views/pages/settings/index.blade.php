@extends('layouts.dashboard')

@section('title', 'Manajemen Organisasi')
@push('scripts')
    @vite('resources/js/pages/settings/index.js')
@endpush

@php
    $tabs = ['accounts' => 'Akun', 'divisions' => 'Divisi'];
    $canManageMarkaz = auth()->user()->can('manage-markaz-integration');
    if ($canManageMarkaz) $tabs['markaz'] = 'Integrasi Markaz';
@endphp

@section('page')
    <div x-data="organizationManagement(@js($initialTab), @js($canManageMarkaz))" class="min-w-0">
        <header>
            <h1 class="text-2xl font-bold tracking-tight text-ink">Manajemen Organisasi</h1>
            <p class="mt-1 text-sm text-muted">Kelola akun pengguna dan divisi organisasi.</p>
        </header>

        @include('pages.settings.components.organization-tabs')

        <div id="panel-accounts" role="tabpanel" aria-labelledby="tab-accounts" tabindex="0" x-show="tab === 'accounts'" x-cloak class="rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-hover">
            @include('pages.settings.accounts')
        </div>

        <div id="panel-divisions" role="tabpanel" aria-labelledby="tab-divisions" tabindex="0" x-show="tab === 'divisions'" x-cloak class="rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-hover">
            @include('pages.settings.divisions')
        </div>
        @can('manage-markaz-integration')
            <div id="panel-markaz" role="tabpanel" aria-labelledby="tab-markaz" tabindex="0" x-show="tab === 'markaz'" x-cloak class="rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-hover">
                @include('pages.settings.markaz')
            </div>
        @endcan
    </div>
@endsection
