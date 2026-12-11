<nav class="tabs" aria-label="Emplois du temps">
    <a href="{{ route('admin.emplois.index') }}" @class(['tab', 'on' => request()->routeIs('admin.emplois.index', 'admin.emplois.classe')])>Classes</a>
    <a href="{{ route('admin.emplois.enseignants') }}" @class(['tab', 'on' => request()->routeIs('admin.emplois.enseignants', 'admin.emplois.enseignant')])>Enseignants</a>
    <a href="{{ route('admin.emplois.salles') }}" @class(['tab', 'on' => request()->routeIs('admin.emplois.salles', 'admin.emplois.salle')])>Salles</a>
</nav>
