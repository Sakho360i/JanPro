@extends('layouts.staff')
@use('App\Support\Fcfa')

@section('title', 'Tableau de bord · JàngPro')

@section('content')
<div class="top">
    <div>
        <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</div>
        <h1>Bonjour, {{ auth()->user()->name }}</h1>
    </div>
    <div>
        <button class="btn" type="button" disabled title="Module Messages à venir">Envoyer un message</button>
        <a class="btn primary" href="{{ route('admin.inscriptions.create') }}">+ Nouvelle inscription</a>
    </div>
</div>

<section class="kpis" aria-label="Indicateurs du jour">
    <div class="card kpi">
        <div class="label">Élèves inscrits</div>
        <div class="value">{{ Fcfa::format($enrolment['total']) }}</div>
        <div class="sub good">+{{ $enrolment['since_start'] }} depuis la rentrée</div>
    </div>
    <div class="card kpi">
        <div class="label">Présents aujourd'hui</div>
        <div class="value">{{ $attendance['rate'] !== null ? $attendance['rate'].' %' : '—' }}</div>
        <div class="sub">
            @if ($attendance['recorded'] > 0)
                {{ $attendance['absent'] }} absents, {{ $attendance['late'] }} retards
            @else
                Aucun appel saisi aujourd'hui
            @endif
        </div>
    </div>
    <div class="card kpi">
        <div class="label">Encaissé en {{ $today->locale('fr')->isoFormat('MMMM') }}</div>
        <div class="value">{{ Fcfa::short($collection['collected']) }}</div>
        <progress value="{{ $collection['rate'] }}" max="100">{{ $collection['rate'] }} %</progress>
        <div class="sub">{{ $collection['rate'] }} % des {{ Fcfa::short($collection['expected']) }} FCFA attendus</div>
    </div>
    <div @class(['card', 'kpi', 'alert' => $late['families'] > 0])>
        <div class="label">Familles en retard</div>
        <div class="value">{{ $late['families'] }}</div>
        <div class="sub">{{ Fcfa::short($late['amount']) }} FCFA à relancer</div>
    </div>
</section>

<div class="grid-2">
    <section class="card">
        <div class="card-head">
            <h2>Mensualités en retard</h2>
            <span class="note">5 plus anciens retards sur {{ $late['families'] }} famille(s)</span>
        </div>
        @if ($lateStudents->isEmpty())
            <p class="note">Aucune mensualité en retard.</p>
        @else
        <table>
            <thead>
                <tr><th>Élève</th><th>Classe</th><th>Tuteur</th><th class="num">Montant dû</th><th class="num">Retard</th><th class="num">Action</th></tr>
            </thead>
            <tbody>
            @foreach ($lateStudents as $row)
                <tr>
                    <td class="strong"><a href="{{ route('students.show', $row['student']) }}">{{ $row['student']->full_name }}</a></td>
                    <td>{{ $row['student']->classroom?->name }}</td>
                    <td>{{ $row['student']->guardians->first()?->phone ?? '—' }}</td>
                    <td class="num">{{ Fcfa::format($row['balance']) }}</td>
                    <td class="num">{{ $row['days_late'] }} j</td>
                    <td class="num">
                        <form method="POST" action="{{ route('admin.fees.remind', $row['fee']) }}">
                            @csrf
                            <button class="btn small" type="submit">Relancer</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </section>

    <div class="stack">
        <section class="card">
            <h2>Moyens de paiement</h2>
            <p class="note">Encaissements du mois</p>
            @foreach ($methods as $m)
                <div class="method">
                    <div class="row"><span>{{ $m['method'] === \App\Enums\PaymentMethod::Especes ? 'Espèces au secrétariat' : $m['method']->label() }}</span><strong>{{ $m['percent'] }} %</strong></div>
                    <progress class="{{ $m['method']->value }}" value="{{ $m['percent'] }}" max="100">{{ $m['percent'] }} %</progress>
                </div>
            @endforeach
        </section>
        <section class="card">
            <h2>À faire aujourd'hui</h2>
            <ul class="todo">
                <li>Valider les bulletins du 1er trimestre (CM1, CM2)</li>
                <li @class(['ok' => $pendingEnrolments === 0])><a href="{{ route('admin.inscriptions.index') }}">{{ $pendingEnrolments }} pré-inscription{{ $pendingEnrolments > 1 ? 's' : '' }} en attente</a></li>
                <li class="ok">Réunion parents de 3e, samedi 10 h</li>
            </ul>
            <p class="note">Pré-inscriptions : nombre réel. Autres lignes : exemples, à relier aux modules.</p>
        </section>
    </div>
</div>

<p class="note">Données fictives de démonstration. Aucune relance ni aucun paiement réel n'est envoyé.</p>
@endsection
