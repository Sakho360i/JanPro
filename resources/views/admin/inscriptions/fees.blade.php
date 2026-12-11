@extends('layouts.staff')
@use('App\Support\Fcfa')

@section('title', "Frais d'inscription · JàngPro")

@section('content')
<link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.inscriptions.index') }}">Dossiers d'inscription</a></div>
        <h1>Frais d'inscription {{ $year->label }}</h1>
    </div>
    <nav class="tabs" aria-label="Année">
        @foreach ($years as $y)
            <a @class(['tab', 'on' => $y->id === $year->id]) href="{{ route('admin.registration-fees.edit', ['annee' => $y->id]) }}">{{ $y->label }}</a>
        @endforeach
    </nav>
</div>

@if ($errors->any())
    <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('admin.registration-fees.update') }}" class="card flush receipt">
    @csrf
    <input type="hidden" name="annee" value="{{ $year->id }}">
    <table>
        <thead><tr><th>Niveau</th><th class="num">Nouvel élève (FCFA)</th><th class="num">Réinscription (FCFA)</th></tr></thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>
                <td class="strong">{{ $row['level'] }} @unless ($row['set']) <span class="note">par défaut</span> @endunless</td>
                @if ($canEdit)
                    <td class="num"><label class="sr-only" for="new-{{ $loop->index }}">Nouvel élève {{ $row['level'] }}</label>
                        <input id="new-{{ $loop->index }}" type="number" name="fees[{{ $row['level'] }}][new]" min="0" max="5000000" step="500" value="{{ old('fees.'.$row['level'].'.new', $row['new']) }}" required></td>
                    <td class="num"><label class="sr-only" for="re-{{ $loop->index }}">Réinscription {{ $row['level'] }}</label>
                        <input id="re-{{ $loop->index }}" type="number" name="fees[{{ $row['level'] }}][reenrolment]" min="0" max="5000000" step="500" value="{{ old('fees.'.$row['level'].'.reenrolment', $row['reenrolment']) }}" required></td>
                @else
                    <td class="num">{{ Fcfa::format($row['new']) }}</td>
                    <td class="num">{{ Fcfa::format($row['reenrolment']) }}</td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="pager">
        <span class="note">Le montant reste modifiable dossier par dossier au moment de la validation. Les frais déjà émis ne changent pas.</span>
        @if ($canEdit) <button class="btn primary" type="submit">Enregistrer</button> @else <span class="note">Modifiable par la direction.</span> @endif
    </div>
</form>
@endsection
