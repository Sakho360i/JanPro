@extends('layouts.staff')
@use('App\Support\Fcfa')

@section('title', 'Cantine · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<div class="top">
    <div>
        <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</div>
        <h1>Cantine</h1>
    </div>
    <div class="actions">
        <a class="btn primary" href="{{ route('admin.cantine.pointage') }}">Pointer les repas</a>
    </div>
</div>
@include('admin.cantine._tabs')

<div class="kpis">
    <div class="card kpi"><div class="label">Élèves inscrits</div><div class="value">{{ $active }}</div><div class="sub">inscriptions actives aujourd'hui</div></div>
    <div class="card kpi">
        <div class="label">Repas servis aujourd'hui</div>
        <div class="value">{{ $isServiceDay ? $servedToday : '—' }}</div>
        <div class="sub">{{ $isServiceDay ? ($absentSubscribed ? $absentSubscribed.' inscrit(s) absent(s) à l\'appel' : 'sur '.$active.' inscrits') : 'pas de service ce jour' }}</div>
    </div>
    <div class="card kpi"><div class="label">Forfaits du mois</div><div class="value">{{ Fcfa::format($invoiced) }}</div><div class="sub">FCFA facturés en {{ $today->locale('fr')->isoFormat('MMMM') }}</div></div>
    <div class="card kpi"><div class="label">Encaissé</div><div class="value">{{ Fcfa::format($collected) }}</div><div @class(['sub', 'good' => $invoiced > 0 && $collected >= $invoiced])>{{ $invoiced > 0 ? floor(100 * $collected / $invoiced).' % des forfaits' : 'aucun forfait facturé' }}</div></div>
</div>

<div class="grid-2">
    <div class="stack">
    <section class="card">
        <div class="card-head">
            <h2>Menus de la semaine du {{ $monday->locale('fr')->isoFormat('D MMMM') }}</h2>
            <div class="actions">
                <a class="btn small ghost" href="{{ route('admin.cantine.index', ['semaine' => $monday->copy()->subWeek()->toDateString()]) }}" aria-label="Semaine précédente">‹</a>
                <a class="btn small ghost" href="{{ route('admin.cantine.index', ['semaine' => $monday->copy()->addWeek()->toDateString()]) }}" aria-label="Semaine suivante">›</a>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.cantine.menus.save') }}">
            @csrf
            <input type="hidden" name="semaine" value="{{ $monday->toDateString() }}">
            <table class="menu-edit">
                <thead><tr><th>Jour</th><th>Entrée</th><th>Plat</th><th>Dessert</th><th>Allergènes</th></tr></thead>
                <tbody>
                @foreach ($days as $d)
                    @php($k = $d->toDateString())
                    @php($m = $menus->get($k))
                    <tr @class(['today' => $d->isSameDay($today)])>
                        <td class="strong nowrap">{{ ucfirst($d->locale('fr')->isoFormat('ddd D/MM')) }}</td>
                        <td><label class="sr-only" for="s-{{ $k }}">Entrée</label><input id="s-{{ $k }}" type="text" name="menus[{{ $k }}][starter]" maxlength="120" value="{{ old("menus.$k.starter", $m?->starter) }}"></td>
                        <td><label class="sr-only" for="m-{{ $k }}">Plat</label><input id="m-{{ $k }}" type="text" name="menus[{{ $k }}][main]" maxlength="120" value="{{ old("menus.$k.main", $m?->main) }}" placeholder="Plat principal"></td>
                        <td><label class="sr-only" for="d-{{ $k }}">Dessert</label><input id="d-{{ $k }}" type="text" name="menus[{{ $k }}][dessert]" maxlength="120" value="{{ old("menus.$k.dessert", $m?->dessert) }}"></td>
                        <td><label class="sr-only" for="a-{{ $k }}">Allergènes</label><input id="a-{{ $k }}" type="text" name="menus[{{ $k }}][allergens]" maxlength="120" value="{{ old("menus.$k.allergens", $m?->allergens) }}" placeholder="ex. arachide"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($errors->any()) <p class="error">{{ $errors->first() }}</p> @endif
            <div class="actions menu-save">
                <button class="btn primary" type="submit">Enregistrer les menus</button>
                <span class="note tight">Un plat vide = pas de menu publié ce jour-là. Les parents voient les menus dans leur application.</span>
            </div>
        </form>
    </section>

        <section class="card">
            <div class="card-head"><h2>Repas du jour par classe</h2><a href="{{ route('admin.cantine.pointage') }}">Pointer</a></div>
            <ul class="class-grid">
            @forelse ($byClass as $c)
                <li>
                    <a href="{{ route('admin.cantine.pointage.classe', $c) }}">
                        <strong>{{ $c->name }}</strong>
                        <span @class(['badge', 'paid' => $c->served_count > 0, 'wait' => $c->served_count === 0])>{{ $c->served_count }} / {{ $c->subscribed_count }}</span>
                    </a>
                </li>
            @empty
                <li class="note">Aucun élève inscrit à la cantine.</li>
            @endforelse
            </ul>
            <p class="note tight">Repas pointés / élèves inscrits. Une classe à 0 n'a pas encore été pointée.</p>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Allergies à connaître</h2><span class="badge {{ $allergies->isEmpty() ? 'paid' : 'late' }}">{{ $allergies->count() }}</span></div>
            @forelse ($allergies as $s)
                <p class="journal"><strong>{{ $s->student->full_name }}</strong> <span class="note">{{ $s->student->classroom?->name }}</span><br>{{ $s->allergies }}</p>
            @empty
                <p class="note tight">Aucune allergie signalée.</p>
            @endforelse
        </section>

        <section class="card">
            <div class="card-head"><h2>Tarifs (provisoires)</h2></div>
            <ul class="rules">
                <li>Élémentaire : {{ Fcfa::format($prices['elementaire']) }} FCFA par mois</li>
                <li>Collège : {{ Fcfa::format($prices['college']) }} FCFA par mois</li>
                <li>Lycée : {{ Fcfa::format($prices['lycee']) }} FCFA par mois</li>
            </ul>
            <p class="note">Forfait facturé le 1er du mois avec les mensualités et payé au guichet, par Wave ou par Orange Money. Pas de remboursement des repas non pris.</p>
        </section>
    </div>
</div>
@endsection
