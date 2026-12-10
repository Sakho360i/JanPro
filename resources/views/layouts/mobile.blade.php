<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'JàngPro')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/messages.css') }}">
</head>
<body>
<div class="mobile">
    @php($unreadNotifications = auth()->user()?->unreadNotifications()->count() ?? 0)
    <div class="mobile-top">
        <div class="date">{{ config('jangpro.school.name') }}</div>
        @auth
            <nav class="mobile-links" aria-label="Raccourcis">
                <a href="{{ route('home') }}">Accueil</a>
                <a href="{{ route('messages.index') }}">Messages</a>
                <a href="{{ route('notifications.index') }}" class="bell" aria-label="Notifications{{ $unreadNotifications ? ', '.$unreadNotifications.' non lues' : '' }}">🔔@if ($unreadNotifications)<b class="count">{{ $unreadNotifications }}</b>@endif</a>
            </nav>
        @endauth
    </div>
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif
    @yield('content')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn">Se déconnecter</button>
    </form>
</div>
</body>
</html>
