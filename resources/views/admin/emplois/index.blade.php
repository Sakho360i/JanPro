@extends('layouts.staff')

@section('title', 'Emplois du temps · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top">
    <div>
        <div class="date">{{ \App\Models\SchoolYear::current()?->label }} · semaine type</div>
        <h1>Emplois du temps</h1>
    </div>
</div>
@include('admin.emplois._tabs')

<div class="kpis">
    <div class="card kpi"><div class="label">Heures placées</div><div class="value">{{ $placed }}</div><div class="sub">sur {{ $expected }} prévues par semaine</div></div>
    <div @class(['card', 'kpi', 'alert' => $expected > $placed])><div class="label">Heures à placer</div><div class="value">{{ max(0, $expected - $placed) }}</div><div class="sub">toutes classes confondues</div></div>
    <div @class(['card', 'kpi', 'alert' => $withoutTeacher > 0])><div class="label">Sans enseignant</div><div class="value">{{ $withoutTeacher }}</div><div class="sub">heure(s) avec enseignant à affecter</div></div>
    <div class="card kpi"><div class="label">Créneaux par semaine</div><div class="value">{{ $open }}</div><div class="sub">du lundi au vendredi, + samedi matin facultatif · {{ $teachers }} enseignants</div></div>
</div>

<section class="card">
    <div class="card-head"><h2>Classes</h2></div>
    <table>
        <thead><tr><th>Classe</th><th class="num">Placées</th><th class="num">Prévues</th><th>Avancement</th><th class="num">Sans enseignant</th><th></th></tr></thead>
        <tbody>
        @foreach ($classes as $c)
            @php($pct = $c->expected ? min(100, (int) floor(100 * $c->placed / $c->expected)) : 0)
            <tr>
                <td class="strong"><a href="{{ route('admin.emplois.classe', $c) }}">{{ $c->name }}</a></td>
                <td class="num">{{ $c->placed }} h</td>
                <td class="num">{{ $c->expected }} h</td>
                <td>
                    <span class="bar" aria-hidden="true"><span class="w{{ intdiv($pct, 10) * 10 }}"></span></span>
                    @if ($c->placed >= $c->expected && $c->expected > 0)
                        <span class="badge paid">Complet</span>
                    @else
                        <span class="badge wait">{{ $c->expected - $c->placed }} h à placer</span>
                    @endif
                </td>
                <td class="num">@if ($c->without_teacher)<span class="badge late">{{ $c->without_teacher }} h</span>@else — @endif</td>
                <td class="num"><a class="btn small" href="{{ route('admin.emplois.classe', $c) }}">Ouvrir</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
@endsection
