@extends('layouts.staff')
@use('App\Support\Fcfa')

@section('title', 'Transport scolaire · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<div class="top">
    <div>
        <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</div>
        <h1>Transport scolaire</h1>
    </div>
    <div class="actions">
        <a class="btn ghost" href="{{ route('admin.transport.inscrits') }}">Inscrire un élève</a>
        <a class="btn primary" href="{{ route('transport.accueil') }}">Pointer dans le bus</a>
    </div>
</div>
@include('admin.transport._tabs')

<div class="kpis">
    <div class="card kpi"><div><div class="label">Élèves transportés</div><div class="value">{{ $active }}</div><div class="sub">sur {{ $seats }} places dans {{ $lines->where('is_active', true)->count() }} lignes</div></div></div>
    <div class="card kpi"><div>
        <div class="label">Absents au bus aujourd'hui</div>
        <div class="value">{{ $isSchoolDay ? $absentToday->count() : '—' }}</div>
        <div class="sub">{{ $isSchoolDay ? 'parents prévenus par SMS' : 'pas de ramassage ce jour' }}</div>
    </div></div>
    <div class="card kpi"><div><div class="label">Forfaits du mois</div><div class="value">{{ Fcfa::format($invoiced) }}</div><div class="sub">FCFA facturés en {{ $today->locale('fr')->isoFormat('MMMM') }}</div></div></div>
    <div class="card kpi"><div><div class="label">Encaissé</div><div class="value">{{ Fcfa::format($collected) }}</div><div @class(['sub', 'good' => $invoiced > 0 && $collected >= $invoiced])>{{ $invoiced > 0 ? floor(100 * $collected / $invoiced).' % des forfaits' : 'aucun forfait facturé' }}</div></div></div>
</div>

<div class="grid-2">
    <div class="stack">
        <section class="card flush">
            <div class="card-head pad"><h2>Lignes et trajets du jour</h2></div>
            <table class="bus-table">
                <thead><tr><th>Ligne</th><th>Véhicule · chauffeur</th><th>Remplissage</th><th>Matin</th><th>Soir</th></tr></thead>
                <tbody>
                @forelse ($lines as $line)
                    @php($n = $riders[$line->id] ?? 0)
                    @php($cap = $line->capacity())
                    @php($t = ($trips->get($line->id) ?? collect())->keyBy(fn ($x) => $x->period->value))
                    <tr @class(['muted' => ! $line->is_active])>
                        <td class="strong"><a href="{{ route('admin.transport.lignes.show', $line) }}">{{ $line->name }}</a><br><small class="note">{{ $line->stops_count }} arrêts · {{ $line->attendant?->name ?? 'sans accompagnateur' }}</small></td>
                        <td>{{ $line->vehicle?->plate ?? '—' }}<br><small class="note">{{ $line->driver?->name ?? 'pas de chauffeur' }}</small></td>
                        <td class="nowrap">
                            <span class="fill"><span class="bar"><b class="w{{ $cap > 0 ? min(100, (int) (round(100 * $n / $cap / 10) * 10)) : 0 }}"></b></span> {{ $n }} / {{ $cap ?: '—' }}</span>
                        </td>
                        @foreach (['matin', 'soir'] as $p)
                            <td class="nowrap">
                                @if (! $line->is_active)
                                    <span class="note">hors service</span>
                                @elseif ($t->get($p)?->isRecorded())
                                    <span class="badge {{ $t->get($p)->absent_count ? 'wait' : 'paid' }}">{{ $t->get($p)->recorded_at->format('G\hi') }} · {{ $t->get($p)->absent_count }} abs.</span>
                                @else
                                    <span class="badge">à faire</span>
                                @endif
                                @if ($t->get($p)?->delay_minutes)
                                    <br><span class="badge late">retard {{ $t->get($p)->delay_minutes }} min</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="5">Aucune ligne. Créez la première ci-contre.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section class="card">
            <div class="card-head"><h2>Absents au bus aujourd'hui</h2></div>
            @forelse ($absentToday as $b)
                <p class="journal"><strong>{{ $b->student->full_name }}</strong> <span class="note">{{ $b->student->classroom?->name }} · {{ $b->trip->line->name }}, {{ mb_strtolower($b->trip->period->label()) }}</span>
                    @if ($b->parent_notified_at) <span class="badge paid">parent prévenu</span> @endif</p>
            @empty
                <p class="note tight">Aucun absent signalé par les accompagnateurs.</p>
            @endforelse
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>À surveiller</h2><span class="badge {{ $alerts ? 'late' : 'paid' }}">{{ count($alerts) }}</span></div>
            @forelse ($alerts as $a)
                <p class="journal"><span class="badge {{ $a['level'] }}">!</span> {{ $a['text'] }}</p>
            @empty
                <p class="note tight">Papiers des véhicules, permis et lignes en ordre.</p>
            @endforelse
        </section>

        <section class="card">
            <div class="card-head"><h2>Nouvelle ligne</h2></div>
            <form method="POST" action="{{ route('admin.transport.lignes.store') }}">
                @csrf
                <label for="ln">Nom de la ligne</label>
                <input id="ln" type="text" name="name" maxlength="80" value="{{ old('name') }}" placeholder="ex. Ligne 5 · Cité Malick Sy" required>
                @include('admin.transport._assign', ['line' => null])
                @if ($errors->any()) <p class="error">{{ $errors->first() }}</p> @endif
                <button class="btn primary block" type="submit">Créer la ligne</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><h2>Tarifs (provisoires)</h2></div>
            <ul class="rules">
                @foreach ($prices as $zone => $price)
                    <li>Zone {{ $zone }} : {{ Fcfa::format($price) }} FCFA par mois (aller-retour)</li>
                @endforeach
                <li>Aller seul ou retour seul : {{ config('transport.one_way_percent') }} % du forfait</li>
            </ul>
            <p class="note">Forfait facturé le 1er du mois avec les mensualités, payé au guichet, par Wave ou par Orange Money.</p>
        </section>
    </div>
</div>
@endsection
