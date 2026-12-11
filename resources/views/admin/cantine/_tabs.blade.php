<nav class="tabs" aria-label="Cantine">
    <a href="{{ route('admin.cantine.index') }}" @class(['tab', 'on' => request()->routeIs('admin.cantine.index')])>Vue d'ensemble et menus</a>
    <a href="{{ route('admin.cantine.inscrits') }}" @class(['tab', 'on' => request()->routeIs('admin.cantine.inscrits')])>Élèves inscrits</a>
    <a href="{{ route('admin.cantine.pointage') }}" class="tab">Pointage des repas ›</a>
</nav>
