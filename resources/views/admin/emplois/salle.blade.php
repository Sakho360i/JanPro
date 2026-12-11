@extends('layouts.staff')

@section('title', 'Occupation de la salle '.$room->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top"><div><div class="date"><a href="{{ route('admin.emplois.salles') }}">‹ Salles</a> · occupée {{ $hours }} h par semaine{{ $room->capacity ? ' · '.$room->capacity.' places' : '' }}</div><h1>{{ $room->name }}</h1></div></div>
@include('admin.emplois._tabs')
<section class="card">
    @include('emplois._grid', ['grid' => $grid, 'mode' => 'salle'])
</section>
@endsection
