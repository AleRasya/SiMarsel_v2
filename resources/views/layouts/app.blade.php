<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>@yield('title', 'Beranda') — simarsel</title>

    <script id="session-user" type="application/json">@json($currentUser)</script>
    <script id="notification-state" type="application/json">@json($notificationState)</script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('scripts')
</head>
<body class="@yield('body_class')">
    @yield('content')
</body>
</html>
