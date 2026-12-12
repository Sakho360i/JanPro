@extends('layouts.staff')

@section('title', 'Véhicules et chauffeurs · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<div class="top">
    <div>
        <div class="date">Transport scolaire</div>
        <h1>Véhicules et chauffeurs</h1>
    </div>
</div>
@include('admin.transport._tabs')
@if ($errors->any()) <p class="error">{{ $errors->first() }}</p> @endif

<div class="grid-2">
    <section class="card flush">
        <div class="card-head pad"><h2>Véhicules</h2></div>
        <table>
            <thead><tr><th>Véhicule</th><th>Places</th><th>Assurance</th><th>Visite technique</th><th></th></tr></thead>
            <tbody>
            @forelse ($vehicles as $v)
                @php($warn = collect($v->documentWarnings($today))->keyBy('what'))
                <tr @class(['muted' => ! $v->is_active])>
                    <td class="strong">{{ $v->plate }}<br><small class="note">{{ $v->name }}{{ $v->lines->isNotEmpty() ? ' · '.$v->lines->pluck('name')->implode(', ') : '' }}</small></td>
                    <td>{{ $v->capacity }}</td>
                    @foreach (['Assurance' => $v->insurance_expires_on, 'Visite technique' => $v->inspection_expires_on] as $what => $on)
                        <td class="nowrap">
                            @if (! $on) <span class="note">—</span>
                            @elseif ($w = $warn->get($what)) <span class="badge {{ $w['expired'] ? 'late' : 'wait' }}">{{ $on->format('d/m/Y') }}</span>
                            @else {{ $on->format('d/m/Y') }}
                            @endif
                        </td>
                    @endforeach
                    <td>
                        <details>
                            <summary>Modifier</summary>
                            <form method="POST" action="{{ route('admin.transport.vehicules.update', $v) }}" class="inline-form">
                                @csrf
                                @include('admin.transport._vehicle-fields', ['v' => $v, 'k' => 'v'.$v->id])
                                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($v->is_active)> En service</label>
                                <button class="btn small" type="submit">Enregistrer</button>
                            </form>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Aucun véhicule.</td></tr>
            @endforelse
            </tbody>
        </table>
        <details class="pad">
            <summary class="strong">Ajouter un véhicule</summary>
            <form method="POST" action="{{ route('admin.transport.vehicules.store') }}" class="inline-form">
                @csrf
                @include('admin.transport._vehicle-fields', ['v' => null, 'k' => 'new'])
                <button class="btn primary small" type="submit">Ajouter</button>
            </form>
        </details>
    </section>

    <section class="card flush">
        <div class="card-head pad"><h2>Chauffeurs</h2></div>
        <table>
            <thead><tr><th>Chauffeur</th><th>Téléphone</th><th>Permis</th><th></th></tr></thead>
            <tbody>
            @forelse ($drivers as $d)
                @php($w = $d->licenseWarning($today))
                <tr @class(['muted' => ! $d->is_active])>
                    <td class="strong">{{ $d->name }}<br><small class="note">{{ $d->lines->pluck('name')->implode(', ') ?: 'aucune ligne' }}</small></td>
                    <td class="nowrap">{{ $d->phone ?? '—' }}</td>
                    <td class="nowrap">
                        @if (! $d->license_expires_on) <span class="note">—</span>
                        @elseif ($w) <span class="badge {{ $w['expired'] ? 'late' : 'wait' }}">{{ $d->license_expires_on->format('d/m/Y') }}</span>
                        @else {{ $d->license_expires_on->format('d/m/Y') }}
                        @endif
                    </td>
                    <td>
                        <details>
                            <summary>Modifier</summary>
                            <form method="POST" action="{{ route('admin.transport.chauffeurs.update', $d) }}" class="inline-form">
                                @csrf
                                @include('admin.transport._driver-fields', ['d' => $d, 'k' => 'd'.$d->id])
                                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> En activité</label>
                                <button class="btn small" type="submit">Enregistrer</button>
                            </form>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Aucun chauffeur.</td></tr>
            @endforelse
            </tbody>
        </table>
        <details class="pad">
            <summary class="strong">Ajouter un chauffeur</summary>
            <form method="POST" action="{{ route('admin.transport.chauffeurs.store') }}" class="inline-form">
                @csrf
                @include('admin.transport._driver-fields', ['d' => null, 'k' => 'new'])
                <button class="btn primary small" type="submit">Ajouter</button>
            </form>
        </details>
        <p class="note pad">Une alerte apparaît sur la page Transport {{ config('transport.document_warning_days') }} jours avant la fin d'une assurance, d'une visite technique ou d'un permis.</p>
    </section>
</div>
@endsection
