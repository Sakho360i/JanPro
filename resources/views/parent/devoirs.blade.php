@extends('layouts.mobile')

@section('title', 'Devoirs · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cahier.css') }}">
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Devoirs et cahier de textes</h1>

@if ($children->count() > 1)
    <nav class="children" aria-label="Enfant">
        @foreach ($children as $c)
            <a href="{{ route('parent.devoirs', $c) }}" @class(['tab', 'on' => $child && $c->is($child)])>{{ $c->first_name }} · {{ $c->classroom?->name }}</a>
        @endforeach
    </nav>
@endif

@if (! $child)
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@else
    <p class="date">{{ $child->first_name }} · {{ $child->classroom?->name }}</p>

    <section class="card">
        <h2>Travail à faire</h2>
        @forelse ($homework as $date => $list)
            @php($due = \Illuminate\Support\Carbon::parse($date))
            <h3 class="logbook-class">
                @if ($due->isSameDay($today)) Pour aujourd'hui
                @elseif ($due->isSameDay($today->copy()->addDay())) Pour demain
                @else Pour {{ $due->locale('fr')->isoFormat('dddd D MMMM') }}
                @endif
            </h3>
            <ul class="homework-list">
                @foreach ($list as $e)
                    <li @class(['test' => $e->homework_kind === \App\Enums\HomeworkKind::Controle])>
                        <span class="kind">{{ $e->homework_kind?->label() }}</span>
                        <span><strong>{{ $e->assignment->subject->name }}</strong><br>{{ $e->homework }}</span>
                    </li>
                @endforeach
            </ul>
        @empty
            <p class="note">Aucun travail à faire pour les {{ config('cahier.parent_horizon_days') }} prochains jours.</p>
        @endforelse
    </section>

    <section class="card">
        <h2>Ce qui a été vu en classe</h2>
        <p class="note tight">Les 7 derniers jours.</p>
        @forelse ($lessons as $e)
            <article class="lesson">
                <span class="note">{{ ucfirst($e->held_on->locale('fr')->isoFormat('ddd D/MM')) }} · {{ $e->assignment->subject->name }}</span>
                <div>{{ $e->title }}</div>
            </article>
        @empty
            <p class="note">Aucune séance notée cette semaine.</p>
        @endforelse
    </section>
@endif
@endsection
