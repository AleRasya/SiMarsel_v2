@extends('layouts.dashboard')

@section('title', 'Integrasi Markaz')

@push('scripts')
    @vite('resources/js/pages/settings/markaz-page.js')
@endpush

@section('page')
    <header>
        <h1 class="text-2xl font-bold tracking-tight text-ink">Integrasi Markaz</h1>
        <p class="mt-1 text-sm text-muted">Kelola koneksi dan pantau penarikan data Markaz.</p>
    </header>

    @include('pages.settings.markaz')
@endsection
