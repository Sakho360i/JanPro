@extends('layouts.staff')

@section('title', 'Salles · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top"><div><div class="date">Occupation sur {{ $open }} créneaux par semaine</div><h1>Emplois du temps</h1></div></div>
@include('admin.emplois._tabs')

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>Salles</h2></div>
        <table>
            <thead><tr><th>Salle</th><th class="num">Places</th><th class="num">Occupation</th><th></th></tr></thead>
            <tbody>
            @forelse ($rooms as $r)
                <tr>
                    <td class="strong"><a href="{{ route('admin.emplois.salle', $r) }}">{{ $r->name }}</a></td>
                    <td class="num">{{ $r->capacity ?? '—' }}</td>
                    <td class="num">{{ $r->hours }} h · {{ $open ? (int) round(100 * $r->hours / $open) : 0 }} %</td>
                    <td class="num">
                        <form method="POST" action="{{ route('admin.emplois.salles.destroy', $r) }}" class="inline">
                            @csrf
                            <button class="btn small ghost" type="submit" aria-label="Supprimer la salle {{ $r->name }}">Supprimer</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Aucune salle. Ajoutez-en une pour l'affecter aux cours.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    <section class="card">
        <h2>Ajouter une salle</h2>
        <form method="POST" action="{{ route('admin.emplois.salles.store') }}">
            @csrf
            <label for="name">Nom</label>
            <input id="name" type="text" name="name" maxlength="40" required value="{{ old('name') }}" placeholder="ex. Salle 22, Laboratoire">
            <label for="capacity">Nombre de places (facultatif)</label>
            <input id="capacity" type="number" name="capacity" min="1" max="500" value="{{ old('capacity') }}">
            @if ($errors->any()) <p class="error">{{ $errors->first() }}</p> @endif
            <p><button class="btn primary" type="submit">Ajouter</button></p>
            <p class="note">Supprimer une salle ne retire aucun cours : les heures concernées passent « sans salle ».</p>
        </form>
    </section>
</div>
@endsection
