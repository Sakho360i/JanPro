@extends('layouts.staff')

@section('title', 'Élèves · JàngPro')

@section('content')
<div class="top">
    <div><h1>Élèves</h1><div class="date">{{ $students->total() }} élève(s) visibles</div></div>
    <form method="GET" action="{{ route('students.index') }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="Nom, prénom ou matricule" aria-label="Rechercher">
    </form>
</div>
<section class="card">
    <table>
        <thead><tr><th>Matricule</th><th>Élève</th><th>Classe</th></tr></thead>
        <tbody>
        @forelse ($students as $student)
            <tr>
                <td>{{ $student->matricule }}</td>
                <td class="strong"><a href="{{ route('students.show', $student) }}">{{ $student->last_name }} {{ $student->first_name }}</a></td>
                <td>{{ $student->classroom?->name }}</td>
            </tr>
        @empty
            <tr><td colspan="3">Aucun élève.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($students->hasPages())
        <p class="note">
            @if ($students->previousPageUrl()) <a href="{{ $students->previousPageUrl() }}">← Précédent</a> @endif
            Page {{ $students->currentPage() }} / {{ $students->lastPage() }}
            @if ($students->nextPageUrl()) <a href="{{ $students->nextPageUrl() }}">Suivant →</a> @endif
        </p>
    @endif
</section>
@endsection
