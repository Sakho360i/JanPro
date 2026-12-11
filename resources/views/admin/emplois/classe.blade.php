@extends('layouts.staff')
@use('App\Services\Timetable\Timetable')

@section('title', 'Emploi du temps '.$classroom->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.emplois.index') }}">‹ Emplois du temps</a> · {{ $placed }} h placées sur {{ $expected }} h</div>
        <h1>{{ $classroom->name }}</h1>
    </div>
    <form method="GET" action="{{ route('admin.emplois.index') }}" class="actions class-switch">
        <label class="sr-only" for="autre-classe">Autre classe</label>
        <select id="autre-classe" name="classe" data-go="{{ route('admin.emplois.classe', '__ID__') }}">
            @foreach ($classes as $c)
                <option value="{{ $c->id }}" @selected($c->id === $classroom->id)>{{ $c->name }}</option>
            @endforeach
        </select>
        <noscript><button class="btn small" type="submit">Voir</button></noscript>
    </form>
</div>
@include('admin.emplois._tabs')

@if ($errors->any())
    <div class="card alert-box" role="alert">
        <strong>Séance non enregistrée</strong>
        <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<div class="tt-layout">
    <section class="card">
        <div class="card-head"><h2>Semaine type</h2><span class="note tight">Cliquez sur un créneau pour placer ou modifier un cours. Le samedi matin est facultatif.</span></div>
        @include('emplois._grid', [
            'grid' => $grid,
            'mode' => 'classe',
            'cellUrl' => fn ($d, $p) => route('admin.emplois.classe', [$classroom, 'jour' => $d, 'creneau' => $p]).'#saisie',
            'selected' => $edit ? [$edit['day'], $edit['period']] : null,
        ])
    </section>

    <div class="stack">
    @if ($edit)
        @php($slot = $edit['slot'])
        <section class="card tt-edit" id="saisie">
            <div class="card-head">
                <h2>{{ Timetable::days()[$edit['day']] }} · {{ Timetable::range($edit['period']) }}</h2>
                <a href="{{ route('admin.emplois.classe', $classroom) }}" aria-label="Fermer">✕</a>
            </div>
            <form method="POST" action="{{ route('admin.emplois.classe.save', $classroom) }}">
                @csrf
                <input type="hidden" name="jour" value="{{ $edit['day'] }}">
                <input type="hidden" name="creneau" value="{{ $edit['period'] }}">

                <label for="matiere">Matière</label>
                <select id="matiere" name="matiere" required>
                    @foreach ($hours as $h)
                        <option value="{{ $h['subject']->id }}" @selected(old('matiere', $slot?->subject_id) == $h['subject']->id)>
                            {{ $h['subject']->name }} ({{ $h['placed'] }}{{ $h['expected'] ? '/'.$h['expected'] : '' }} h)
                        </option>
                    @endforeach
                </select>

                <label for="enseignant">Enseignant</label>
                <select id="enseignant" name="enseignant" required>
                    @php($current = old('enseignant', $slot ? ($slot->teacher_id ?? 'aucun') : 'matiere'))
                    <option value="matiere" @selected($current === 'matiere')>Enseignant de la matière dans la classe</option>
                    <option value="aucun" @selected($current === 'aucun')>À affecter plus tard</option>
                    <optgroup label="Choisir un enseignant">
                    @foreach ($teachers as $t)
                        @php($busyIn = $edit['busy']['teachers'][$t->id] ?? null)
                        <option value="{{ $t->id }}" @selected((string) $current === (string) $t->id) @disabled($busyIn)>
                            {{ $t->name }}{{ $busyIn ? ' — occupé ('.$busyIn.')' : '' }}
                        </option>
                    @endforeach
                    </optgroup>
                </select>
                <p class="note tight">« Enseignant de la matière » reprend l'enseignant affecté pour les notes ({{ $hours->filter(fn ($h) => $h['teacher'])->count() }} matières sur {{ $hours->count() }} en ont un).</p>

                <label for="salle">Salle</label>
                <select id="salle" name="salle">
                    <option value="">Sans salle</option>
                    @foreach ($rooms as $r)
                        @php($busyIn = $edit['busy']['rooms'][$r->id] ?? null)
                        <option value="{{ $r->id }}" @selected(old('salle', $slot?->room_id) == $r->id) @disabled($busyIn)>
                            {{ $r->name }}{{ $busyIn ? ' — occupée ('.$busyIn.')' : '' }}
                        </option>
                    @endforeach
                </select>

                @if ($edit['canDouble'])
                    <fieldset class="segmented duration">
                        <legend>Durée</legend>
                        <input type="radio" id="d1" name="duree" value="1" @checked(old('duree', 1) == 1)><label for="d1">1 heure</label>
                        <input type="radio" id="d2" name="duree" value="2" @checked(old('duree') == 2)><label for="d2">2 heures</label>
                    </fieldset>
                    <p class="note tight">Sur 2 heures, l'enseignant et la salle sont aussi vérifiés sur l'heure suivante.</p>
                @else
                    <input type="hidden" name="duree" value="1">
                @endif

                <div class="actions tt-actions">
                    <button class="btn primary" type="submit">{{ $slot ? 'Enregistrer' : 'Placer le cours' }}</button>
                    <a class="btn ghost" href="{{ route('admin.emplois.classe', $classroom) }}">Annuler</a>
                </div>
            </form>
            @if ($slot)
                <form method="POST" action="{{ route('admin.emplois.classe.destroy', $classroom) }}" class="tt-remove">
                    @csrf
                    <input type="hidden" name="jour" value="{{ $edit['day'] }}">
                    <input type="hidden" name="creneau" value="{{ $edit['period'] }}">
                    <button class="btn small danger" type="submit">Retirer cette heure</button>
                </form>
            @endif
        </section>
    @endif

    <section class="card">
        <div class="card-head"><h2>Volume horaire</h2></div>
        <table class="tt-hours">
            <thead><tr><th>Matière</th><th class="num">Placées</th><th>Enseignant (notes)</th></tr></thead>
            <tbody>
            @foreach ($hours as $h)
                <tr>
                    <td>{{ $h['subject']->name }}</td>
                    <td class="num">
                        @if ($h['expected'] === null) {{ $h['placed'] }} h
                        @elseif ($h['placed'] < $h['expected']) <span class="badge wait">{{ $h['placed'] }}/{{ $h['expected'] }} h</span>
                        @elseif ($h['placed'] > $h['expected']) <span class="badge late">{{ $h['placed'] }}/{{ $h['expected'] }} h</span>
                        @else <span class="badge paid">{{ $h['placed'] }}/{{ $h['expected'] }} h</span>
                        @endif
                    </td>
                    <td>{{ $h['teacher']?->name ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="note">Volumes prévus provisoires (config/emplois.php), à valider avec l'école.</p>
    </section>
    </div>
</div>
<script src="{{ asset('js/emplois.js') }}" defer></script>
@endsection
