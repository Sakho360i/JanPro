@extends('layouts.mobile')
@use('App\Support\Fcfa')

@section('title', 'Paiement · JàngPro')

@section('content')
<section @class(['card', 'checkout', $intent->method->value])>
    <p class="note">Simulation de {{ $intent->method->label() }} : aucun argent n'est débité.</p>
    <h1>{{ $intent->method->label() }}</h1>
    <p>Payer la scolarité de <strong>{{ $intent->student->first_name }}</strong> ({{ $intent->student->classroom?->name }})
        à {{ config('jangpro.school.name') }}.</p>
    <div class="amount">{{ Fcfa::format($intent->amount) }} FCFA</div>

    @if ($intent->isPending())
        <form method="POST" action="{{ route('parent.payments.confirm', $intent) }}">
            @csrf
            <button class="btn primary block" type="submit">Confirmer le paiement</button>
        </form>
        <form method="POST" action="{{ route('parent.payments.cancel', $intent) }}">
            @csrf
            <button class="btn block" type="submit">Annuler</button>
        </form>
    @else
        <p>Ce paiement est terminé.</p>
        <a class="btn" href="{{ route('parent.accueil') }}">Retour à l'accueil</a>
    @endif
</section>
@endsection
