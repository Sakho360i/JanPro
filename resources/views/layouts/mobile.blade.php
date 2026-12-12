<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'JàngPro')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/messages.css') }}">
    @include('pwa.head')
</head>
<body data-sw="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/" data-rendered-at="{{ now()->toIso8601String() }}" data-copy="0">
@php($appRole = auth()->user()?->role)
<div @class(['mobile', 'has-tabbar' => in_array($appRole, [\App\Enums\Role::Parent, \App\Enums\Role::Enseignant], true)])>
    @php($unreadNotifications = auth()->user()?->unreadNotifications()->count() ?? 0)
    <div class="mobile-top">
        <div class="date">{{ config('jangpro.school.name') }}</div>
        @auth
            <nav class="mobile-links" aria-label="Raccourcis">
                <a href="{{ route('home') }}">Accueil</a>
                @if ($appRole !== \App\Enums\Role::Accompagnateur)
                <a href="{{ route('messages.index') }}">Messages</a>
                <a href="{{ route('notifications.index') }}" class="bell" aria-label="Notifications{{ $unreadNotifications ? ', '.$unreadNotifications.' non lues' : '' }}">🔔@if ($unreadNotifications)<b class="count">{{ $unreadNotifications }}</b>@endif</a>
                @endif
            </nav>
        @endauth
    </div>
    <div class="offline-banner" data-offline-banner hidden role="status"></div>
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif
    @yield('content')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn">Se déconnecter</button>
    </form>
    <p class="pwa-install-links"><button type="button" class="btn ghost" data-install hidden>Installer l'appli sur ce téléphone</button></p>
    @include('pwa.tabbar')
</div>
</body>
</html>
