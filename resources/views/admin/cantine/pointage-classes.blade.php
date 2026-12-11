@extends('layouts.mobile')

@section('title', 'Pointage cantine · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<p><a href="{{ route('admin.cantine.index') }}">‹ Cantine</a></p>
<h1>Pointage des repas</h1>
<form method="GET" action="{{ route('admin.cantine.pointage') }}" class="day-pick">
    <label for="date" class="sr-only">Jour</label>
    <input id="date" type="date" name="date" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}">
    <button class="btn" type="submit">Changer de jour</button>
</form>
<p class="date">{{ ucfirst($day->locale('fr')->isoFormat('dddd D MMMM')) }}</p>

@include('admin.cantine._menu', ['menu' => $menu])

@unless ($isServiceDay)
    <p class="note">Pas de service de cantine ce jour-là.</p>
@endunless

<ul class="class-list">
@forelse ($classes as $c)
    <li>
        <a href="{{ route('admin.cantine.pointage.classe', [$c, 'date' => $day->toDateString()]) }}">
            <strong>{{ $c->name }}</strong>
            <span @class(['badge', 'paid' => $c->served_count > 0, 'wait' => $c->served_count === 0])>{{ $c->served_count }} / {{ $c->subscribed_count }}</span>
        </a>
    </li>
@empty
    <li class="note">Aucun élève inscrit à la cantine ce jour-là.</li>
@endforelse
</ul>
@endsection
