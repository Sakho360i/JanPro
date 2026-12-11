@extends('layouts.staff')

@section('title', 'Mon emploi du temps · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top">
    <div>
        <div class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM YYYY')) }} · {{ $hours }} h par semaine{{ $classes->isNotEmpty() ? ' · '.$classes->implode(', ') : '' }}</div>
        <h1>Mon emploi du temps</h1>
    </div>
</div>
@if ($hours === 0)
    <section class="card"><p>Aucun cours ne vous est encore attribué. La direction construit les emplois du temps.</p></section>
@else
    <section class="card tt-desktop">
        @include('emplois._grid', ['grid' => $grid, 'mode' => 'enseignant', 'todayDay' => $todayDay, 'hideEmptyOptional' => true])
    </section>
    <section class="card tt-mobile">
        @include('emplois._days', ['grid' => $grid, 'mode' => 'enseignant', 'todayDay' => $todayDay])
    </section>
@endif
@endsection
