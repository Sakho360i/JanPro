@extends('layouts.appel')

@section('title', 'Faire l\'appel · JàngPro')

@section('content')
<header class="roll-head">
    <div class="roll-top">
        <a class="roll-back" href="{{ route('enseignant.accueil') }}" aria-label="Retour à mes classes">‹</a>
        <span class="net" data-net>En ligne</span>
    </div>
    <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMM')) }}</div>
    <h1>Faire l'appel</h1>
</header>

<ul class="roll-classes">
@forelse ($classrooms as $c)
    @php($s = $sessions->get($c->id))
    <li>
        <a href="{{ route('enseignant.appel.show', $c) }}" class="roll-class">
            <span><strong>{{ $c->name }}</strong><small>{{ $c->students_count }} élèves</small></span>
            @if ($s)
                <span class="badge paid">Fait à {{ $s->taken_at->format('G \h i') }} · {{ $s->absent_count }} abs., {{ $s->late_count }} ret.</span>
            @else
                <span class="badge wait">À faire</span>
            @endif
        </a>
    </li>
@empty
    <li class="note">Aucune classe ne vous est affectée.</li>
@endforelse
</ul>
<p class="note">L'appel fonctionne sans réseau : il est gardé sur le téléphone et envoyé automatiquement dès que la connexion revient.</p>
@endsection
