@extends('layouts.staff')

@section('title', 'Élèves inscrits à la cantine · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<div class="top">
    <div>
        <div class="date">Cantine</div>
        <h1>Élèves inscrits</h1>
    </div>
</div>
@include('admin.cantine._tabs')

<div class="grid-2">
    <section class="card flush">
        <form method="GET" action="{{ route('admin.cantine.inscrits') }}" class="search">
            <label for="q" class="sr-only">Rechercher un inscrit</label>
            <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Rechercher un inscrit (nom, prénom, matricule)">
        </form>
        <table>
            <thead><tr><th>Élève</th><th>Classe</th><th>Depuis</th><th>Allergies</th><th></th></tr></thead>
            <tbody>
            @forelse ($subs as $sub)
                <tr>
                    <td class="strong"><a href="{{ route('students.show', $sub->student) }}">{{ $sub->student->full_name }}</a></td>
                    <td>{{ $sub->student->classroom?->name }}</td>
                    <td class="nowrap">
                        @if ($sub->starts_on->gt($today))
                            <span class="badge wait">à partir du {{ $sub->starts_on->format('d/m') }}</span>
                        @else
                            {{ $sub->starts_on->format('d/m/Y') }}
                        @endif
                        @if ($sub->ends_on)
                            <br><span class="badge late">jusqu'au {{ $sub->ends_on->format('d/m') }}</span>
                        @endif
                    </td>
                    <td>
                        <details>
                            <summary>{{ $sub->allergies ?: 'Aucune' }}</summary>
                            <form method="POST" action="{{ route('admin.cantine.inscrits.allergies', $sub) }}" class="inline-form">
                                @csrf
                                <label for="al-{{ $sub->id }}" class="sr-only">Allergies</label>
                                <input id="al-{{ $sub->id }}" type="text" name="allergies" maxlength="255" value="{{ $sub->allergies }}">
                                <button class="btn small" type="submit">Enregistrer</button>
                            </form>
                        </details>
                    </td>
                    <td>
                        @unless ($sub->ends_on)
                            <details>
                                <summary>Arrêter</summary>
                                <form method="POST" action="{{ route('admin.cantine.inscrits.stop', $sub) }}" class="inline-form">
                                    @csrf
                                    <label for="ld-{{ $sub->id }}">Dernier jour</label>
                                    <input id="ld-{{ $sub->id }}" type="date" name="last_day" value="{{ $monthEnd->toDateString() }}" min="{{ $today->copy()->startOfMonth()->toDateString() }}" required>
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
        <form method="GET" action="{{ route('admin.cantine.inscrits') }}">
            <label for="eleve">Nom, prénom ou matricule</label>
            <input id="eleve" type="search" name="eleve" value="{{ request('eleve') }}" required>
            <button class="btn block" type="submit">Chercher</button>
        </form>
        @error('student') <p class="error">{{ $message }}</p> @enderror
        @error('starts_on') <p class="error">{{ $message }}</p> @enderror
        @if (request()->filled('eleve'))
            @forelse ($candidates as $c)
                <form method="POST" action="{{ route('admin.cantine.inscrits.store') }}" class="candidate">
                    @csrf
                    <input type="hidden" name="student_id" value="{{ $c->id }}">
                    <p class="strong">{{ $c->full_name }} <span class="note">{{ $c->classroom?->name }} · {{ $c->matricule }}</span></p>
                    <label for="st-{{ $c->id }}">Début</label>
                    <input id="st-{{ $c->id }}" type="date" name="starts_on" value="{{ $today->toDateString() }}" min="{{ $today->copy()->startOfMonth()->toDateString() }}" required>
                    <label for="ca-{{ $c->id }}">Allergies (facultatif)</label>
                    <input id="ca-{{ $c->id }}" type="text" name="allergies" maxlength="255" placeholder="ex. arachide">
                    <button class="btn primary block" type="submit">Inscrire {{ $c->first_name }}</button>
                </form>
            @empty
                <p class="note">Aucun élève non inscrit ne correspond.</p>
            @endforelse
        @endif
        <p class="note">Si la cantine commence dans le mois en cours, le forfait du mois est facturé tout de suite (montant complet).</p>
    </section>
</div>
@endsection
