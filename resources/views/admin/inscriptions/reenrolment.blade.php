@extends('layouts.staff')
@use('App\Enums\EnrolmentStatus')

@section('title', 'Réinscriptions · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.inscriptions.index') }}">Dossiers d'inscription</a></div>
        <h1>Réinscriptions{{ $next ? ' '.$next->label : '' }}</h1>
    </div>
</div>

@if ($errors->any())
    <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if (! $next)
    <section class="card">
        <p>L'année suivante n'est pas encore ouverte. L'ouvrir crée les mêmes classes et mensualités que {{ $current?->label }} ;
            les parents peuvent alors demander la réinscription depuis leur espace, et le formulaire public la propose.</p>
        @if (auth()->user()->hasRole(\App\Enums\Role::Admin))
            <form method="POST" action="{{ route('admin.years.prepare') }}">
                @csrf
                <button class="btn primary" type="submit">Ouvrir l'année suivante</button>
            </form>
        @else
            <p class="note">Seule la direction peut ouvrir l'année suivante.</p>
        @endif
    </section>
@else
    <section class="card">
        <h2>Choisir une classe de {{ $current?->label }}</h2>
        <div class="class-list">
            @foreach ($classrooms as $c)
                <a @class(['tab', 'on' => $classroom?->id === $c->id]) href="{{ route('admin.reinscriptions.index', ['classe' => $c->id]) }}">{{ $c->name }} · {{ $c->students_count }}</a>
            @endforeach
        </div>
    </section>

    @if ($classroom)
    <form method="POST" action="{{ route('admin.reinscriptions.store') }}" class="card flush spaced">
        @csrf
        <input type="hidden" name="classe" value="{{ $classroom->id }}">
        <div class="pad">
            <h2>{{ $classroom->name }} → {{ $next->label }}</h2>
            <label for="level">Niveau demandé pour les élèves cochés</label>
            <select id="level" name="level" required>
                @foreach ($levels as $level)
                    <option value="{{ $level }}" @selected(($nextLevel ?? $classroom->level) === $level)>{{ $level }}{{ $level === $classroom->level ? ' (redoublement)' : '' }}</option>
                @endforeach
            </select>
            @unless ($nextLevel) <p class="hint">Dernière année : pas de niveau supérieur dans l'école.</p> @endunless
        </div>
        <table>
            <thead><tr><th><span class="sr-only">Choisir</span></th><th>Élève</th><th>Matricule</th><th>Tuteur</th><th>Réinscription</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                @php($s = $row['student'])
                @php($a = $row['application'])
                <tr>
                    <td>@unless ($a)<input type="checkbox" name="students[]" value="{{ $s->id }}" aria-label="Réinscrire {{ $s->full_name }}" checked>@endunless</td>
                    <td class="strong">{{ $s->full_name }}</td>
                    <td>{{ $s->matricule }}</td>
                    <td>{{ $s->primaryGuardian()?->phone ?? '—' }}</td>
                    <td>
                        @if ($a)
                            <a href="{{ route('admin.inscriptions.show', $a) }}"><span class="badge {{ $a->status->badge() }}">{{ $a->status->label() }}</span></a>
                            {{ $a->desired_level }}
                        @else
                            <span class="note">Pas encore de dossier</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="pager">
            <span class="note">Crée un dossier « en attente » par élève coché, à valider ensuite (classe et frais).</span>
            <button class="btn primary" type="submit">Créer les dossiers de réinscription</button>
        </div>
    </form>
    @endif
@endif
@endsection
