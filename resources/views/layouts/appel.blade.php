<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Appel · JàngPro')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @include('pwa.head')
    <script src="{{ asset('js/appel.js') }}" defer></script>
</head>
<body data-appel-user="{{ auth()->id() }}" data-sw="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/" data-rendered-at="{{ now()->toIso8601String() }}" data-copy="0">
<div class="mobile appel">
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif
    <div class="offline-banner" data-offline-banner hidden role="status"></div>
    <div class="sync-banner" data-sync hidden role="status"></div>
    @yield('content')
</div>
</body>
</html>
