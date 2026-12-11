@extends('layouts.mobile')
@use('App\Support\Fcfa')
@use('App\Services\Canteen\CanteenInvoicer')

@section('title', 'Cantine · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Cantine</h1>

<section class="card">
    <h2>Menus de la semaine</h2>
    <ul class="week-menu">
        @foreach ($days as $d)
            @php($m = $menus->get($d->toDateString()))
            <li @class(['today' => $d->isSameDay($today)])>
                <span class="day">{{ ucfirst($d->locale('fr')->isoFormat('ddd D')) }}</span>
                <span>
                    @if ($m)
                        <strong>{{ $m->main }}</strong>
                        @if ($m->starter || $m->dessert)<br><small class="note">{{ collect([$m->starter, $m->dessert])->filter()->implode(' · ') }}</small>@endif
                        @if ($m->allergens)<br><span class="allergen">Contient : {{ $m->allergens }}</span>@endif
                    @else
                        <span class="note">Menu pas encore publié</span>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
</section>

@forelse ($children as $child)
    @php($sub = $child->canteenSubscriptions->first())
    @php($fee = $child->fees->first())
    <section class="card">
        <h2>{{ $child->first_name }} · {{ $child->classroom?->name }}</h2>
        @if ($sub && $sub->starts_on->gt($today))
            <p><span class="badge wait">Inscrit·e à partir du {{ $sub->starts_on->locale('fr')->isoFormat('D MMMM') }}</span></p>
        @elseif ($sub)
            <p><span class="badge paid">Inscrit·e à la cantine</span>
                @if ($sub->ends_on) <span class="badge late">jusqu'au {{ $sub->ends_on->locale('fr')->isoFormat('D MMMM') }}</span> @endif
            </p>
            <p class="note tight">Ce mois-ci : <strong>{{ $child->canteenMeals->count() }}</strong> repas pris sur {{ $serviceDaysSoFar }} jours de service.</p>
            @if ($child->canteenMeals->isNotEmpty())
                <p class="meal-days">
                    @foreach ($child->canteenMeals as $meal)<span class="chip-day" title="{{ $meal->date->locale('fr')->isoFormat('dddd D MMMM') }}">{{ $meal->date->format('d') }}</span>@endforeach
                </p>
            @endif
        @else
            <p class="note tight">{{ $child->first_name }} n'est pas inscrit·e à la cantine.</p>
        @endif

        @if ($fee)
            <p class="note tight">Forfait de {{ $today->locale('fr')->isoFormat('MMMM') }} : {{ Fcfa::format($fee->amount) }} FCFA
                @if ($fee->isPaid()) <span class="badge paid">Payé</span>
                @else <span class="badge wait">À payer avant le {{ $fee->due_on->format('d/m') }}</span> · <a href="{{ route('parent.accueil') }}">payer</a>
                @endif
            </p>
        @endif

        @if ($sub)
            <details>
                <summary>Allergies : {{ $sub->allergies ?: 'aucune signalée' }}</summary>
                <form method="POST" action="{{ route('parent.cantine.allergies', $child) }}">
                    @csrf
                    <label for="al-{{ $child->id }}">Allergies ou régime à signaler</label>
                    <input id="al-{{ $child->id }}" type="text" name="allergies" maxlength="255" value="{{ $sub->allergies }}" placeholder="ex. arachide, poisson">
                    <button class="btn block" type="submit">Envoyer à la cantine</button>
                </form>
            </details>
            @unless ($sub->ends_on)
                <details>
                    <summary>Arrêter la cantine</summary>
                    <form method="POST" action="{{ route('parent.cantine.stop', $child) }}">
                        @csrf
                        <p class="note tight">
                            @if ($sub->starts_on->gte($effective))
                                L'inscription sera annulée avant d'avoir commencé.
                            @else
                                Dernier jour de cantine : {{ $effective->copy()->subDay()->locale('fr')->isoFormat('dddd D MMMM') }}. Le forfait du mois en cours reste dû.
                            @endif
                        </p>
                        <button class="btn block" type="submit">Confirmer l'arrêt</button>
                    </form>
                </details>
            @endunless
        @else
            <form method="POST" action="{{ route('parent.cantine.subscribe', $child) }}">
                @csrf
                <label for="ns-{{ $child->id }}">Allergies ou régime à signaler (facultatif)</label>
                <input id="ns-{{ $child->id }}" type="text" name="allergies" maxlength="255" placeholder="ex. arachide">
                <button class="btn primary block" type="submit">Inscrire {{ $child->first_name }} à partir du {{ $effective->locale('fr')->isoFormat('D MMMM') }}</button>
                <p class="note tight">Forfait : {{ Fcfa::format(CanteenInvoicer::priceFor($child)) }} FCFA par mois, ajouté à vos paiements de scolarité.</p>
            </form>
        @endif
        @error('student') <p class="error">{{ $message }}</p> @enderror
    </section>
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
@error('allergies') <p class="error">{{ $message }}</p> @enderror
@endsection
