@extends('layouts.staff')

@section('title', 'Emplois du temps des enseignants · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/emplois.css') }}">
<div class="top"><div><div class="date">Charge horaire hebdomadaire</div><h1>Emplois du temps</h1></div></div>
@include('admin.emplois._tabs')

<section class="card">
    <div class="card-head"><h2>Enseignants</h2></div>
    <table>
        <thead><tr><th>Enseignant</th><th class="num">Heures / semaine</th><th>Classes</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="strong"><a href="{{ route('admin.emplois.enseignant', $row['teacher']) }}">{{ $row['teacher']->name }}</a></td>
                <td class="num">{{ $row['hours'] }} h</td>
                <td>{{ $row['classes']->implode(', ') ?: '—' }}</td>
                <td class="num"><a class="btn small" href="{{ route('admin.emplois.enseignant', $row['teacher']) }}">Planning</a></td>
            </tr>
        @empty
            <tr><td colspan="4">Aucun compte enseignant.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
