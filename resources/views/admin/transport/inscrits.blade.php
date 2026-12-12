@extends('layouts.staff')
@use('App\Enums\TransportDirection')
@use('App\Models\TransportStop')
@use('App\Services\Transport\TransportInvoicer')
@use('App\Support\Fcfa')

@section('title', 'Élèves inscrits au transport · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<div class="top">
    <div>
        <div class="date">Transport scolaire</div>
        <h1>Élèves inscrits</h1>
    </div>
</div>
@include('admin.transport._tabs')

<div class="grid-2">
    <section class="card flush">
        <form method="GET" action="{{ route('admin.transport.inscrits') }}" class="search bus-search">
            <label for="q" class="sr-only">Rechercher un inscrit</label>
            <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Rechercher un inscrit (nom, prénom, matricule)">
            <label for="fl" class="sr-only">Ligne</label>
            <select id="fl" name="ligne">
                <option value="">Toutes les lignes</option>
                @foreach ($allLines as $l)<option value="{{ $l->id }}" @selected((int) request('ligne') === $l->id)>{{ $l->name }}</option>@endforeach
            </select>
            <button class="btn small" type="submit">Filtrer</button>
        </form>
        <table>
            <thead><tr><th>Élève</th><th>Ligne · arrêt</th><th>Trajets</th><th>Depuis</th><th></th></tr></thead>
            <tbody>
            @forelse ($subs as $sub)
                <tr>
                    <td class="strong"><a href="{{ route('students.show', $sub->student) }}">{{ $sub->student->full_name }}</a><br><small class="note">{{ $sub->student->classroom?->name }}</small></td>
                    <td>{{ $sub->stop->line->name }}<br><small class="note">{{ $sub->stop->name }} · {{ TransportStop::hm($sub->stop->morning_time) }}</small></td>
                    <td>{{ $sub->direction === TransportDirection::AllerRetour ? 'Aller-retour' : $sub->direction->label() }}<br><small class="note">{{ Fcfa::format(TransportInvoicer::priceFor($sub)) }} FCFA/mois</small></td>
                    <td class="nowrap">
                        @if ($sub->starts_on->gt($today))
                            <span class="badge wait">à partir du {{ $sub->starts_on->format('d/m') }}</span>
                        @else
                            {{ $sub->starts_on->format('d/m/Y') }}
                        @endif
                        @if ($sub->ends_on)<br><span class="badge late">jusqu'au {{ $sub->ends_on->format('d/m') }}</span>@endif
                    </td>
                    <td>
                        @unless ($sub->ends_on)
                            <details>
                                <summary>Arrêter</summary>
                                <form method="POST" action="{{ route('admin.transport.inscrits.stop', $sub) }}" class="inline-form">
                                    @csrf
                                    <label for="ld-{{ $sub->id }}">Dernier jour</label>
                                    <input id="ld-{{ $sub->id }}" type="date" name="last_day" value="{{ $today->copy()->endOfMonth()->toDateString() }}" min="{{ $today->copy()->startOfMonth()->toDateString() }}" required>
                                    <button class="btn small ghost" type="submit">Confirmer l'arrêt</button>
                                </form>
                            </details>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Aucun élève inscrit{{ request('q') ? ' pour cette recherche' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($subs->hasPages())
            <div class="pager">
                <span class="note">{{ $subs->firstItem() }}–{{ $subs->lastItem() }} sur {{ $subs->total() }}</span>
                <span class="actions">
                    @if ($subs->previousPageUrl()) <a class="btn small ghost" href="{{ $subs->previousPageUrl() }}">Précédents</a> @endif
                    @if ($subs->nextPageUrl()) <a class="btn small ghost" href="{{ $subs->nextPageUrl() }}">Suivants</a> @endif
                </span>
            </div>
        @else
            <p class="note pad">{{ $subs->total() }} inscription(s) en cours ou à venir.</p>
        @endif
    </section>

    <section class="card">
        <div class="card-head"><h2>Inscrire un élève</h2></div>
        <form method="GET" action="{{ route('admin.transport.inscrits') }}">
            <label for="eleve">Nom, prénom ou matricule</label>
            <input id="eleve" type="search" name="eleve" value="{{ request('eleve') }}" required>
            <button class="btn block" type="submit">Chercher</button>
        </form>
        @foreach (['student', 'stop', 'starts_on', 'transport_stop_id'] as $f) @error($f) <p class="error">{{ $message }}</p> @enderror @endforeach
        @if (request()->filled('eleve'))
            @forelse ($candidates as $c)
                <form method="POST" action="{{ route('admin.transport.inscrits.store') }}" class="candidate">
                    @csrf
                    <input type="hidden" name="student_id" value="{{ $c->id }}">
                    <p class="strong">{{ $c->full_name }} <span class="note">{{ $c->classroom?->name }} · {{ $c->matricule }}</span></p>
                    @include('transport._stop-select', ['id' => 'stop-'.$c->id])
                    <label for="dir-{{ $c->id }}">Trajets</label>
                    <select id="dir-{{ $c->id }}" name="direction">
                        @foreach (TransportDirection::cases() as $d)<option value="{{ $d->value }}">{{ $d->label() }}</option>@endforeach
                    </select>
                    <label for="st-{{ $c->id }}">Début</label>
                    <input id="st-{{ $c->id }}" type="date" name="starts_on" value="{{ $today->toDateString() }}" min="{{ $today->copy()->startOfMonth()->toDateString() }}" required>
                    <button class="btn primary block" type="submit">Inscrire {{ $c->first_name }}</button>
                </form>
            @empty
                <p class="note">Aucun élève non inscrit ne correspond.</p>
            @endforelse
        @endif
        <p class="note">Le nombre d'inscrits d'une ligne ne peut pas dépasser les places de son véhicule. Si le transport commence dans le mois en cours, le forfait du mois est facturé tout de suite (montant complet).</p>
    </section>
</div>
@endsection
