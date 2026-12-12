@extends('layouts.mobile')
@use('App\Enums\BoardingStatus')
@use('App\Enums\TransportDirection')
@use('App\Enums\TripPeriod')
@use('App\Models\TransportStop')
@use('App\Services\Transport\TransportInvoicer')
@use('App\Support\Fcfa')

@section('title', 'Transport scolaire · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Transport scolaire</h1>

@forelse ($children as $child)
    @php($sub = $child->transportSubscriptions->first())
    @php($fee = $child->fees->first())
    <section class="card">
        <h2>{{ $child->first_name }} · {{ $child->classroom?->name }}</h2>
        @if ($sub)
            @php($stop = $sub->stop)
            @php($line = $stop->line)
            @if ($sub->starts_on->gt($today))
                <p><span class="badge wait">Inscrit·e à partir du {{ $sub->starts_on->locale('fr')->isoFormat('D MMMM') }}</span></p>
            @elseif ($sub->ends_on)
                <p><span class="badge late">Transport jusqu'au {{ $sub->ends_on->locale('fr')->isoFormat('D MMMM') }}</span></p>
            @endif

            @foreach ($delays->get($line->id) ?? [] as $d)
                <p class="bus-alert" role="status">Bus {{ $d->period === TripPeriod::Matin ? 'du matin' : 'du soir' }} en retard d'environ {{ $d->delay_minutes }} min (signalé à {{ $d->delay_notified_at->format('G \h i') }}).</p>
            @endforeach

            <div class="bus-card">
                <p class="kicker">{{ $line->name }} · {{ $sub->direction->label() }}</p>
                <p class="stop-name">Arrêt {{ $stop->name }}</p>
                @if ($stop->landmark) <p class="note tight">{{ $stop->landmark }}</p> @endif
                <div class="times">
                    @if ($sub->direction->covers(TripPeriod::Matin))<span><small>Passage le matin</small><strong>{{ TransportStop::hm($stop->morning_time) }}</strong></span>@endif
                    @if ($sub->direction->covers(TripPeriod::Soir))<span><small>Dépôt le soir</small><strong>{{ TransportStop::hm($stop->evening_time) }}</strong></span>@endif
                </div>
                <p class="note tight">{{ $line->vehicle?->name }}{{ $line->vehicle ? ' · '.$line->vehicle->plate : '' }}{{ $line->driver ? ' · chauffeur '.$line->driver->name : '' }}</p>
            </div>

            @if ($sub->starts_on->lte($today))
                @php($todayBoardings = $child->transportBoardings->filter(fn ($b) => $b->trip->date->isSameDay($today))->keyBy(fn ($b) => $b->trip->period->value))
                <h3 class="tight">Aujourd'hui</h3>
                @if (! $isSchoolDay)
                    <p class="note tight">Pas de ramassage aujourd'hui.</p>
                @else
                    <ul class="bus-today">
                        @foreach (TripPeriod::cases() as $p)
                            @continue(! $sub->direction->covers($p))
                            @php($b = $todayBoardings->get($p->value))
                            <li>
                                <span>{{ $p->longLabel() }}</span>
                                @if (! $b)
                                    <span class="badge">pas encore pointé</span>
                                @elseif ($b->status === BoardingStatus::Monte)
                                    <span class="badge paid">{{ $b->status->labelFor($child->gender) }} à {{ $b->trip->recorded_at->format('G \h i') }}</span>
                                @else
                                    <span class="badge late">{{ $b->status->labelFor($child->gender) }} au bus</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @php($monthAbsences = $child->transportBoardings->where('status', BoardingStatus::Absent)->sortBy(fn ($b) => $b->trip->date))
                <p class="note tight">Ce mois-ci : <strong>{{ $child->transportBoardings->where('status', BoardingStatus::Monte)->count() }}</strong> trajet(s) pris sur {{ $schoolDaysSoFar }} jour(s) de ramassage{{ $monthAbsences->isNotEmpty() ? ', '.$monthAbsences->count().' absence(s) au bus' : '' }}.</p>
                @if ($monthAbsences->isNotEmpty())
                    <p class="meal-days">
                        @foreach ($monthAbsences as $b)<span class="chip-day absent" title="Absent·e au bus le {{ $b->trip->date->locale('fr')->isoFormat('dddd D MMMM') }} ({{ mb_strtolower($b->trip->period->label()) }})">{{ $b->trip->date->format('d') }} {{ $b->trip->period === TripPeriod::Matin ? 'mat.' : 'soir' }}</span>@endforeach
                    </p>
                @endif
            @endif

            @if ($fee)
                <p class="note tight">Forfait de {{ $today->locale('fr')->isoFormat('MMMM') }} : {{ Fcfa::format($fee->amount) }} FCFA
                    @if ($fee->isPaid()) <span class="badge paid">Payé</span>
                    @else <span class="badge wait">À payer avant le {{ $fee->due_on->format('d/m') }}</span> · <a href="{{ route('parent.accueil') }}">payer</a>
                    @endif
                </p>
            @endif

            @unless ($sub->ends_on)
                <details>
                    <summary>Arrêter le transport</summary>
                    <form method="POST" action="{{ route('parent.transport.stop', $child) }}">
                        @csrf
                        <p class="note tight">
                            @if ($sub->starts_on->gte($effective))
                                L'inscription sera annulée avant d'avoir commencé.
                            @else
                                Dernier jour de transport : {{ $effective->copy()->subDay()->locale('fr')->isoFormat('dddd D MMMM') }}. Le forfait du mois en cours reste dû.
                            @endif
                        </p>
                        <button class="btn block" type="submit">Confirmer l'arrêt</button>
                    </form>
                </details>
            @endunless
        @else
            <p class="note tight">{{ $child->first_name }} n'est pas inscrit·e au transport scolaire.</p>
            @if ($lines->isNotEmpty())
                <details>
                    <summary>Inscrire {{ $child->first_name }} au bus</summary>
                    <form method="POST" action="{{ route('parent.transport.subscribe', $child) }}">
                        @csrf
                        @include('transport._stop-select', ['id' => 'stop-'.$child->id])
                        <label for="dir-{{ $child->id }}">Trajets</label>
                        <select id="dir-{{ $child->id }}" name="direction">
                            @foreach (TransportDirection::cases() as $d)<option value="{{ $d->value }}">{{ $d->label() }}</option>@endforeach
                        </select>
                        <button class="btn primary block" type="submit">Inscrire à partir du {{ $effective->locale('fr')->isoFormat('D MMMM') }}</button>
                        <p class="note tight">Aller seul ou retour seul : {{ config('transport.one_way_percent') }} % du forfait. Le forfait est ajouté à vos paiements de scolarité.</p>
                    </form>
                </details>
            @endif
        @endif
        @error('student') <p class="error">{{ $message }}</p> @enderror
        @error('stop') <p class="error">{{ $message }}</p> @enderror
    </section>
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
<p class="note">Si votre enfant n'est pas monté dans le bus, vous recevez un SMS. En cas de retard du bus, l'accompagnateur prévient toutes les familles de la ligne.</p>
@endsection
