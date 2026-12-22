@extends('layouts.app')

@section('title', 'Masuk')
@section('body_class', 'auth-body')

@push('scripts')
    @vite('resources/js/pages/auth/index.js')
@endpush

@php
    $hour = now('Asia/Jakarta')->hour;
    $greeting = 'Selamat '.match (true) {
        $hour >= 4 && $hour < 11 => 'pagi',
        $hour >= 11 && $hour < 15 => 'siang',
        $hour >= 15 && $hour < 18 => 'sore',
        default => 'malam',
    }.'.';

    $features = [
        ['Analitik & Tasklist', 'performa dan pekerjaan tim dalam satu pandangan', 'M4 4v16h16 M7 15l4-4 3 3 5-6'],
        ['Manajemen Promo', 'promo tercatat dan mudah dipantau', 'M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4z M9 7v10'],
        ['CreativeDesk', 'produksi konten dari Script sampai Posted', 'M6 3h8l4 4v14H6z M14 3v4h4 M9 12h6 M9 16h6'],
        ['Organisasi & Markaz', 'data tim dan integrasi Markaz', 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2 21v-1a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v1 M16 3.2a4 4 0 0 1 0 7.6 M22 21v-1a6 6 0 0 0-4-5.6'],
    ];
@endphp

@section('content')
    <main class="auth">
        <section class="auth-hero" aria-label="Tentang SiMarsel">
            <div class="auth-hero-content">
                <div class="auth-brand">
                    <img class="auth-logo" src="{{ asset('images/logo-on-dark.svg') }}" alt="" width="64" height="45">
                    <div>
                        <p class="auth-brand-name">SiMarsel</p>
                        <p class="auth-brand-company">PT Cerebrum Edukanesia Nusantara</p>
                    </div>
                </div>

                {{-- Each letter is revealed by CSS; screen readers get the whole sentence from the label. --}}
                <h2 class="auth-greeting" aria-label="{{ $greeting }}">
                    @foreach (mb_str_split($greeting) as $index => $char)<span class="auth-char" style="--i: {{ $index }}" aria-hidden="true">{{ $char }}</span>@endforeach
                </h2>

                <p class="auth-headline">Satu tempat untuk mengelola kerja tim.</p>
                <p class="auth-lead">Pantau performa, atur tugas, dan selesaikan pekerjaan tim dari satu dashboard.</p>

                <ul class="auth-features">
                    @foreach ($features as $index => [$title, $text, $path])
                        <li class="auth-feature" style="--i: {{ $index }}">
                            <span class="auth-feature-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="{{ $path }}" /></svg>
                            </span>
                            <div>
                                <p class="auth-feature-title">{{ $title }}</p>
                                <p class="auth-feature-text">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="auth-panel" aria-labelledby="auth-title">
            <div class="auth-card">
                <header class="auth-header">
                    <h1 id="auth-title" class="auth-title">Masuk ke akun Anda</h1>
                    <p class="auth-subtitle">Gunakan username dan password kantor.</p>
                </header>

                <div id="login-alert" class="auth-alert" role="alert" hidden></div>

                <form id="login-form" class="auth-form" method="POST" action="{{ route('api.login') }}" data-redirect="{{ route('dashboard') }}" novalidate>
                    @csrf

                    <div class="auth-field">
                        <label for="username" class="auth-label">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="auth-input"
                            placeholder="Masukkan username"
                            autocomplete="username"
                            autocapitalize="none"
                            spellcheck="false"
                            aria-describedby="username-error"
                            required
                        >
                        <p id="username-error" class="auth-error" hidden></p>
                    </div>

                    <div class="auth-field">
                        <label for="password" class="auth-label">Password</label>
                        <div class="auth-control">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="auth-input auth-input--toggle"
                                placeholder="Masukkan password"
                                autocomplete="current-password"
                                aria-describedby="password-error"
                                required
                            >
                            <button type="button" id="toggle-password" class="auth-toggle" aria-label="Tampilkan password" aria-pressed="false">
                                <svg class="auth-icon-eye" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg class="auth-icon-eye-off" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M3 3l18 18" />
                                    <path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a9.8 9.8 0 0 0 5.4-1.6" />
                                    <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
                                </svg>
                            </button>
                        </div>
                        <p id="password-error" class="auth-error" hidden></p>
                    </div>

                    <button type="submit" id="login-button" class="auth-button" disabled>
                        <span class="auth-spinner" aria-hidden="true"></span>
                        <span class="auth-button-text">Masuk</span>
                    </button>
                </form>

                <p class="auth-help">Lupa password? Hubungi admin SiMarsel.</p>
            </div>
        </section>
    </main>
@endsection
