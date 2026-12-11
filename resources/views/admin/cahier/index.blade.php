@extends('layouts.staff')
@use('App\Services\Logbook\LogbookWeek')

@section('title', 'Cahier de textes · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cahier.css') }}">
<div class="top">
    <div>
        <div class="date">{{ LogbookWeek::label($monday) }}</div>
        <h1>Cahier de textes</h1>
    </div>
    <nav class="week-nav" aria-label="Semaine">
        <a class="btn small ghost" href="{{ route('admin.cahier.index', ['semaine' => $monday->copy()->subWeek()->toDateString()]) }}">‹ Semaine précédente</a>
        @if ($monday->lt(LogbookWeek::start($today)))
            <a class="btn small ghost" href="{{ route('admin.cahier.index', ['semaine' => $monday->copy()->addWeek()->toDateString()]) }}">Semaine suivante ›</a>
        @endif
    </nav>
</div>

<div class="kpis">
    <div class="card kpi"><div class="label">Séances notées</div><div class="value">{{ $totals['lessons'] }}</div><div class="sub">cette semaine</div></div>
    <div class="card kpi"><div class="label">Travaux donnés</div><div class="value">{{ $totals['homework'] }}</div><div class="sub">cette semaine</div></div>
    <div @class(['card', 'kpi', 'alert' => $totals['stale'] > 0])><div class="label">Matières en retard</div><div class="value">{{ $totals['stale'] }}</div><div class="sub">aucune séance depuis {{ config('cahier.stale_after_days') }} jours</div></div>
    <div class="card kpi"><div class="label">Classes visées</div><div class="value">{{ $totals['visas'] }} / {{ $rows->count() }}</div><div class="sub">pour cette semaine</div></div>
</div>

<section class="card flush">
    <table>
        <thead>
            <tr><th>Classe</th><th class="num">Séances</th><th class="num">Travaux</th><th>Remplissage</th><th>Visa</th><th class="num"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>
                <td class="strong"><a href="{{ route('admin.cahier.show', [$row['classroom'], 'semaine' => $monday->toDateString()]) }}">{{ $row['classroom']->name }}</a></td>
                <td class="num">{{ $row['lessons'] }}</td>
                <td class="num">{{ $row['homework'] }}</td>
                <td>
                    @if ($row['assigned'] === 0)
                        <span class="note">Aucun enseignant affecté</span>
                    @elseif ($row['stale']->isEmpty())
                        <span class="badge paid">À jour</span>
                    @else
                        <span class="badge late">{{ $row['stale']->count() }} en retard</span>
                        <span class="note">{{ $row['stale']->pluck('subject.name')->join(', ') }}</span>
                    @endif
                </td>
                <td>
                    @if ($row['visa'])
                        <span class="badge paid">Visée le {{ $row['visa']->signed_at->format('d/m') }}</span>
                    @else
                        <span class="badge wait">Non visée</span>
                    @endif
                </td>
                <td class="num"><a class="btn small ghost" href="{{ route('admin.cahier.show', [$row['classroom'], 'semaine' => $monday->toDateString()]) }}">Voir</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
<p class="note">Une matière est « en retard » si son enseignant n'a noté aucune séance depuis {{ config('cahier.stale_after_days') }} jours. Délai réglable dans les <a href="{{ route('admin.reglages.edit') }}#cahier">réglages de l'école</a>.</p>
@endsection
