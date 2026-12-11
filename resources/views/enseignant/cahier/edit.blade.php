@extends('layouts.mobile')

@section('title', 'Modifier une séance · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cahier.css') }}">
<p><a href="{{ route('enseignant.cahier.index', ['matiere' => $entry->classroom_subject_id]) }}">‹ Cahier de textes</a></p>
<h1>Modifier la séance</h1>
<p class="date">{{ $entry->assignment->classroom->name }} · {{ $entry->assignment->subject->name }}</p>

<section class="card">
    <form method="POST" action="{{ route('enseignant.cahier.update', $entry) }}">
        @csrf
        @method('PUT')
        @include('enseignant.cahier._form', ['entry' => $entry])
        <button type="submit" class="btn primary block">Enregistrer</button>
    </form>
</section>

<form method="POST" action="{{ route('enseignant.cahier.destroy', $entry) }}" class="danger-zone">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn small ghost">Supprimer cette séance</button>
</form>
@endsection
