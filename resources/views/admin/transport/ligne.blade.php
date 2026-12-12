@extends('layouts.staff')
@use('App\Models\TransportStop')
@use('App\Services\Transport\TransportInvoicer')
@use('App\Enums\TransportDirection')
@use('App\Support\Fcfa')

@section('title', $line->name.' · Transport · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<link rel="stylesheet" href="{{ asset('css/transport.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.transport.index') }}">Transport</a> · {{ $seatsTaken }} élève(s) inscrit(s) sur {{ $line->capacity() ?: '—' }} places</div>
        <h1>{{ $line->name }} @unless ($line->is_active) <span class="badge late">hors service</span> @endunless</h1>
    </div>
    <div class="actions">
        <a class="btn ghost" href="{{ route('admin.transport.inscrits', ['ligne' => $line->id]) }}">Voir les inscrits</a>
        <a class="btn primary" href="{{ route('transport.trajet', [$line, 'matin']) }}">Pointer ce trajet</a>
    </div>
</div>
@include('admin.transport._tabs')

<div class="grid-2">
    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Arrêts et horaires</h2></div>
            <form method="POST" action="{{ route('admin.transport.lignes.arrets', $line) }}">
                @csrf
                <table class="menu-edit stops-edit">
                    <thead><tr><th>Arrêt</th><th>Repère</th><th>Matin</th><th>Soir</th><th>Zone</th><th>Élèves</th><th><span class="sr-only">Supprimer</span></th></tr></thead>
                    <tbody>
                    @php($rows = $line->stops->values())
                    @for ($i = 0; $i < $rows->count() + 3; $i++)
                        @php($s = $rows->get($i))
                        <tr>
                            <td>
                                @if ($s) <input type="hidden" name="stops[{{ $i }}][id]" value="{{ $s->id }}"> @endif
                                <label class="sr-only" for="sn-{{ $i }}">Arrêt</label>
                                <input id="sn-{{ $i }}" type="text" name="stops[{{ $i }}][name]" maxlength="80" value="{{ old("stops.$i.name", $s?->name) }}" placeholder="{{ $s ? '' : 'Nouvel arrêt' }}">
                            </td>
                            <td><label class="sr-only" for="sl-{{ $i }}">Repère</label><input id="sl-{{ $i }}" type="text" name="stops[{{ $i }}][landmark]" maxlength="120" value="{{ old("stops.$i.landmark", $s?->landmark) }}"></td>
                            <td><label class="sr-only" for="sm-{{ $i }}">Heure du matin</label><input id="sm-{{ $i }}" type="time" name="stops[{{ $i }}][morning_time]" value="{{ old("stops.$i.morning_time", $s ? substr($s->morning_time, 0, 5) : '') }}"></td>
                            <td><label class="sr-only" for="se-{{ $i }}">Heure du soir</label><input id="se-{{ $i }}" type="time" name="stops[{{ $i }}][evening_time]" value="{{ old("stops.$i.evening_time", $s ? substr($s->evening_time, 0, 5) : '') }}"></td>
                            <td>
                                <label class="sr-only" for="sz-{{ $i }}">Zone</label>
                                <select id="sz-{{ $i }}" name="stops[{{ $i }}][zone]">
                                    @foreach ($zones as $z)<option value="{{ $z }}" @selected((int) old("stops.$i.zone", $s?->zone ?? 1) === $z)>{{ $z }}</option>@endforeach
                                </select>
                            </td>
                            <td class="nowrap">{{ $s ? ($subs->get($s->id)?->count() ?? 0) : '' }}</td>
                            <td>
                                @if ($s && ! $subs->get($s->id))
                                    <label class="check"><input type="checkbox" name="stops[{{ $i }}][delete]" value="1"> suppr.</label>
                                @endif
                            </td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
                @if ($errors->has('stops') || $errors->has('stops.*')) <p class="error">{{ $errors->first('stops') ?: collect($errors->get('stops.*'))->flatten()->first() }}</p> @endif
                <div class="actions menu-save">
                    <button class="btn primary" type="submit">Enregistrer les arrêts</button>
                    <span class="note tight">Dans l'ordre du ramassage du matin. Remplissez une ligne vide pour ajouter un arrêt. La zone fixe le tarif.</span>
                </div>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><h2>Élèves par arrêt</h2></div>
            @forelse ($line->stops as $s)
                @php($list = $subs->get($s->id) ?? collect())
                <details class="stop-riders" @if ($loop->first) open @endif>
                    <summary><strong>{{ $s->name }}</strong> · {{ TransportStop::hm($s->morning_time) }} / {{ TransportStop::hm($s->evening_time) }} · zone {{ $s->zone }} <span class="badge">{{ $list->count() }}</span></summary>
                    @if ($s->landmark) <p class="note tight">Repère : {{ $s->landmark }}</p> @endif
                    <ul class="plain">
                        @forelse ($list as $sub)
                            <li><a href="{{ route('students.show', $sub->student) }}">{{ $sub->student->full_name }}</a> <span class="note">{{ $sub->student->classroom?->name }}</span>
                                @if ($sub->direction !== TransportDirection::AllerRetour) <span class="badge">{{ $sub->direction->label() }}</span> @endif
                                @if ($sub->starts_on->gt($today)) <span class="badge wait">dès le {{ $sub->starts_on->format('d/m') }}</span> @endif
                            </li>
                        @empty
                            <li class="note">Aucun élève à cet arrêt.</li>
                        @endforelse
                    </ul>
                </details>
            @empty
                <p class="note tight">Aucun arrêt pour l'instant.</p>
            @endforelse
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Ligne</h2></div>
            <form method="POST" action="{{ route('admin.transport.lignes.update', $line) }}">
                @csrf
                <label for="ln">Nom de la ligne</label>
                <input id="ln" type="text" name="name" maxlength="80" value="{{ old('name', $line->name) }}" required>
                @include('admin.transport._assign', ['line' => $line])
                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($line->is_active)> Ligne en service</label>
                @foreach (['name', 'vehicle_id', 'driver_id', 'attendant_id'] as $f) @error($f) <p class="error">{{ $message }}</p> @enderror @endforeach
                <button class="btn block" type="submit">Enregistrer</button>
            </form>
            @if ($line->driver)
                <p class="note">Chauffeur : {{ $line->driver->name }} {{ $line->driver->phone ? '· '.$line->driver->phone : '' }}</p>
            @endif
        </section>

        <section class="card">
            <div class="card-head"><h2>Derniers trajets</h2></div>
            @forelse ($recentTrips as $t)
                <p class="journal">{{ ucfirst($t->date->locale('fr')->isoFormat('ddd D/MM')) }} · {{ mb_strtolower($t->period->label()) }}
                    @if ($t->isRecorded())
                        <span class="badge {{ $t->absent_count ? 'wait' : 'paid' }}">{{ $t->boarded_count }} monté(s), {{ $t->absent_count }} abs.</span>
                        <span class="note">{{ $t->recorded_at->format('G\hi') }} par {{ $t->recorder?->name }}</span>
                    @else
                        <span class="badge">non pointé</span>
                    @endif
                    @if ($t->delay_minutes) <span class="badge late">retard {{ $t->delay_minutes }} min</span> @endif
                </p>
            @empty
                <p class="note tight">Aucun trajet pointé.</p>
            @endforelse
        </section>

        <section class="card">
            <div class="card-head"><h2>Tarif par zone</h2></div>
            <ul class="rules">
                @foreach ($zones as $z)
                    <li>Zone {{ $z }} : {{ Fcfa::format(TransportInvoicer::price($z, TransportDirection::AllerRetour)) }} FCFA, aller ou retour seul {{ Fcfa::format(TransportInvoicer::price($z, TransportDirection::Aller)) }} FCFA</li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
@endsection
