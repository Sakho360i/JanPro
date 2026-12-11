@extends('layouts.appel')
@use('App\Enums\AttendanceStatus')

@section('title', 'Appel · '.$classroom->name.' · JàngPro')

@section('content')
@php($counts = ['present' => 0, 'absent' => 0, 'retard' => 0])
@php($toNotify = 0)
@foreach ($students as $st)
    @php($st_status = $statuses[$st->id] ?? AttendanceStatus::Present)
    @php($counts[$st_status->value]++)
    @php($toNotify += ($st_status->needsNotice() && ! $notified->has($st->id)) ? 1 : 0)
@endforeach
<header class="roll-head">
    <div class="roll-top">
        <a class="roll-back" href="{{ route('enseignant.appel.index') }}" aria-label="Retour à la liste des classes">‹</a>
        <span class="net" data-net>En ligne</span>
    </div>
    <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMM')) }} · <span data-clock>{{ now()->format('G \h i') }}</span></div>
    <h1>Appel · {{ $classroom->name }}</h1>
</header>

<div class="roll-kpis" aria-live="polite">
    <div class="k present"><strong data-count="present">{{ $counts['present'] }}</strong>Présents</div>
    <div class="k absent"><strong data-count="absent">{{ $counts['absent'] }}</strong>Absents</div>
    <div class="k retard"><strong data-count="retard">{{ $counts['retard'] }}</strong>Retard</div>
</div>

@if ($session)
    <p class="note tight">Appel déjà envoyé à {{ $session->taken_at->format('G \h i') }}. Vous pouvez le corriger : seuls les nouveaux absents ou retards seront signalés aux parents.</p>
@endif
<p class="note tight">Touchez un élève pour changer son statut.</p>

<form method="POST" action="{{ route('enseignant.appel.store', $classroom) }}" class="roll-form" data-offline-queue data-roll
      data-classroom="{{ $classroom->id }}" data-classroom-name="{{ $classroom->name }}" data-date="{{ $today->toDateString() }}">
    @csrf
    <input type="hidden" name="date" value="{{ $today->toDateString() }}">
    <ul class="roll">
    @forelse ($students as $st)
        @php($status = $statuses[$st->id] ?? AttendanceStatus::Present)
        <li class="roll-row s-{{ $status->value }}" data-student="{{ $st->id }}" @if ($notified->has($st->id)) data-notified="1" @endif>
            <label for="st-{{ $st->id }}" class="roll-name">{{ $st->first_name }} {{ $st->last_name }}</label>
            <select id="st-{{ $st->id }}" name="statuses[{{ $st->id }}]" class="roll-select">
                @foreach (AttendanceStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected($case === $status)>{{ $case->labelFor($st->gender) }}</option>
                @endforeach
            </select>
            <button type="button" class="roll-pill" hidden>{{ $status->labelFor($st->gender) }}</button>
        </li>
    @empty
        <li class="note">Aucun élève dans cette classe.</li>
    @endforelse
    </ul>
    @if ($students->isNotEmpty())
        <div class="roll-footer">
            <button type="submit" class="btn primary block" data-submit>
                Valider l'appel · prévenir <span data-notify>{{ $toNotify }}</span> parent<span data-notify-plural>{{ $toNotify > 1 ? 's' : '' }}</span>
            </button>
        </div>
    @endif
</form>
@endsection
