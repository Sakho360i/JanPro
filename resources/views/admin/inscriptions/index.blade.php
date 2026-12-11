@extends('layouts.staff')
@use('App\Enums\EnrolmentStatus')

@section('title', 'Inscriptions · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
<div class="top">
    <div>
        <div class="date">Inscriptions et réinscriptions</div>
        <h1>Dossiers d'inscription</h1>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.reinscriptions.index') }}">Réinscriptions</a>
        <a class="btn" href="{{ route('admin.registration-fees.edit') }}">Frais d'inscription</a>
        <a class="btn" href="{{ route('inscription.create') }}" target="_blank" rel="noopener">Formulaire public</a>
        <a class="btn primary" href="{{ route('admin.inscriptions.create') }}">+ Nouvelle inscription</a>
    </div>
</div>

<nav class="tabs" aria-label="Filtrer par statut">
    @foreach (EnrolmentStatus::cases() as $s)
        <a href="{{ route('admin.inscriptions.index', array_filter(['statut' => $s->value, 'q' => $search])) }}"
           @class(['tab', 'on' => $status === $s])>{{ $s->filterLabel() }} · {{ $counts[$s->value] ?? 0 }}</a>
    @endforeach
    <a href="{{ route('admin.inscriptions.index', array_filter(['statut' => '', 'q' => $search], fn ($v) => $v !== null)) }}" @class(['tab', 'on' => ! $status])>Tous · {{ $counts->sum() }}</a>
</nav>

<section class="card flush">
    <form class="search" method="GET" action="{{ route('admin.inscriptions.index') }}">
        <input type="hidden" name="statut" value="{{ $status?->value }}">
        <label for="q" class="sr-only">Rechercher</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Nom, téléphone ou n° de dossier">
    </form>
    @if ($applications->isEmpty())
        <p class="pad note">Aucun dossier.</p>
    @else
    <table>
        <thead>
            <tr><th>Dossier</th><th>Élève</th><th>Demande</th><th>Tuteur</th><th>Reçu le</th><th class="num">Pièces</th><th>Statut</th></tr>
        </thead>
        <tbody>
        @foreach ($applications as $a)
            <tr>
                <td><a href="{{ route('admin.inscriptions.show', $a) }}">{{ $a->reference }}</a></td>
                <td class="strong">{{ $a->full_name }}</td>
                <td>{{ $a->type->label() }} · {{ $a->desired_level }} · {{ $a->schoolYear->label }}</td>
                <td>{{ $a->guardian_name }}<br><span class="note">{{ $a->guardian_phone }}</span></td>
                <td class="nowrap">{{ $a->created_at->format('d/m/Y') }}<br><span class="note">{{ $a->source->label() }}</span></td>
                <td class="num">{{ $a->documents_count }}</td>
                <td><span class="badge {{ $a->status->badge() }}">{{ $a->status->label() }}</span>
                    @if ($a->classroom) <span class="note">{{ $a->classroom->name }}</span> @endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="pager">
        <span class="note">{{ $applications->total() }} dossier(s)</span>
        <span>
            @if ($applications->previousPageUrl()) <a class="btn small" href="{{ $applications->previousPageUrl() }}">Précédents</a> @endif
            @if ($applications->nextPageUrl()) <a class="btn small" href="{{ $applications->nextPageUrl() }}">Suivants</a> @endif
        </span>
    </div>
    @endif
</section>
@endsection
