@extends('layouts.staff')

@section('title', 'Planning de '.$teacher->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top"><div><div class="date"><a href="{{ route('admin.emplois.enseignants') }}">‹ Enseignants</a> · {{ $hours }} h par semaine</div><h1>{{ $teacher->name }}</h1></div></div>
@include('admin.emplois._tabs')
<section class="card">
    @include('emplois._grid', ['grid' => $grid, 'mode' => 'enseignant'])
    <p class="note">Pour modifier une heure, ouvrez l'emploi du temps de la classe concernée.</p>
</section>
@endsection
