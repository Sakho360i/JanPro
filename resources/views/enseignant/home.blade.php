@extends('layouts.staff')

@section('title', 'Mes classes · JàngPro')

@section('content')
<div class="top"><div><h1>Mes classes</h1><div class="date">Bonjour, {{ auth()->user()->name }}</div></div><a class="btn primary" href="{{ route('enseignant.appel.index') }}">Faire l'appel</a></div>
<section class="card">
    <table>
        <thead><tr><th>Classe</th><th>Matière</th><th class="num">Élèves</th></tr></thead>
        <tbody>
        @forelse ($classrooms as $c)
            <tr><td class="strong"><a href="{{ route('students.index') }}">{{ $c->name }}</a></td><td>{{ $c->pivot->subject }}</td><td class="num">{{ $c->students_count }}</td></tr>
        @empty
            <tr><td colspan="3">Aucune classe ne vous est affectée.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p><a class="btn primary" href="{{ route('enseignant.notes') }}">Saisir les notes</a> <a class="btn" href="{{ route('enseignant.emploi') }}">Mon emploi du temps</a> <a class="btn" href="{{ route('enseignant.cahier.index') }}">Cahier de textes</a></p>
</section>
@endsection
