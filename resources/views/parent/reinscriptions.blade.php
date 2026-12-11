@extends('layouts.mobile')

@section('title', 'Réinscriptions · JàngPro')

@section('content')
<h1>Réinscriptions</h1>
@if (! $next)
    <p class="card">Les réinscriptions pour l'année prochaine ne sont pas encore ouvertes.</p>
@else
    <p class="date">Année {{ $next->label }}</p>
    @forelse ($children as $row)
        @php($child = $row['student'])
        <section class="card">
            <h2>{{ $child->first_name }} · {{ $child->classroom?->name ?? 'sans classe' }}</h2>
            @if ($row['application'])
                <p>Demande pour la {{ $row['application']->desired_level }} :
                    <span class="badge {{ $row['application']->status->badge() }}">{{ $row['application']->status->label() }}</span></p>
                @if ($row['application']->classroom && $row['application']->status === \App\Enums\EnrolmentStatus::Validee)
                    <p class="note">Classe à la rentrée : {{ $row['application']->classroom->name }}</p>
                @endif
            @elseif ($row['level'])
                <form method="POST" action="{{ route('parent.reinscriptions.store', $child) }}">
                    @csrf
                    <button class="btn primary block" type="submit">Réinscrire {{ $child->first_name }} en {{ $row['level'] }}</button>
                </form>
                <p class="note">Le secrétariat confirme la classe et vous envoie le montant des frais par SMS.</p>
            @else
                <p class="note">Contactez le secrétariat pour la suite de la scolarité de {{ $child->first_name }}.</p>
            @endif
        </section>
    @empty
        <p>Aucun enfant n'est rattaché à ce compte.</p>
    @endforelse
@endif
<p><a class="btn block" href="{{ route('parent.accueil') }}">Retour à l'accueil</a></p>
@endsection
