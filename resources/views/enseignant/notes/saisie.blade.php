@extends('layouts.mobile')
@use('App\Support\Note')

@section('title', $evaluation->subject->name.' · '.$evaluation->classroom->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
@php($locked = $evaluation->isLocked())
<header class="saisie-head">
    <div class="saisie-bar">
        <a class="back" href="{{ route('enseignant.notes') }}" aria-label="Retour à mes évaluations">‹</a>
        <span class="saved" id="saved-at" data-saved="{{ $stats['saved_at'] }}" aria-live="polite">
            {{ $locked ? 'Résultats validés' : 'Enregistré '.$evaluation->updated_at->locale('fr')->diffForHumans() }}
        </span>
    </div>
    <div class="kicker">{{ $evaluation->label }} · {{ $evaluation->term->label }}</div>
    <h1>{{ $evaluation->subject->name }} · {{ $evaluation->classroom->name }}</h1>
</header>

<div class="chips">
    <span class="chip">Note sur {{ $evaluation->scale }}</span>
    @if ($coefficient) <span class="chip">Coefficient {{ $coefficient }}</span> @endif
    <span class="chip count" id="progress">{{ $stats['entered'] }} / {{ $stats['total'] }} saisies</span>
</div>

@if ($locked)
    <p class="flash">La direction a validé les résultats du trimestre pour cette classe : les notes ne sont plus modifiables.</p>
@else
    <p class="note tight">Tapez une note (virgule ou point), « abs » pour un absent, ou laissez vide. Chaque note est enregistrée automatiquement.</p>
@endif

<form method="POST" action="{{ route('enseignant.evaluations.update', $evaluation) }}" id="saisie" data-evaluation="{{ $evaluation->id }}" data-scale="{{ $evaluation->scale }}" novalidate>
    @csrf
    @method('PUT')
    <ol class="grades">
        @foreach ($students as $s)
            @php($g = $grades->get($s->id))
            @php($value = old('notes.'.$s->id, $g ? ($g->is_absent ? 'abs' : Note::format($g->score)) : ''))
            <li @class(['grade-row', 'invalid' => $errors->has('notes.'.$s->id)])>
                <label for="note-{{ $s->id }}">{{ $s->first_name }} {{ $s->last_name }}</label>
                <input type="text" id="note-{{ $s->id }}" name="notes[{{ $s->id }}]" value="{{ $value }}"
                       inputmode="decimal" autocomplete="off" placeholder="—" maxlength="5" data-student="{{ $s->id }}" @disabled($locked)>
                @error('notes.'.$s->id) <p class="error">{{ $message }}</p> @enderror
            </li>
        @endforeach
    </ol>

    <div class="saisie-foot">
        <div class="avg"><span>Moyenne provisoire de la classe</span> <strong id="average">{{ $stats['average'] ?? '—' }} / {{ $evaluation->scale }}</strong></div>
        <p class="sync" id="sync" role="status" hidden></p>
        @unless ($locked)
            <button type="submit" class="btn primary block">Enregistrer les notes</button>
        @endunless
    </div>
</form>

@unless ($locked)
    @if ($stats['entered'] === 0 && $grades->isEmpty())
    <form method="POST" action="{{ route('enseignant.evaluations.destroy', $evaluation) }}" class="danger-zone">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn small ghost">Supprimer cette évaluation (aucune note saisie)</button>
    </form>
    @endif
    <script src="{{ asset('js/notes.js') }}" defer></script>
@endunless
@endsection
