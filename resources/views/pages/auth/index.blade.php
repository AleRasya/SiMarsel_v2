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
        ['Analitik & Tasklist', 'performa dan pekerjaan tim dalam satu pandangan', 'chart'],
        ['Manajemen Promo', 'promo tercatat dan mudah dipantau', 'ticket'],
        ['CreativeDesk', 'produksi konten dari Script sampai Posted', 'file'],
        ['Organisasi & Markaz', 'data tim dan integrasi Markaz', 'users'],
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
                    @foreach ($features as $index => [$title, $text, $icon])
                        <li class="auth-feature" style="--i: {{ $index }}">
                            <span class="auth-feature-icon" aria-hidden="true">
                                <x-icon :name="$icon" class="size-5.5" />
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
                                <x-icon name="eye" class="auth-icon-eye size-5.5" />
                                <x-icon name="eye-off" class="auth-icon-eye-off size-5.5" />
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
