@extends('layouts.appel')
@use('App\Enums\TripPeriod')

@section('title', 'Bus · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<header class="roll-head">
    <div class="roll-top">
        @if (auth()->user()->isStaff())
            <a class="roll-back" href="{{ route('admin.transport.index') }}" aria-label="Retour au transport">‹</a>
        @else
            <span class="bus-logo" aria-hidden="true"><x-icon name="bus" size="22"/></span>
        @endif
        <span class="net" data-net>En ligne</span>
    </div>
    <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMM')) }}</div>
    <h1>Pointage dans le bus</h1>
</header>

@unless ($isSchoolDay)
    <p class="note">Pas de ramassage aujourd'hui.</p>
@endunless

@forelse ($lines as $line)
    @php($lineTrips = ($trips->get($line->id) ?? collect())->keyBy(fn ($t) => $t->period->value))
    <section class="card bus-line">
        <h2>{{ $line->name }}</h2>
        <p class="note tight">{{ $line->vehicle?->name }} {{ $line->vehicle ? '· '.$line->vehicle->plate : '' }}{{ $line->driver ? ' · chauffeur '.$line->driver->name : '' }}</p>
        <ul class="roll-classes">
            @foreach (TripPeriod::cases() as $p)
                @php($t = $lineTrips->get($p->value))
                <li>
                    <a href="{{ route('transport.trajet', [$line, $p]) }}" @class(['roll-class', 'now' => $p === $current])>
                        <span><strong>{{ $p->longLabel() }}</strong><small>{{ $p === $current ? 'Trajet en cours' : '' }}</small></span>
                        @if ($t?->isRecorded())
                            <span class="badge paid">Fait à {{ $t->recorded_at->format('G \h i') }} · {{ $t->boarded_count }} monté(s), {{ $t->absent_count }} abs.</span>
                        @else
                            <span class="badge wait">À faire</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@empty
    <p class="note">Aucune ligne de bus ne vous est affectée. Contactez le secrétariat.</p>
@endforelse

<p class="note">Le pointage fonctionne sans réseau : il est gardé sur le téléphone et envoyé automatiquement dès que la connexion revient.</p>
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="btn block">Se déconnecter</button>
</form>
@endsection
