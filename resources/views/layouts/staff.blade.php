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
<div class="app">
    <aside class="sidebar">
        <div class="brand"><span class="logo">J</span> JàngPro</div>
        <nav class="nav">
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>Tableau de bord</a>
            @else
                <a href="{{ route('enseignant.accueil') }}" @class(['active' => request()->routeIs('enseignant.*')])>Mes classes</a>
            @endif
            <a href="{{ route('students.index') }}" @class(['active' => request()->routeIs('students.*')])>Élèves et inscriptions</a>
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.inscriptions.index') }}" @class(['active' => request()->routeIs('admin.inscriptions.*', 'admin.reinscriptions.*')])>Dossiers d'inscription</a>
            @endif
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.payments.index') }}" @class(['active' => request()->routeIs('admin.payments.*', 'admin.receipts.*')])>Scolarité et paiements</a>
            @endif
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.absences.index') }}" @class(['active' => request()->routeIs('admin.absences.*')])>Vie scolaire</a>
            @else
                <a href="{{ route('enseignant.appel.index') }}">Faire l'appel</a>
            @endif
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.notes.index') }}" @class(['active' => request()->routeIs('admin.notes.*')])>Notes et bulletins</a>
            @else
                <a href="{{ route('enseignant.notes') }}" @class(['active' => request()->routeIs('enseignant.notes', 'enseignant.evaluations.*')])>Saisie des notes</a>
            @endif
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.cahier.index') }}" @class(['active' => request()->routeIs('admin.cahier.*')])>Cahier de textes</a>
            @else
                <a href="{{ route('enseignant.cahier.index') }}" @class(['active' => request()->routeIs('enseignant.cahier.*')])>Cahier de textes</a>
            @endif
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.cantine.index') }}" @class(['active' => request()->routeIs('admin.cantine.*')])>Cantine</a>
            @endif
            @php($unreadNotifications = auth()->user()->unreadNotifications()->count())
            <a href="{{ route('messages.index') }}" @class(['active' => request()->routeIs('messages.*')])>Messages</a>
            <a href="{{ route('notifications.index') }}" @class(['active' => request()->routeIs('notifications.*')])>Notifications @if ($unreadNotifications)<b class="count" aria-label="{{ $unreadNotifications }} non lues">{{ $unreadNotifications }}</b>@endif</a>
            @if (auth()->user()->isStaff())
                <a href="{{ route('admin.annonces.index') }}" @class(['active' => request()->routeIs('admin.annonces.*', 'annonces.*')])>Annonces</a>
                <a href="{{ route('admin.envois') }}" @class(['active' => request()->routeIs('admin.envois')])>Historique des envois</a>
            @endif
            @if (auth()->user()->isStaff())
                <span class="soon">Paramètres <small>bientôt</small></span>
            @endif
        </nav>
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
        @if (session('status'))
            <div class="flash" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
