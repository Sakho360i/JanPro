@extends('layouts.staff')
@use('App\Support\Fcfa')
@use('App\Enums\TuitionStatus')
@use('App\Enums\PaymentMethod')

@section('title', 'Scolarité et paiements · JàngPro')

@section('content')
<div class="top">
    <div>
        <div class="date">Mensualité de {{ $today->locale('fr')->isoFormat('MMMM YYYY') }}</div>
        <h1>Scolarité et paiements</h1>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.payments.export', array_filter(['statut' => $status?->value, 'q' => $search])) }}">Exporter (Excel)</a>
        <form method="POST" action="{{ route('admin.reminders.bulk') }}">
            @csrf
            <button class="btn primary" type="submit" @disabled($counts['retard'] === 0)>Relancer les {{ $counts['retard'] }} retards</button>
        </form>
    </div>
</div>

<nav class="tabs" aria-label="Filtrer par statut">
    <a href="{{ route('admin.payments.index', array_filter(['q' => $search])) }}" @class(['tab', 'on' => ! $status])>Toutes · {{ $counts['all'] }}</a>
    @foreach (TuitionStatus::cases() as $s)
        <a href="{{ route('admin.payments.index', array_filter(['statut' => $s->value, 'q' => $search])) }}"
           @class(['tab', 'tab-late' => $s === TuitionStatus::Retard, 'on' => $status === $s])>{{ $s->filterLabel() }} · {{ $counts[$s->value] }}</a>
    @endforeach
</nav>

<div class="grid-2">
    <section class="card flush">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="search" role="search">
            @if ($status) <input type="hidden" name="statut" value="{{ $status->value }}"> @endif
            <label for="q" class="sr-only">Rechercher</label>
            <input type="search" id="q" name="q" value="{{ $search }}" placeholder="Rechercher un élève, une classe, un numéro…">
        </form>
        @if ($rows->isEmpty())
            <p class="note pad">Aucun élève ne correspond.</p>
        @else
        <table>
            <thead>
                <tr><th>Élève</th><th>Classe</th><th class="num">Montant</th><th>Moyen</th><th>Date</th><th>Statut</th><th class="num"><span class="sr-only">Action</span></th></tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="strong"><a href="{{ route('students.show', $row['student']) }}">{{ $row['student']->full_name }}</a></td>
                    <td>{{ $row['student']->classroom_name }}</td>
                    <td class="num">{{ Fcfa::format($row['amount']) }}</td>
                    <td>{{ $row['method'] ?? '—' }}</td>
                    <td>{{ $row['date'] ?? '—' }}</td>
                    <td><span class="badge {{ $row['status']->badge() }}">{{ $row['status']->label() }}</span></td>
                    <td class="num nowrap">
                        @if ($row['status'] === TuitionStatus::Payee)
                            @if ($row['receipt'])
                                <a class="btn small ghost" href="{{ route('admin.receipts.show', $row['receipt']) }}">Reçu</a>
                            @endif
                        @else
                            <a class="btn small ghost" href="{{ route('admin.payments.index', array_filter(['statut' => $status?->value, 'q' => $search, 'page' => $students->currentPage() > 1 ? $students->currentPage() : null, 'eleve' => $row['student']->matricule])) }}#guichet">Encaisser</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
        @if ($students->hasPages())
            <div class="pager">
                <span class="note">{{ $students->firstItem() }}–{{ $students->lastItem() }} sur {{ $students->total() }}</span>
                <span>
                    @if (! $students->onFirstPage()) <a class="btn small ghost" href="{{ $students->previousPageUrl() }}">Précédent</a> @endif
                    @if ($students->hasMorePages()) <a class="btn small ghost" href="{{ $students->nextPageUrl() }}">Suivant</a> @endif
                </span>
            </div>
        @endif
    </section>

    <div class="stack">
        <section class="card" id="guichet">
            <h2>Encaisser au guichet</h2>
            <form method="POST" action="{{ route('admin.payments.store') }}">
                @csrf
                <label for="eleve">Élève</label>
                @php($defaultStudent = $selected ? $selected['student']->full_name.' — '.$selected['student']->classroom?->name.' ('.$selected['student']->matricule.')' : '')
                <input type="text" id="eleve" name="eleve" list="debiteurs" required autocomplete="off"
                       value="{{ old('eleve', $defaultStudent) }}" placeholder="Nom, classe ou matricule">
                <datalist id="debiteurs">
                    @foreach ($debtors as $d)
                        <option value="{{ $d->first_name }} {{ $d->last_name }} — {{ $d->classroom_name }} ({{ $d->matricule }})">Reste {{ Fcfa::format((int) $d->total_balance) }} FCFA</option>
                    @endforeach
                </datalist>
                @error('eleve') <div class="error">{{ $message }}</div> @enderror
                @if ($selected)
                    <p class="note tight">Reste à payer : <strong>{{ Fcfa::format($selected['outstanding']) }} FCFA</strong>, affecté aux mois les plus anciens d'abord.</p>
                @endif

                <label for="amount">Montant (FCFA)</label>
                <input type="number" id="amount" name="amount" min="1" step="1" required inputmode="numeric"
                       value="{{ old('amount', $selected['outstanding'] ?? '') }}">
                @error('amount') <div class="error">{{ $message }}</div> @enderror

                <fieldset class="segmented">
                    <legend>Moyen de paiement</legend>
                    @foreach (PaymentMethod::cases() as $i => $m)
                        @php($short = $m === PaymentMethod::OrangeMoney ? 'Orange M.' : $m->label())
                        <input type="radio" id="m-{{ $m->value }}" name="method" value="{{ $m->value }}" @checked(old('method', PaymentMethod::Especes->value) === $m->value)>
                        <label for="m-{{ $m->value }}">{{ $short }}</label>
                    @endforeach
                </fieldset>
                @error('method') <div class="error">{{ $message }}</div> @enderror

                <label for="reference">Référence de transaction <small>(Wave, Orange Money, facultatif)</small></label>
                <input type="text" id="reference" name="reference" maxlength="60" value="{{ old('reference') }}">

                <button class="btn primary block" type="submit">Enregistrer et envoyer le reçu</button>
            </form>
        </section>

        <section class="card">
            <h2>Relances automatiques</h2>
            <ol class="rules">
                @foreach ($rules as $rule)
                    <li>{{ $rule['label'] }}</li>
                @endforeach
            </ol>
            <p class="note tight">
                @if ($nextRun)
                    Prochain envoi : {{ $nextRun->locale('fr')->isoFormat('dddd D MMMM') }}, {{ $nextRun->format('G') }} h{{ $nextRun->format('i') !== '00' ? $nextRun->format('i') : '' }}
                @else
                    Aucun envoi prévu : toutes les mensualités sont réglées.
                @endif
            </p>
        </section>

        <section class="card">
            <h2>Derniers messages</h2>
            @forelse ($journal as $msg)
                <div class="journal">
                    <span class="badge">{{ $msg->channel->label() }}</span>
                    <span class="note">{{ $msg->created_at->format('d/m H:i') }} · {{ $msg->student?->full_name ?? $msg->recipient }}</span>
                    <div>{{ \Illuminate\Support\Str::limit($msg->body, 110) }}</div>
                </div>
            @empty
                <p class="note tight">Aucun message envoyé pour l'instant.</p>
            @endforelse
            <p class="note">Simulation : rien n'est réellement envoyé, chaque message est seulement journalisé.</p>
        </section>
    </div>
</div>

<p class="note">Données fictives de démonstration. Aucun paiement ni aucune relance réelle.</p>
@endsection
