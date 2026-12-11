@extends('layouts.staff')
@use('App\Support\Note')

@section('title', 'Notes et bulletins · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
<div class="top">
    <div>
        <div class="date">{{ $term->label }} · du {{ $term->starts_on->format('d/m') }} au {{ $term->ends_on->format('d/m/Y') }}@if ($term->report_cards_on) · bulletins annoncés aux parents pour le {{ $term->report_cards_on->format('d/m') }}@endif</div>
        <h1>Notes et bulletins</h1>
    </div>
</div>

<nav class="tabs" aria-label="Trimestre">
    @foreach ($terms as $t)
        <a href="{{ route('admin.notes.index', ['trimestre' => $t->id]) }}" @class(['tab', 'on' => $t->is($term)])>{{ $t->label }}</a>
    @endforeach
</nav>

<section class="card flush">
    <table>
        <thead>
            <tr><th>Classe</th><th class="num">Élèves</th><th class="num">Évaluations</th><th>Notes saisies</th><th class="num">Moy. de classe</th><th>Résultats</th><th class="num"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            @php($p = $row['progress'])
            <tr>
                <td class="strong"><a href="{{ route('admin.notes.show', [$row['classroom'], $term]) }}">{{ $row['classroom']->name }}</a></td>
                <td class="num">{{ $row['results']->students->count() }}</td>
                <td class="num">{{ $row['results']->evaluations->count() }}</td>
                <td>
                    @if ($p['expected'])
                        <progress value="{{ $p['entered'] }}" max="{{ $p['expected'] }}"></progress>
                        <span class="note">{{ $p['entered'] }} / {{ $p['expected'] }}</span>
                    @else
                        <span class="note">Aucune évaluation</span>
                    @endif
                </td>
                <td class="num">{{ Note::format($row['results']->results['class']['average']) }} / {{ $row['results']->scale }}</td>
                <td>
                    @if ($row['validation'])
                        <span class="badge paid">Validés le {{ $row['validation']->validated_at->format('d/m') }}</span>
                    @else
                        <span class="badge wait">À valider</span>
                    @endif
                </td>
                <td class="num nowrap">
                    <a class="btn small ghost" href="{{ route('admin.notes.show', [$row['classroom'], $term]) }}">Voir</a>
                    <a class="btn small" href="{{ route('admin.notes.report-cards', [$row['classroom'], $term]) }}">Bulletins PDF</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
<p class="note">Moyenne de matière = moyenne des devoirs et de la composition (poids {{ implode(' / ', config('notes.weights')) }}) ; moyenne générale pondérée par les coefficients. Barème et appréciations réglables dans les <a href="{{ route('admin.reglages.edit') }}#notes">réglages de l'école</a>.</p>
@endsection
