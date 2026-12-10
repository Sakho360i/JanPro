@extends('layouts.mobile')
@use('App\Support\Fcfa')

@section('title', 'Accueil · JàngPro')

@section('content')
<h1>Bonjour, {{ auth()->user()->name }}</h1>
<p class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM')) }}</p>

@forelse ($children as $child)
    @php($current = $child->fees->first())
    @php($attendance = $child->attendanceRecords->first())
    <section class="card">
        <h2>{{ $child->first_name }} · {{ $child->classroom?->name }}</h2>

        @php($owed = $child->fees->sum(fn ($f) => $f->balance()))
        @php($daysLate = (int) $child->fees->max(fn ($f) => $f->daysLate($today)))
        @if ($current)
            <p class="note">Mensualité {{ $current->period }}
                @if ($current->isPaid()) <span class="badge paid">Payée</span>
                @else <span class="badge wait">À payer avant le {{ $current->due_on->format('d/m') }}</span>
                @endif
            </p>
        @endif
        @if ($owed > 0)
            <p class="note">Reste à payer
                @if ($daysLate > 0) <span class="badge late">Retard de {{ $daysLate }} jours</span> @endif
            </p>
            <div class="amount">{{ Fcfa::format($owed) }} FCFA</div>
            <p class="note">Paiement Wave ou Orange Money : bientôt disponible (aucun paiement réel dans ce prototype).</p>
        @endif

        @if ($attendance)
            <p>Appel du jour : <strong>{{ $attendance->status->label() }}</strong></p>
        @endif
    </section>
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
@endsection
