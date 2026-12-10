@extends('layouts.mobile')
@use('App\Support\Note')

@section('title', 'Notes · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Notes</h1>

@if ($children->count() > 1)
    <nav class="children" aria-label="Enfant">
        @foreach ($children as $c)
            <a href="{{ route('parent.notes', $c) }}" @class(['tab', 'on' => $child && $c->is($child)])>{{ $c->first_name }} · {{ $c->classroom?->name }}</a>
        @endforeach
    </nav>
@endif

@if (! $child)
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@else
    <p class="date">{{ $child->first_name }} · {{ $child->classroom?->name }} · {{ $summary->term?->label }}</p>

    @foreach ($summary->reportCards as $card)
        @if ($card['validated'])
            <a class="card bulletin" href="{{ route('report-cards.show', [$card['term'], $child]) }}">
                <div><h2>Bulletin du {{ $card['term']->label }}</h2><p>Disponible · télécharger le PDF</p></div>
                <span aria-hidden="true">PDF</span>
            </a>
        @else
            <div class="card bulletin">
                <div><h2>Bulletin du {{ $card['term']->label }}</h2><p>{{ $card['available_on'] ? 'Disponible le '.$card['available_on']->locale('fr')->isoFormat('D MMMM') : 'Pas encore disponible' }}</p></div>
            </div>
        @endif
    @endforeach

    <section class="card">
        <h2>Notes du trimestre</h2>
        @forelse ($summary->grades->groupBy(fn ($g) => $g->evaluation->subject->name)->sortKeys() as $subject => $grades)
            <div class="subject-block">
                <h3>{{ $subject }}</h3>
                <ul class="last-grades">
                    @foreach ($grades as $g)
                        <li>
                            <span>{{ $g->evaluation->label }} <span class="note">· {{ $g->evaluation->held_on->format('d/m') }}</span></span>
                            <strong>{{ $g->is_absent ? 'Absent'.($child->gender === 'F' ? 'e' : '') : Note::format($g->score).' / '.$g->evaluation->scale }}</strong>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="note">Aucune note pour ce trimestre.</p>
        @endforelse
        <p class="note">Les moyennes et le rang figurent sur le bulletin, une fois les résultats validés par la direction.</p>
    </section>
@endif
@endsection
