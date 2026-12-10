@extends('layouts.mobile')
@use('App\Enums\EvaluationKind')

@section('title', 'Mes notes · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
<p><a href="{{ route('enseignant.accueil') }}">‹ Mes classes</a></p>
<h1>Saisie des notes</h1>
<p class="date">{{ $term?->label ?? 'Aucun trimestre en cours' }}</p>

@forelse ($assignments as $a)
    @php($list = $evaluations->get($a->classroom_id.'-'.$a->subject_id, collect()))
    @php($size = $sizes[$a->classroom_id] ?? 0)
    <section class="card">
        <h2>{{ $a->subject->name }} · {{ $a->classroom->name }}</h2>
        <p class="note tight">Note sur {{ $a->classroom->cycle->gradingScale() }} · coefficient {{ $a->coefficient }} · {{ $size }} élèves</p>

        @if ($list->isNotEmpty())
            <ul class="evals">
                @foreach ($list as $e)
                    <li>
                        <a href="{{ route('enseignant.evaluations.show', $e) }}">{{ $e->label }}</a>
                        <span class="note">{{ $e->held_on->format('d/m') }}</span>
                        <span @class(['badge', 'paid' => $e->entered_count >= $size, 'wait' => $e->entered_count < $size])>{{ $e->entered_count }} / {{ $size }} saisies</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($term)
        <details class="new-eval" @if ($errors->any() && (int) old('assignment') === $a->id) open @endif>
            <summary class="btn small">Nouvelle évaluation</summary>
            <form method="POST" action="{{ route('enseignant.evaluations.store') }}">
                @csrf
                <input type="hidden" name="assignment" value="{{ $a->id }}">
                <fieldset class="segmented two">
                    <legend>Type</legend>
                    @foreach (EvaluationKind::cases() as $k)
                        <input type="radio" id="kind-{{ $a->id }}-{{ $k->value }}" name="kind" value="{{ $k->value }}" @checked(old('kind', 'devoir') === $k->value)>
                        <label for="kind-{{ $a->id }}-{{ $k->value }}">{{ $k->label() }}</label>
                    @endforeach
                </fieldset>
                <label for="title-{{ $a->id }}">Intitulé (facultatif)</label>
                <input type="text" id="title-{{ $a->id }}" name="title" maxlength="80" placeholder="ex. dictée, devoir n° 2">
                <label for="date-{{ $a->id }}">Date</label>
                <input type="date" id="date-{{ $a->id }}" name="held_on" value="{{ now()->toDateString() }}" required>
                @if ((int) old('assignment') === $a->id)
                    @foreach ($errors->all() as $message) <p class="error">{{ $message }}</p> @endforeach
                @endif
                <button type="submit" class="btn primary block">Créer et saisir les notes</button>
            </form>
        </details>
        @endif
    </section>
@empty
    <p>Aucune matière ne vous est affectée. Contactez la direction.</p>
@endforelse
@endsection
