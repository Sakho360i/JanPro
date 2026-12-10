{{-- Dernières notes et bulletin d'un enfant (accueil parent). $child est déjà filtré sur le compte du parent. --}}
@use('App\Support\Note')
@php($summary = \App\Services\Grades\ParentGrades::for($child, 3))
<link rel="stylesheet" href="{{ asset('css/notes.css') }}">
@if ($summary->grades->isNotEmpty())
    <section class="card">
        <div class="card-head"><h2>Dernières notes</h2><a href="{{ route('parent.notes', $child) }}">Tout voir</a></div>
        <ul class="last-grades">
            @foreach ($summary->grades as $g)
                <li>
                    <span>{{ $g->evaluation->subject->name }} · {{ $g->evaluation->title ?? mb_strtolower($g->evaluation->kind->label()) }}</span>
                    <strong>{{ $g->is_absent ? 'Absent'.($child->gender === 'F' ? 'e' : '') : Note::format($g->score).' / '.$g->evaluation->scale }}</strong>
                </li>
            @endforeach
        </ul>
    </section>
@endif
@if ($card = $summary->latestReportCard())
    @if ($card['validated'])
        <a class="card bulletin" href="{{ route('report-cards.show', [$card['term'], $child]) }}">
            <div><h2>Bulletin du {{ $card['term']->label }}</h2><p>Disponible · télécharger le PDF</p></div>
            <span aria-hidden="true">PDF</span>
        </a>
    @elseif ($card['available_on'])
        <div class="card bulletin">
            <div><h2>Bulletin du {{ $card['term']->label }}</h2><p>Disponible le {{ $card['available_on']->locale('fr')->isoFormat('D MMMM') }}</p></div>
        </div>
    @endif
@endif
