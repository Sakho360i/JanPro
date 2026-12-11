@extends('layouts.staff')
@use('App\Services\Logbook\LogbookWeek')

@section('title', 'Cahier de textes '.$classroom->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cahier.css') }}">
<p><a href="{{ route('admin.cahier.index', ['semaine' => $monday->toDateString()]) }}">‹ Toutes les classes</a></p>
<div class="top">
    <div>
        <div class="date">{{ LogbookWeek::label($monday) }}</div>
        <h1>Cahier de textes · {{ $classroom->name }}</h1>
    </div>
    <nav class="week-nav" aria-label="Semaine">
        <a class="btn small ghost" href="{{ route('admin.cahier.show', [$classroom, 'semaine' => $monday->copy()->subWeek()->toDateString()]) }}">‹ Semaine précédente</a>
        @if ($monday->lt(LogbookWeek::start($today)))
            <a class="btn small ghost" href="{{ route('admin.cahier.show', [$classroom, 'semaine' => $monday->copy()->addWeek()->toDateString()]) }}">Semaine suivante ›</a>
        @endif
    </nav>
</div>

<div class="grid-2 logbook-grid">
    <section class="card flush">
        @foreach ($days as $day)
            @php($list = $entries->get($day->toDateString(), collect()))
            <div class="logbook-day">
                <h2>{{ ucfirst($day->locale('fr')->isoFormat('dddd D MMMM')) }}</h2>
                @forelse ($list as $e)
                    <article class="lesson">
                        <div class="lesson-head">
                            <strong>{{ $e->assignment->subject->name }}</strong>
                            <span class="note">{{ $e->author?->name }}</span>
                        </div>
                        <div>{{ $e->title }}</div>
                        @if ($e->content)<p class="note tight">{{ $e->content }}</p>@endif
                        @if ($e->hasHomework())
                            <p class="hw">{{ $e->homework_kind?->label() }} pour le {{ $e->homework_due_on->format('d/m') }} : {{ $e->homework }}</p>
                        @endif
                    </article>
                @empty
                    <p class="note">{{ $day->gt($today) ? 'À venir' : 'Aucune séance notée.' }}</p>
                @endforelse
            </div>
        @endforeach
    </section>

    <div class="stack">
        <section class="card">
            <h2>Visa de la direction</h2>
            @if ($visa)
                <p><span class="badge paid">Visée</span> le {{ $visa->signed_at->format('d/m/Y à H:i') }} par {{ $visa->signer?->name }}</p>
                @if ($visa->comment)<p class="note">« {{ $visa->comment }} »</p>@endif
                <p class="note">Les séances de cette semaine ne sont plus modifiables par les enseignants.</p>
                @if ($canSign)
                    <form method="POST" action="{{ route('admin.cahier.visa.destroy', $classroom) }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="semaine" value="{{ $monday->toDateString() }}">
                        <button type="submit" class="btn small ghost">Retirer le visa</button>
                    </form>
                @endif
            @elseif ($canSign && $monday->lte($today))
                <form method="POST" action="{{ route('admin.cahier.visa', $classroom) }}">
                    @csrf
                    <input type="hidden" name="semaine" value="{{ $monday->toDateString() }}">
                    <label for="comment">Observation (facultatif)</label>
                    <textarea id="comment" name="comment" rows="2" maxlength="255" placeholder="ex. RAS, cahier bien tenu">{{ old('comment') }}</textarea>
                    @error('comment')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn primary">Viser la semaine</button>
                </form>
                <p class="note">Une fois visée, la semaine est verrouillée pour les enseignants.</p>
            @else
                <p><span class="badge wait">Non visée</span></p>
                <p class="note">Le visa est réservé à la direction.</p>
            @endif
        </section>

        <section class="card">
            <h2>Suivi par matière</h2>
            <table>
                <thead><tr><th>Matière</th><th>Enseignant</th><th>Dernière séance</th></tr></thead>
                <tbody>
                @foreach ($subjects as $s)
                    <tr>
                        <td class="strong">{{ $s->subject->name }}</td>
                        <td>{{ $s->teacher?->name ?? '—' }}</td>
                        <td>
                            @if (isset($last[$s->id]))
                                {{ \Illuminate\Support\Carbon::parse($last[$s->id])->format('d/m') }}
                            @else
                                <span class="note">Aucune</span>
                            @endif
                            @if (in_array($s->id, $staleIds, true))<span class="badge late">En retard</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>
</div>
@endsection
