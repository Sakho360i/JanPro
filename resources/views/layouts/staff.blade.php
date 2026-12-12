<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'JàngPro')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/messages.css') }}">
    @include('pwa.head')
</head>
<body data-sw="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/" data-rendered-at="{{ now()->toIso8601String() }}" data-copy="0">
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <span class="logo">J</span>
            <span><span class="brand-name">JàngPro</span><small>Gestion scolaire intelligente</small></span>
        </div>
        @php($isStaff = auth()->user()->isStaff())
        @php($unreadNotifications = auth()->user()->unreadNotifications()->count())
        <nav class="nav" aria-label="Menu principal">
            @if ($isStaff)
                <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])><x-icon name="home"/>Tableau de bord</a>
            @else
                <a href="{{ route('enseignant.accueil') }}" @class(['active' => request()->routeIs('enseignant.accueil')])><x-icon name="home"/>Mes classes</a>
            @endif
            <a href="{{ route('students.index') }}" @class(['active' => request()->routeIs('students.*')])><x-icon name="users"/>Élèves et inscriptions</a>
            @if ($isStaff)
                <a href="{{ route('admin.inscriptions.index') }}" @class(['active' => request()->routeIs('admin.inscriptions.*', 'admin.reinscriptions.*', 'admin.registration-fees.*')])><x-icon name="folder"/>Dossiers d'inscription</a>
                <a href="{{ route('admin.payments.index') }}" @class(['active' => request()->routeIs('admin.payments.*', 'admin.receipts.*')])><x-icon name="wallet"/>Scolarité et paiements</a>
                <a href="{{ route('admin.absences.index') }}" @class(['active' => request()->routeIs('admin.absences.*')])><x-icon name="shield"/>Vie scolaire</a>
                <a href="{{ route('admin.notes.index') }}" @class(['active' => request()->routeIs('admin.notes.*')])><x-icon name="book"/>Notes et bulletins</a>
                <a href="{{ route('admin.cantine.index') }}" @class(['active' => request()->routeIs('admin.cantine.*')])><x-icon name="utensils"/>Cantine</a>
                <a href="{{ route('admin.transport.index') }}" @class(['active' => request()->routeIs('admin.transport.*')])><x-icon name="bus"/>Transport scolaire</a>
            @else
                <a href="{{ route('enseignant.appel.index') }}" @class(['active' => request()->routeIs('enseignant.appel.*')])><x-icon name="shield"/>Faire l'appel</a>
                <a href="{{ route('enseignant.notes') }}" @class(['active' => request()->routeIs('enseignant.notes', 'enseignant.evaluations.*')])><x-icon name="book"/>Saisie des notes</a>
            @endif
            @if ($isStaff)
                <a href="{{ route('admin.emplois.index') }}" @class(['active' => request()->routeIs('admin.emplois.*')])><x-icon name="calendar"/>Emplois du temps</a>
            @else
                <a href="{{ route('enseignant.emploi') }}" @class(['active' => request()->routeIs('enseignant.emploi')])><x-icon name="calendar"/>Mon emploi du temps</a>
            @endif
            @if ($isStaff)
                <a href="{{ route('admin.cahier.index') }}" @class(['active' => request()->routeIs('admin.cahier.*')])><x-icon name="notebook"/>Cahier de textes</a>
            @else
                <a href="{{ route('enseignant.cahier.index') }}" @class(['active' => request()->routeIs('enseignant.cahier.*')])><x-icon name="notebook"/>Cahier de textes</a>
            @endif
            <a href="{{ route('messages.index') }}" @class(['active' => request()->routeIs('messages.*')])><x-icon name="chat"/>Messages</a>
            <a href="{{ route('notifications.index') }}" @class(['active' => request()->routeIs('notifications.*')])><x-icon name="bell"/>Notifications @if ($unreadNotifications)<b class="count" aria-label="{{ $unreadNotifications }} non lues">{{ $unreadNotifications }}</b>@endif</a>
            @if ($isStaff)
                <a href="{{ route('admin.annonces.index') }}" @class(['active' => request()->routeIs('admin.annonces.*', 'annonces.*')])><x-icon name="megaphone"/>Annonces</a>
                <a href="{{ route('admin.envois') }}" @class(['active' => request()->routeIs('admin.envois')])><x-icon name="history"/>Historique des envois</a>
                <a href="{{ route('admin.reglages.edit') }}" @class(['active' => request()->routeIs('admin.reglages.*')])><x-icon name="settings"/>Réglages de l'école</a>
            @endif
        </nav>
        <div class="promo">
            <x-icon name="trophy" size="28" class="promo-icon"/>
            <p>Ensemble pour une éducation d'excellence&nbsp;!</p>
        </div>
        <div class="school">
            {{ config('jangpro.school.name') }}<br>
            {{ config('jangpro.school.city') }} · {{ \App\Models\SchoolYear::current()?->label }}
            <form method="POST" action="{{ route('logout') }}" class="logout">
                @csrf
                <button type="submit">Se déconnecter ({{ auth()->user()->role->label() }})</button>
            </form>
        </div>
    </aside>
    <main>
        <header class="topbar">
            <form class="topsearch" method="GET" action="{{ route('students.index') }}" role="search">
                <x-icon name="search" size="18"/>
                <label class="sr-only" for="top-search">Rechercher un élève</label>
                <input id="top-search" type="search" name="q" placeholder="Rechercher un élève, une classe…" value="{{ request()->routeIs('students.index') ? request('q') : '' }}">
            </form>
            <div class="top-actions">
                <a class="bell" href="{{ route('notifications.index') }}" aria-label="Notifications{{ $unreadNotifications ? ', '.$unreadNotifications.' non lues' : '' }}">
                    <x-icon name="bell" size="22"/>
                    @if ($unreadNotifications)<b class="dot">{{ $unreadNotifications }}</b>@endif
                </a>
                <div class="me">
                    <span class="avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of(auth()->user()->name)->replaceMatches('/\(.*\)/', '')->replace(['M. ', 'Mme '], '')->trim()->substr(0, 1)->upper() }}</span>
                    <span><strong>{{ \Illuminate\Support\Str::of(auth()->user()->name)->replaceMatches('/\s*\(.*\)/', '') }}</strong><small>{{ auth()->user()->role->label() }}</small></span>
                </div>
            </div>
        </header>
        <div class="offline-banner" data-offline-banner hidden role="status"></div>
        @if (session('status'))
            <div class="flash" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
