@extends('layouts.mobile')

@section('title', 'Emploi du temps · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Emploi du temps</h1>

@forelse ($children as $item)
    @php($child = $item['child'])
    <section class="card">
        <h2>{{ $child->first_name }} · {{ $child->classroom?->name ?? 'sans classe' }}</h2>
        @if (! $item['grid'] || $child->classroom->timetableSlots->isEmpty())
            <p class="note">L'emploi du temps de cette classe n'est pas encore publié.</p>
        @else
            @include('emplois._days', ['grid' => $item['grid'], 'mode' => 'classe', 'todayDay' => $todayDay])
        @endif
    </section>
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
<p class="note">Semaine type. En cas de changement ponctuel (absence d'un professeur, sortie), l'école vous prévient par message.</p>
@endsection
