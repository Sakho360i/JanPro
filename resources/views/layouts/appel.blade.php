<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f3a2c">
    <title>@yield('title', 'Appel · JàngPro')</title>
    <link rel="manifest" href="{{ asset('appel.webmanifest') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/appel.js') }}" defer></script>
</head>
<body data-appel-user="{{ auth()->id() }}" data-sw="{{ asset('sw-appel.js') }}" data-sw-scope="{{ url('/') }}/">
<div class="mobile appel">
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif
    <div class="sync-banner" data-sync hidden role="status"></div>
    @yield('content')
</div>
</body>
</html>
