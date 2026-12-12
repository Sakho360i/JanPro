<nav class="tabs" aria-label="Transport">
    <a href="{{ route('admin.transport.index') }}" @class(['tab', 'on' => request()->routeIs('admin.transport.index', 'admin.transport.lignes.*')])>Lignes et trajets du jour</a>
    <a href="{{ route('admin.transport.inscrits') }}" @class(['tab', 'on' => request()->routeIs('admin.transport.inscrits')])>Élèves inscrits</a>
    <a href="{{ route('admin.transport.vehicules') }}" @class(['tab', 'on' => request()->routeIs('admin.transport.vehicules')])>Véhicules et chauffeurs</a>
    <a href="{{ route('transport.accueil') }}" class="tab">Pointer dans le bus ›</a>
</nav>
