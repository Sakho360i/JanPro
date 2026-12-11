{{--
    Barre d'onglets en bas de l'écran (appli parents et enseignants).
    data-offline : la page est gardée à l'avance sur le téléphone pour le hors-ligne.
--}}
@php($user = auth()->user())
@if ($user?->role === \App\Enums\Role::Parent)
    <nav class="tabbar" aria-label="Menu de l'appli">
        <a href="{{ route('parent.accueil') }}" data-offline="home" @class(['on' => request()->routeIs('parent.accueil')])><x-icon name="home"/><span>Accueil</span></a>
        <a href="{{ route('parent.notes') }}" data-offline @class(['on' => request()->routeIs('parent.notes')])><x-icon name="report"/><span>Notes</span></a>
        <a href="{{ route('parent.devoirs') }}" data-offline @class(['on' => request()->routeIs('parent.devoirs')])><x-icon name="notebook"/><span>Devoirs</span></a>
        <a href="{{ route('parent.absences.index') }}" data-offline @class(['on' => request()->routeIs('parent.absences.*')])><x-icon name="clock"/><span>Absences</span></a>
        <a href="{{ route('messages.index') }}" data-offline @class(['on' => request()->routeIs('messages.*', 'annonces.*')])><x-icon name="chat"/><span>Messages</span></a>
    </nav>
@elseif ($user?->role === \App\Enums\Role::Enseignant)
    <nav class="tabbar" aria-label="Menu de l'appli">
        <a href="{{ route('enseignant.accueil') }}" data-offline="home" @class(['on' => request()->routeIs('enseignant.accueil')])><x-icon name="home"/><span>Classes</span></a>
        <a href="{{ route('enseignant.appel.index') }}" data-offline @class(['on' => request()->routeIs('enseignant.appel.*')])><x-icon name="users"/><span>Appel</span></a>
        <a href="{{ route('enseignant.notes') }}" @class(['on' => request()->routeIs('enseignant.notes', 'enseignant.evaluations.*')])><x-icon name="report"/><span>Notes</span></a>
        <a href="{{ route('enseignant.cahier.index') }}" @class(['on' => request()->routeIs('enseignant.cahier.*')])><x-icon name="notebook"/><span>Cahier</span></a>
        <a href="{{ route('messages.index') }}" data-offline @class(['on' => request()->routeIs('messages.*', 'annonces.*')])><x-icon name="chat"/><span>Messages</span></a>
    </nav>
@endif
