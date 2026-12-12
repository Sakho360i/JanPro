@extends('layouts.appel')
@use('App\Enums\BoardingStatus')
@use('App\Models\TransportStop')

@section('title', $line->name.' · '.$period->label().' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
@php($counts = ['monte' => 0, 'absent' => 0])
@php($toNotify = 0)
@foreach ($riders as $r)
    @php($st = $boardings->get($r->id)?->status ?? BoardingStatus::Monte)
    @php($counts[$st->value]++)
    @php($toNotify += ($st === BoardingStatus::Absent && ! $boardings->get($r->id)?->parent_notified_at) ? 1 : 0)
@endforeach
<header class="roll-head">
    <div class="roll-top">
        <a class="roll-back" href="{{ route('transport.accueil') }}" aria-label="Retour aux lignes">‹</a>
        <span class="net" data-net>En ligne</span>
    </div>
    <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMM')) }} · <span data-clock>{{ now()->format('G \h i') }}</span></div>
    <h1>{{ $line->name }} · {{ mb_strtolower($period->label()) }}</h1>
</header>

<nav class="tabs bus-tabs" aria-label="Trajet">
    <span class="tab on">{{ $period->longLabel() }}</span>
    <a class="tab roll-class" href="{{ route('transport.trajet', [$line, $otherPeriod]) }}">{{ $otherPeriod->longLabel() }} ›</a>
</nav>

<div class="roll-kpis bus-kpis" aria-live="polite">
    <div class="k present"><strong data-count="monte">{{ $counts['monte'] }}</strong>Montés</div>
    <div class="k absent"><strong data-count="absent">{{ $counts['absent'] }}</strong>Absents</div>
    <div class="k seats"><strong>{{ $riders->count() }}</strong>sur {{ $line->capacity() ?: '—' }} places</div>
</div>

@if ($trip?->isRecorded())
    <p class="note tight">Pointage déjà envoyé à {{ $trip->recorded_at->format('G \h i') }}. Vous pouvez le corriger : seuls les nouveaux absents seront signalés aux parents.</p>
@endif
<p class="note tight">Tous les élèves sont « montés » au départ. Touchez un élève absent à l'arrêt pour le marquer absent.</p>

<form method="POST" action="{{ route('transport.trajet.store', [$line, $period]) }}" class="roll-form" data-offline-queue data-roll
      data-order="monte,absent" data-noun="pointage"
      data-classroom="bus{{ $line->id }}-{{ $period->value }}" data-classroom-name="{{ $line->name }} ({{ mb_strtolower($period->label()) }})" data-date="{{ $today->toDateString() }}">
    @csrf
    <input type="hidden" name="date" value="{{ $today->toDateString() }}">
    <ul class="roll">
    @php($lastStop = null)
    @forelse ($riders as $r)
        @if ($r->stop_id !== $lastStop)
            <li class="bus-stop"><strong>{{ $r->stop_name }}</strong><span>{{ TransportStop::hm($r->stop_time) }}</span></li>
            @php($lastStop = $r->stop_id)
        @endif
        @php($status = $boardings->get($r->id)?->status ?? BoardingStatus::Monte)
        <li class="roll-row s-{{ $status->value }}" data-student="{{ $r->id }}" @if ($boardings->get($r->id)?->parent_notified_at) data-notified="1" @endif>
            <label for="st-{{ $r->id }}" class="roll-name">{{ $r->first_name }} {{ $r->last_name }}</label>
            <select id="st-{{ $r->id }}" name="statuses[{{ $r->id }}]" class="roll-select">
                @foreach (BoardingStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected($case === $status)>{{ $case->labelFor($r->gender) }}</option>
                @endforeach
            </select>
            <button type="button" class="roll-pill" hidden>{{ $status->labelFor($r->gender) }}</button>
        </li>
    @empty
        <li class="note">Aucun élève inscrit sur ce trajet.</li>
    @endforelse
    </ul>
    @if ($riders->isNotEmpty())
        <div class="roll-footer">
            <button type="submit" class="btn primary block" data-submit>
                Valider · prévenir <span data-notify>{{ $toNotify }}</span> parent<span data-notify-plural>{{ $toNotify > 1 ? 's' : '' }}</span>
            </button>
        </div>
    @endif
</form>

<section class="card bus-delay">
    <h2>Bus en retard ?</h2>
    @if ($trip?->delay_notified_at)
        <p class="note tight">Retard de {{ $trip->delay_minutes }} min signalé à {{ $trip->delay_notified_at->format('G \h i') }}.</p>
    @endif
    <form method="POST" action="{{ route('transport.trajet.retard', [$line, $period]) }}">
        @csrf
        <label for="minutes">Retard estimé</label>
        <select id="minutes" name="minutes">
            @foreach ([10, 15, 20, 30, 45, 60] as $m)
                <option value="{{ $m }}">{{ $m }} minutes</option>
            @endforeach
        </select>
        <button class="btn block" type="submit">Prévenir les familles par SMS</button>
        @error('minutes') <p class="error">{{ $message }}</p> @enderror
        <p class="note tight">Un SMS par famille de ce trajet. Nécessite le réseau.</p>
    </form>
</section>
@endsection
