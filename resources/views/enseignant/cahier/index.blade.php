@extends('layouts.mobile')

@section('title', 'Cahier de textes · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cahier.css') }}">
<p><a href="{{ route('enseignant.accueil') }}">‹ Mes classes</a></p>
<h1>Cahier de textes</h1>
<p class="date">{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM')) }}</p>

@if ($assignments->isEmpty())
    <p>Aucune matière ne vous est affectée. Contactez la direction.</p>
@else
    <section class="card">
        <h2>Nouvelle séance</h2>
        <form method="POST" action="{{ route('enseignant.cahier.store') }}">
            @csrf
            <label for="assignment">Classe et matière</label>
            <select id="assignment" name="assignment" required>
                @foreach ($assignments as $a)
                    <option value="{{ $a->id }}" @selected($selected === $a->id)>{{ $a->classroom->name }} · {{ $a->subject->name }}</option>
                @endforeach
            </select>
            @error('assignment')<p class="error">{{ $message }}</p>@enderror

            @include('enseignant.cahier._form')

            <button type="submit" class="btn primary block">Enregistrer la séance</button>
        </form>
    </section>

    <section class="card">
        <h2>Travail déjà donné à vos classes</h2>
        <p class="note tight">Toutes matières, pour les deux semaines à venir : évitez d'empiler les devoirs le même jour.</p>
        @forelse ($upcoming as $classroomName => $list)
            <h3 class="logbook-class">{{ $classroomName }}</h3>
            <ul class="homework-list">
                @foreach ($list as $e)
                    <li>
                        <span class="due">{{ ucfirst($e->homework_due_on->locale('fr')->isoFormat('ddd D/MM')) }}</span>
                        <span><strong>{{ $e->assignment->subject->name }}</strong> · {{ $e->homework_kind?->label() }}<br><span class="note">{{ $e->homework }}</span></span>
                    </li>
                @endforeach
            </ul>
        @empty
            <p class="note">Aucun travail prévu pour le moment.</p>
        @endforelse
    </section>

    <section class="card">
        <h2>Mes dernières séances</h2>
        @forelse ($recent as $e)
            @php($isLocked = isset($locked[$e->assignment->classroom_id.'|'.\App\Services\Logbook\LogbookWeek::start($e->held_on)->toDateString()]))
            <article class="lesson">
                <div class="lesson-head">
                    <span class="note">{{ $e->held_on->format('d/m') }} · {{ $e->assignment->classroom->name }} · {{ $e->assignment->subject->name }}</span>
                    @if ($isLocked)
                        <span class="badge paid">Visée</span>
                    @else
                        <a class="btn small ghost" href="{{ route('enseignant.cahier.edit', $e) }}">Modifier</a>
                    @endif
                </div>
                <strong>{{ $e->title }}</strong>
                @if ($e->content)<p class="note tight">{{ $e->content }}</p>@endif
                @if ($e->hasHomework())
                    <p class="hw">{{ $e->homework_kind?->label() }} pour le {{ $e->homework_due_on->format('d/m') }} : {{ $e->homework }}</p>
                @endif
            </article>
        @empty
            <p class="note">Aucune séance notée pour l'instant.</p>
        @endforelse
    </section>
@endif
@endsection
