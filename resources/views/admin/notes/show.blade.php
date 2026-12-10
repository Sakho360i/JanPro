@extends('layouts.staff')
@use('App\Support\Note')
@use('App\Services\Grades\GradeCalculator')

@section('title', 'Résultats '.$classroom->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
@php($p = $results->progress())
@php($missing = $results->subjectsWithoutComposition())
@php($class = $results->results['class'])
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.notes.index', ['trimestre' => $term->id]) }}">Notes et bulletins</a> · {{ $term->label }}</div>
        <h1>Résultats de la {{ $classroom->name }}</h1>
    </div>
    <div class="actions">
        <a class="btn primary" href="{{ route('admin.notes.report-cards', [$classroom, $term]) }}">{{ $validation ? 'Générer les bulletins (PDF)' : 'Aperçu des bulletins (PDF provisoire)' }}</a>
        @can('validateResults', $term)
            @if ($validation)
                <form method="POST" action="{{ route('admin.notes.reopen', [$classroom, $term]) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn" type="submit">Rouvrir la saisie</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.notes.validate', [$classroom, $term]) }}">
                    @csrf
                    <button class="btn" type="submit">Valider les résultats</button>
                </form>
            @endif
        @endcan
    </div>
</div>

<div class="kpis">
    <div class="card kpi"><div class="label">Moyenne de la classe</div><div class="value">{{ Note::format($class['average']) }}</div><div class="sub">sur {{ $results->scale }}</div></div>
    <div class="card kpi"><div class="label">Plus forte / plus faible</div><div class="value">{{ Note::format($class['highest']) }}</div><div class="sub">plus faible : {{ Note::format($class['lowest']) }}</div></div>
    <div class="card kpi"><div class="label">Notes saisies</div><div class="value">{{ $p['entered'] }}</div><div class="sub">sur {{ $p['expected'] }} attendues ({{ $results->evaluations->count() }} évaluations)</div></div>
    <div @class(['card', 'kpi', 'alert' => ! $validation])>
        <div class="label">Résultats</div>
        <div class="value">{{ $validation ? 'Validés' : 'À valider' }}</div>
        <div class="sub">{{ $validation ? 'le '.$validation->validated_at->format('d/m/Y').' par '.($validation->validator?->name ?? '—').' · visibles des parents' : 'les parents ne voient pas encore le bulletin' }}</div>
    </div>
</div>

@if (! $validation && ($missing->isNotEmpty() || $p['entered'] < $p['expected']))
    <div class="card alert" role="note">
        <strong>Avant de valider :</strong>
        @if ($p['entered'] < $p['expected']) {{ $p['expected'] - $p['entered'] }} notes ne sont pas encore saisies. @endif
        @if ($missing->isNotEmpty()) Pas de composition pour : {{ $missing->map(fn ($cs) => $cs->subject->name)->join(', ', ' et ') }}. @endif
        La validation verrouille les notes et rend les bulletins visibles des parents.
    </div>
@endif

<section class="card flush results-wrap">
    <table class="results">
        <thead>
            <tr>
                <th>Rang</th><th>Élève</th>
                @foreach ($results->subjects as $cs)
                    <th class="num vert" title="{{ $cs->subject->name }} (coef. {{ $cs->coefficient }})">{{ Str::limit($cs->subject->name, 10, '.') }}<br><small>coef. {{ $cs->coefficient }}</small></th>
                @endforeach
                <th class="num">Moyenne</th><th>Appréciation</th><th><span class="sr-only">Bulletin</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($order as $s)
            @php($r = $results->forStudent($s->id))
            <tr>
                <td class="rank">{{ GradeCalculator::rankLabel($r['rank'], $r['ex_aequo'], $s->gender) }}</td>
                <td class="strong">{{ $s->last_name }} {{ $s->first_name }}</td>
                @foreach ($results->subjects as $cs)
                    <td class="num">{{ Note::format($r['subjects'][$cs->subject_id]['average'] ?? null) }}</td>
                @endforeach
                <td class="num strong">{{ Note::format($r['average']) }}</td>
                <td>{{ $results->appreciation($r['average']) ?? '—' }}@if ($m = $results->mention($r['average'])) <span class="badge paid">{{ $m }}</span>@endif</td>
                <td><a class="btn small ghost" href="{{ route('report-cards.show', [$term, $s]) }}">PDF</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
@endsection
