@extends('layouts.mobile')
@use('App\Support\Fcfa')

@section('title', 'Accueil · JàngPro')

@section('content')
<h1>Bonjour, {{ auth()->user()->name }}</h1>
<p class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM')) }}</p>

@forelse ($children as $child)
    @php($current = $child->fees->first(fn ($f) => $f->isTuition()))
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
            <form method="POST" action="{{ route('parent.payments.store') }}" class="pay">
                @csrf
                <input type="hidden" name="student" value="{{ $child->id }}">
                <button class="btn wave" type="submit" name="method" value="wave">Payer avec Wave</button>
                <button class="btn om" type="submit" name="method" value="orange_money">Payer avec Orange Money</button>
            </form>
            <p class="note">Paiement simulé : aucun argent n'est débité dans ce prototype.</p>
        @endif

        @if ($child->receipts->isNotEmpty())
            <p class="note">Derniers reçus :
                @foreach ($child->receipts as $receipt)
                    <a href="{{ route('parent.receipts.show', $receipt) }}">{{ $receipt->number }}</a> ({{ Fcfa::format($receipt->amount) }} FCFA){{ $loop->last ? '' : ',' }}
                @endforeach
            </p>
        @endif

        @if ($attendance)
            <p>Appel du jour : <strong>{{ $attendance->status->labelFor($child->gender) }}</strong>
                @if ($attendance->status->needsNotice())
                    · <a href="{{ route('parent.absences.index') }}">{{ $attendance->justification ? $attendance->justification->status->label() : 'Justifier' }}</a>
                @endif
            </p>
        @endif
    </section>
    @include('parent.partials.notes', ['child' => $child])
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
@if ($children->isNotEmpty())
    <p><a class="btn block" href="{{ route('parent.devoirs') }}" data-offline>Devoirs et cahier de textes</a></p>
    <p><a class="btn block" href="{{ route('parent.absences.index') }}" data-offline>Absences et retards</a></p>
    <p><a class="btn block" href="{{ route('messages.index') }}" data-offline>Messages et annonces de l'école</a></p>
    <p><a class="btn block" href="{{ route('parent.reinscriptions.index') }}">Réinscriptions</a></p>
    <p><a class="btn block" href="{{ route('parent.cantine.index') }}" data-offline>Cantine et menus</a></p>
    <p><a class="btn block" href="{{ route('parent.transport.index') }}" data-offline>Transport scolaire</a></p>
    <p><a class="btn block" href="{{ route('parent.emploi') }}" data-offline>Emploi du temps</a></p>
@endif
@endsection
